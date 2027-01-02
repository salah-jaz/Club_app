<?php

namespace Tests\Feature;

use App\Helpers\MailHelper;
use App\Mail\GenericMailable;
use App\Models\Fixture;
use App\Models\Grade;
use App\Models\LeagueGroup;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class FixtureProposalTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected LeagueGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        Grade::firstOrCreate(['name' => 'Division 1'], ['type' => 'adult']);

        $this->admin = User::create([
            'id' => 'u_admin_' . Str::random(8),
            'first_name' => 'Admin',
            'last_name' => 'User',
            'sex' => 'male',
            'dob' => '1985-01-01',
            'email' => 'admin_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000000',
            'address' => 'Admin Addr',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'status' => 'active',
            'is_super_admin' => true,
        ]);

        $this->group = LeagueGroup::create([
            'id' => 'lg_grp_' . Str::random(8),
            'name' => 'Alpha Group',
            'description' => 'Test Group',
            'group_type' => 'Adult',
        ]);

        $templates = MailHelper::getDefaultTemplates();
        $templates['fixture_proposal']['is_enabled'] = true;
        Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );
    }

    public function test_can_create_fixture_with_proposed_dates_only_and_empty_date(): void
    {
        $res = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Lions vs Hawks',
            'date' => '',
            'proposedDates' => [
                '2027-02-15T19:00',
                '2027-02-01T19:00',
                '2027-02-05T19:00',
            ],
            'leagueGroupId' => $this->group->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Hawks',
            'teamName' => 'Lions',
            'grade' => 'Division 1',
            'status' => 'Created',
            'homeCaptainEmail' => 'home.captain@test.com',
            'oppositionCaptainEmail' => 'opp.captain@test.com',
        ]);

        $res->assertStatus(201);
        $this->assertEquals('', $res->json('date'));
        $this->assertEquals([
            '2027-02-01T19:00:00',
            '2027-02-05T19:00:00',
            '2027-02-15T19:00:00',
        ], $res->json('proposedDates'));
    }

    public function test_cannot_create_fixture_without_date_and_without_proposed_dates(): void
    {
        $res = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Lions vs Hawks',
            'date' => '',
            'proposedDates' => [],
            'leagueGroupId' => $this->group->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Hawks',
            'teamName' => 'Lions',
            'grade' => 'Division 1',
            'status' => 'Created',
        ]);

        $res->assertStatus(422);
    }

    public function test_send_proposal_sends_only_to_opposition_and_selection_fills_date_with_one_time_lock(): void
    {
        Mail::fake();

        $fixture = Fixture::create([
            'id' => 'fix_prop_' . Str::random(6),
            'name' => 'Lions vs Hawks',
            'date' => null,
            'proposed_dates' => [
                '2027-02-01 19:00:00',
                '2027-02-05 19:00:00',
                '2027-02-15 19:00:00',
            ],
            'league_group_id' => $this->group->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Hawks',
            'team_name' => 'Lions',
            'grade' => 'Division 1',
            'status' => 'Created',
            'home_captain_email' => 'home.captain@test.com',
            'opposition_captain_email' => 'opp.captain@test.com',
        ]);

        $sendRes = $this->actingAs($this->admin)
            ->withHeader('Origin', 'http://localhost:8080')
            ->postJson("/api/fixtures/{$fixture->id}/send-proposal");

        $sendRes->assertOk();
        $this->assertEquals(['opp.captain@test.com'], $sendRes->json('to'));
        $this->assertTrue($sendRes->json('fixture.proposalSent'));

        // Verify token is NOT exposed in authenticated fixture JSON
        $this->assertArrayNotHasKey('proposal_token', $sendRes->json('fixture'));
        $this->assertArrayNotHasKey('proposalToken', $sendRes->json('fixture'));

        // Verify email sent strictly to opposition (no home captain CC) with button URLs
        Mail::assertSent(GenericMailable::class, function (GenericMailable $mail) use ($fixture) {
            $hasTo = $mail->hasTo('opp.captain@test.com');
            $noCc = !$mail->hasCc('home.captain@test.com');
            $hasUrl = str_contains($mail->htmlContent, 'http://localhost:8080/fixture-proposal/');
            $hasDates = str_contains($mail->htmlContent, 'Feb 1, 2027')
                && str_contains($mail->htmlContent, 'Feb 5, 2027')
                && str_contains($mail->htmlContent, 'Feb 15, 2027');
            return $hasTo && $noCc && $hasUrl && $hasDates;
        });

        $fixture = $fixture->fresh();
        $token = $fixture->proposal_token;
        $this->assertNotEmpty($token);

        // Public GET proposal summary exposes no captain emails
        $showRes = $this->getJson("/api/fixture-proposal/{$token}");
        $showRes->assertOk();
        $this->assertEquals('Lions', $showRes->json('teamName'));
        $this->assertEquals('Hawks', $showRes->json('oppositionClub'));
        $this->assertCount(3, $showRes->json('proposedDates'));
        $this->assertFalse($showRes->json('proposalLocked'));
        $this->assertArrayNotHasKey('oppositionCaptainEmail', $showRes->json());
        $this->assertArrayNotHasKey('homeCaptainEmail', $showRes->json());

        // Reject invalid date not in proposed list
        $badRes = $this->postJson("/api/fixture-proposal/{$token}/select", [
            'date' => '2027-03-01 19:00:00',
        ]);
        $badRes->assertStatus(422);

        // Confirm valid proposed date
        $selectRes = $this->postJson("/api/fixture-proposal/{$token}/select", [
            'date' => '2027-02-05 19:00:00',
        ]);
        $selectRes->assertOk();
        $this->assertTrue($selectRes->json('proposal.proposalLocked'));
        $this->assertEquals('2027-02-05 19:00:00', $selectRes->json('proposal.proposalSelectedDate.value'));

        // Verify fixture.date was automatically filled
        $fixture = $fixture->fresh();
        $this->assertEquals('2027-02-05 19:00:00', $fixture->date);
        $this->assertEquals('2027-02-05 19:00:00', $fixture->proposal_selected_date);
        $this->assertTrue($fixture->proposal_locked);
        $this->assertEquals('opp.captain@test.com', $fixture->proposal_responded_by);
        $this->assertNotNull($fixture->proposal_responded_at);

        // One-time lock: second attempt returns 409 and does NOT change fixture.date
        $secondRes = $this->postJson("/api/fixture-proposal/{$token}/select", [
            'date' => '2027-02-15 19:00:00',
        ]);
        $secondRes->assertStatus(409);
        $this->assertEquals('2027-02-05 19:00:00', $fixture->fresh()->date);

        // Cannot re-send proposal after lock
        $resendRes = $this->actingAs($this->admin)
            ->postJson("/api/fixtures/{$fixture->id}/send-proposal");
        $resendRes->assertStatus(422);
    }

    public function test_expired_proposal_link_returns_410(): void
    {
        $token = Str::random(48);
        Fixture::create([
            'id' => 'fix_exp_' . Str::random(6),
            'name' => 'Lions vs Hawks',
            'date' => null,
            'proposed_dates' => ['2026-01-01 19:00:00'],
            'league_group_id' => $this->group->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Hawks',
            'team_name' => 'Lions',
            'grade' => 'Division 1',
            'status' => 'Created',
            'proposal_token' => $token,
            'proposal_sent' => true,
            'proposal_expires_at' => now()->subDay(),
            'proposal_locked' => false,
        ]);

        $this->getJson("/api/fixture-proposal/{$token}")
            ->assertOk()
            ->assertJson(['isExpired' => true]);

        $this->postJson("/api/fixture-proposal/{$token}/select", [
            'date' => '2026-01-01 19:00:00',
        ])->assertStatus(410);
    }

    public function test_send_proposal_respects_disabled_email_template_toggle(): void
    {
        Mail::fake();
        $templates = MailHelper::getDefaultTemplates();
        $templates['fixture_proposal']['is_enabled'] = false;
        Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );

        $fixture = Fixture::create([
            'id' => 'fix_dis_' . Str::random(6),
            'name' => 'Lions vs Hawks',
            'date' => null,
            'proposed_dates' => ['2027-02-01 19:00:00'],
            'league_group_id' => $this->group->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Hawks',
            'team_name' => 'Lions',
            'grade' => 'Division 1',
            'status' => 'Created',
            'opposition_captain_email' => 'opp.captain@test.com',
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/fixtures/{$fixture->id}/send-proposal")
            ->assertStatus(422)
            ->assertJson(['notification_disabled' => true]);

        Mail::assertNothingSent();
    }
}
