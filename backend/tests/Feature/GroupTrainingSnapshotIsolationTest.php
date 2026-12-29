<?php

namespace Tests\Feature;

use App\Helpers\SessionTimingHelper;
use App\Models\Grade;
use App\Models\LeagueGroup;
use App\Models\Location;
use App\Models\Member;
use App\Models\Training;
use App\Models\TrainingInvitation;
use App\Models\User;
use App\Services\InvitationSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class GroupTrainingSnapshotIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', SessionTimingHelper::clubTimezone()));
        Location::firstOrCreate(['name' => 'Jobstown Community Centre']);
        Grade::firstOrCreate(['name' => 'Grade A'], ['type' => 'adult']);

        $this->admin = User::create([
            'id' => 'u_admin_snap',
            'first_name' => 'Admin',
            'last_name' => 'User',
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => 'admin_snap@test.com',
            'mobile' => '+1000000099',
            'address' => 'Test',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeAdult(string $first, string $last, int $idx, float $credit = 500.0): array
    {
        $user = User::create([
            'id' => "u_snap_{$idx}",
            'first_name' => $first,
            'last_name' => $last,
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => "snap_{$idx}@test.com",
            'mobile' => sprintf('+353870000%03d', $idx),
            'address' => 'Test',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $member = Member::create([
            'id' => "m_snap_{$idx}",
            'user_id' => $user->id,
            'first_name' => $first,
            'last_name' => $last,
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => "snap_{$idx}@test.com",
            'mobile' => $user->mobile,
            'address' => 'Test',
            'member_type' => 'adult',
            'membership' => true,
            'training_eligible' => true,
            'grade' => 'Grade A',
            'credit' => $credit,
            'status' => 'active',
            'skip_credit_consumption' => false,
        ]);

        return [$user, $member];
    }

    public function test_removing_group_member_does_not_affect_existing_training_roster_or_capacity(): void
    {
        [$u1, $adithya] = $this->makeAdult('Adithya', 'Ajitha', 1);
        [$u2, $ajith] = $this->makeAdult('Ajith', 'Reddy', 2);
        [$u3, $ajo] = $this->makeAdult('Ajo', 'Abraham', 3);
        [$u4, $akhil] = $this->makeAdult('Akhil', 'Maheswaran', 4);
        [$u5, $albin] = $this->makeAdult('Albin', 'Alias', 5);
        [, $newAdult] = $this->makeAdult('New', 'Member', 6);

        $group = LeagueGroup::create([
            'id' => 'lg_' . Str::random(8),
            'name' => 'adult1',
            'group_type' => 'Adult',
        ]);
        $initialIds = [$adithya->id, $ajith->id, $ajo->id, $akhil->id, $albin->id];
        $group->members()->sync($initialIds);

        // Create training with 5 members in adult1
        $createRes = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'Saturday · Jan 2, 2027 · 8:00 PM',
            'startDate' => '2027-01-02 20:00:00',
            'endDate' => '2027-01-16',
            'repeatWeeks' => 3,
            'repeatMonths' => 1,
            'slots' => 5,
            'duration' => '1 hour',
            'fees' => 30.0,
            'coach' => 'Bastian James',
            'location' => 'Jobstown Community Centre',
            'targetType' => 'adult',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $createRes->assertStatus(201);
        $trainingId = $createRes->json('id');
        $sessions = Training::where('parent_id', $trainingId)->orWhere('id', $trainingId)->orderBy('start_date')->get();
        $this->assertCount(3, $sessions);

        // Send and accept invitations for all 5 members
        foreach ([$adithya, $ajith, $ajo, $akhil, $albin] as $m) {
            $this->actingAs($this->admin)->postJson("/api/trainings/{$trainingId}/update-member-invitation", [
                'memberId' => $m->id,
                'sessionIds' => $sessions->pluck('id')->all(),
            ])->assertOk();
        }
        foreach ([[$u1, $adithya], [$u2, $ajith], [$u3, $ajo], [$u4, $akhil], [$u5, $albin]] as [$u, $m]) {
            $ids = TrainingInvitation::where('member_id', $m->id)->where('status', 'open')->pluck('id')->all();
            $this->actingAs($u)->postJson('/api/training-invitations/respond-bulk', [
                'inviteIds' => $ids,
                'status' => 'accepted',
            ])->assertOk();
        }

        $creditBeforeRemoval = (float) $adithya->fresh()->credit;

        // Remove Adithya Ajitha from adult1 group (5 -> 4)
        $remainingFourIds = [$ajith->id, $ajo->id, $akhil->id, $albin->id];
        $this->actingAs($this->admin)->patchJson("/api/league-groups/{$group->id}", [
            'memberIds' => $remainingFourIds,
        ])->assertOk();

        // Trigger invitation sync (simulating member save / profile edit)
        InvitationSyncService::syncMemberInvitations($adithya->fresh());
        InvitationSyncService::syncAllTrainingInvitations(true);

        // Existing training MUST still have slots=5 and include Adithya Ajitha
        $freshTraining = Training::find($trainingId);
        $this->assertSame(5, (int) $freshTraining->slots);
        $this->assertEqualsCanonicalizing($initialIds, $freshTraining->group_member_ids);
        $this->assertSame(
            3,
            TrainingInvitation::where('member_id', $adithya->id)->where('status', 'accepted')->count(),
            'Removed group member must keep accepted invitations on already-created training'
        );
        $this->assertSame($creditBeforeRemoval, (float) $adithya->fresh()->credit);

        // API payload reflects frozen capacity and roster
        $apiFirst = collect($this->actingAs($this->admin)->getJson('/api/trainings')->json())
            ->firstWhere('id', $trainingId);
        $this->assertSame(5, (int) $apiFirst['slots']);
        $this->assertEqualsCanonicalizing($initialIds, $apiFirst['groupMemberIds']);

        // Editing non-group fields on the existing training preserves snapshot and slots=5
        $this->actingAs($this->admin)->patchJson("/api/trainings/{$trainingId}", [
            'coach' => 'Updated Coach',
            'location' => 'Jobstown Community Centre',
            'slots' => 5,
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ])->assertOk();
        $afterEdit = Training::find($trainingId);
        $this->assertSame(5, (int) $afterEdit->slots);
        $this->assertEqualsCanonicalizing($initialIds, $afterEdit->group_member_ids);

        // Creating a NEW training using adult1 now gets only the 4 remaining members and slots=4
        $secondRes = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'Saturday · Feb 6, 2027 · 8:00 PM',
            'startDate' => '2027-02-06 20:00:00',
            'endDate' => '2027-02-20',
            'repeatWeeks' => 3,
            'repeatMonths' => 1,
            'slots' => 4,
            'duration' => '1 hour',
            'fees' => 30.0,
            'coach' => 'Bastian James',
            'location' => 'Jobstown Community Centre',
            'targetType' => 'adult',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $secondRes->assertStatus(201);
        $this->assertSame(4, (int) $secondRes->json('slots'));
        $this->assertEqualsCanonicalizing($remainingFourIds, $secondRes->json('groupMemberIds'));
        $this->assertNotContains($adithya->id, $secondRes->json('groupMemberIds'));

        // Adding a new member to adult1 (4 -> 5) must NOT leak into either already-created training
        $this->actingAs($this->admin)->patchJson("/api/league-groups/{$group->id}", [
            'memberIds' => array_merge($remainingFourIds, [$newAdult->id]),
        ])->assertOk();
        InvitationSyncService::syncAllTrainingInvitations(true);

        $firstAfterAdd = Training::find($trainingId);
        $secondAfterAdd = Training::find($secondRes->json('id'));
        $this->assertSame(5, (int) $firstAfterAdd->slots);
        $this->assertEqualsCanonicalizing($initialIds, $firstAfterAdd->group_member_ids);
        $this->assertSame(4, (int) $secondAfterAdd->slots);
        $this->assertEqualsCanonicalizing($remainingFourIds, $secondAfterAdd->group_member_ids);
    }

    public function test_legacy_group_training_without_snapshot_preserves_removed_accepted_member(): void
    {
        [, $adithya] = $this->makeAdult('Adithya', 'Ajitha', 10);
        [, $ajith] = $this->makeAdult('Ajith', 'Reddy', 11);

        $group = LeagueGroup::create([
            'id' => 'lg_' . Str::random(8),
            'name' => 'adult1-legacy',
            'group_type' => 'Adult',
        ]);
        // Group currently only has Ajith (Adithya was already removed)
        $group->members()->sync([$ajith->id]);

        $tr = Training::create([
            'id' => 'tr_legacy1',
            'parent_id' => 'tr_legacy1',
            'name' => 'Legacy Adult Session',
            'start_date' => '2027-01-02 20:00:00',
            'end_date' => '2027-01-02 21:00:00',
            'repeat_weeks' => 1,
            'repeat_months' => 1,
            'sessions' => 1,
            'slots' => 2,
            'duration' => '1 hour',
            'fees' => 30.0,
            'coach' => 'Bastian James',
            'location' => 'Jobstown Community Centre',
            'status' => 'released',
            'target_type' => 'adult',
            'is_group_training' => true,
            'league_group_ids' => [$group->id],
            'group_member_ids' => null,
        ]);

        TrainingInvitation::create([
            'id' => 'ti_leg1',
            'training_id' => $tr->id,
            'member_id' => $adithya->id,
            'status' => 'accepted',
        ]);

        $this->assertSame(2, (int) $tr->fresh()->slots);
        $this->assertEqualsCanonicalizing([$ajith->id, $adithya->id], $tr->fresh()->effectiveGroupMemberIds());
        $this->assertSame(2, (int) DB::table('trainings')->where('id', $tr->id)->value('slots'));
    }
}
