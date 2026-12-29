<?php

namespace Tests\Feature;

use App\Helpers\SessionTimingHelper;
use App\Models\Grade;
use App\Models\LeagueGroup;
use App\Models\Location;
use App\Models\Member;
use App\Models\Training;
use App\Models\TrainingInvitation;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regression: after Team A grows 2→4, new members get invites and are charged on accept,
 * but Accepted status must persist in Admin/Member portals (no orphan debit).
 */
class GroupTrainingAcceptAfterRosterGrowthTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-10-01 09:00:00', SessionTimingHelper::clubTimezone()));
        Location::firstOrCreate(['name' => 'Main Hall']);
        Grade::firstOrCreate(['name' => 'Grade A'], ['type' => 'junior']);

        $this->admin = User::create([
            'id' => 'u_admin_roster',
            'first_name' => 'Admin',
            'last_name' => 'User',
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => 'admin_roster@test.com',
            'mobile' => '+1000000001',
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

    private function makeParentAndJunior(string $suffix, float $credit = 500.0): array
    {
        $parentUser = User::create([
            'id' => 'u_p_' . $suffix,
            'first_name' => 'Parent',
            'last_name' => $suffix,
            'sex' => 'female',
            'dob' => '1985-01-01',
            'email' => "parent_{$suffix}@test.com",
            'mobile' => '+1' . substr(crc32($suffix) . '0000000', 0, 10),
            'address' => 'Test',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $parent = Member::create([
            'id' => 'm_p_' . $suffix,
            'user_id' => $parentUser->id,
            'first_name' => 'Parent',
            'last_name' => $suffix,
            'sex' => 'female',
            'dob' => '1985-01-01',
            'email' => "parent_{$suffix}@test.com",
            'mobile' => $parentUser->mobile,
            'address' => 'Test',
            'member_type' => 'adult',
            'membership' => true,
            'training_eligible' => false,
            'grade' => 'Grade A',
            'credit' => $credit,
            'status' => 'active',
            'skip_credit_consumption' => false,
        ]);

        $junior = Member::create([
            'id' => 'm_j_' . $suffix,
            'user_id' => $parentUser->id,
            'parent_member_id' => $parent->id,
            'first_name' => 'Junior',
            'last_name' => $suffix,
            'sex' => 'male',
            'dob' => '2015-01-01',
            'email' => "junior_{$suffix}@test.com",
            'mobile' => $parentUser->mobile,
            'address' => 'Test',
            'member_type' => 'junior',
            'membership' => true,
            'training_eligible' => true,
            'grade' => 'Grade A',
            'credit' => 0,
            'status' => 'active',
            'skip_credit_consumption' => false,
        ]);

        return [$parentUser, $parent, $junior];
    }

    private function makeAdult(string $suffix, bool $trainingEligible, float $credit = 500.0): array
    {
        $user = User::create([
            'id' => 'u_a_' . $suffix,
            'first_name' => 'Adult',
            'last_name' => $suffix,
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => "adult_{$suffix}@test.com",
            'mobile' => '+2' . substr(crc32($suffix) . '0000000', 0, 10),
            'address' => 'Test',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $member = Member::create([
            'id' => 'm_a_' . $suffix,
            'user_id' => $user->id,
            'first_name' => 'Adult',
            'last_name' => $suffix,
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => "adult_{$suffix}@test.com",
            'mobile' => $user->mobile,
            'address' => 'Test',
            'member_type' => 'adult',
            'membership' => true,
            'training_eligible' => $trainingEligible,
            'grade' => 'Grade A',
            'credit' => $credit,
            'status' => 'active',
            'skip_credit_consumption' => false,
        ]);

        return [$user, $member];
    }

    public function test_new_junior_group_members_accept_persists_status_and_debits_once(): void
    {
        [$u1, $p1, $j1] = $this->makeParentAndJunior('one');
        [$u2, $p2, $j2] = $this->makeParentAndJunior('two');
        [$u3, $p3, $j3] = $this->makeParentAndJunior('three');
        [$u4, $p4, $j4] = $this->makeParentAndJunior('four');

        $group = LeagueGroup::create([
            'id' => (string) Str::uuid(),
            'name' => 'Team A',
            'group_type' => 'Junior',
        ]);
        $group->members()->sync([$j1->id, $j2->id]);

        $create = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'Team A Training',
            'startDate' => '2026-10-08 14:00:00',
            'endDate' => '2026-10-22',
            'repeatWeeks' => 3,
            'repeatMonths' => 1,
            'slots' => 2,
            'duration' => '1 hour',
            'fees' => 90.0,
            'coach' => 'Coach',
            'location' => 'Main Hall',
            'targetType' => 'junior',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $create->assertStatus(201);
        $parentId = $create->json('id');
        $sessions = Training::where('parent_id', $parentId)->orWhere('id', $parentId)->orderBy('start_date')->get();
        $this->assertCount(3, $sessions);
        $this->assertSame(2, (int) $sessions[0]->slots);

        foreach ([$j1, $j2] as $junior) {
            $this->actingAs($this->admin)->postJson("/api/trainings/{$sessions[0]->id}/update-member-invitation", [
                'memberId' => $junior->id,
                'sessionIds' => $sessions->pluck('id')->all(),
            ])->assertOk();
        }

        foreach ([[$u1, $j1], [$u2, $j2]] as [$user, $junior]) {
            $ids = TrainingInvitation::where('member_id', $junior->id)->where('status', 'open')->pluck('id')->all();
            $this->actingAs($user)->postJson('/api/training-invitations/respond-bulk', [
                'inviteIds' => $ids,
                'status' => 'accepted',
            ])->assertOk();
            $this->assertSame(
                3,
                TrainingInvitation::where('member_id', $junior->id)->where('status', 'accepted')->count()
            );
        }

        // Grow Team A 2 → 4: already-created training stays frozen at slots=2 and original roster.
        $group->members()->sync([$j1->id, $j2->id, $j3->id, $j4->id]);
        $this->assertSame(2, (int) $sessions[0]->fresh()->slots);
        $this->assertEqualsCanonicalizing([$j1->id, $j2->id], $sessions[0]->fresh()->group_member_ids);

        // A NEW training created with the grown group picks up slots=4 and all 4 members.
        $newCreate = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'Team A Training v2',
            'startDate' => '2026-11-05 14:00:00',
            'endDate' => '2026-11-19',
            'repeatWeeks' => 3,
            'repeatMonths' => 1,
            'slots' => 4,
            'duration' => '1 hour',
            'fees' => 90.0,
            'coach' => 'Coach',
            'location' => 'Main Hall',
            'targetType' => 'junior',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $newCreate->assertStatus(201);
        $newParentId = $newCreate->json('id');
        $newSessions = Training::where('parent_id', $newParentId)->orWhere('id', $newParentId)->orderBy('start_date')->get();
        $this->assertSame(4, (int) $newSessions[0]->slots);
        $this->assertEqualsCanonicalizing([$j1->id, $j2->id, $j3->id, $j4->id], $newSessions[0]->group_member_ids);

        foreach ([$j3, $j4] as $junior) {
            $this->actingAs($this->admin)->postJson("/api/trainings/{$newSessions[0]->id}/update-member-invitation", [
                'memberId' => $junior->id,
                'sessionIds' => $newSessions->pluck('id')->all(),
            ])->assertOk();
        }

        $creditBefore = (float) $p3->fresh()->credit;
        $ids3 = TrainingInvitation::where('member_id', $j3->id)->where('status', 'open')->pluck('id')->all();
        $this->assertNotEmpty($ids3);

        $res = $this->actingAs($u3)->postJson('/api/training-invitations/respond-bulk', [
            'inviteIds' => $ids3,
            'status' => 'accepted',
        ]);
        $res->assertOk();

        $accepted = TrainingInvitation::where('member_id', $j3->id)->where('status', 'accepted')->count();
        $openLeft = TrainingInvitation::where('member_id', $j3->id)->where('status', 'open')->count();
        $debits = Transaction::where('member_id', $p3->id)->where('type', 'debit')->count();
        $creditAfter = (float) $p3->fresh()->credit;

        $this->assertSame(3, $accepted, 'Accepted status must persist after roster growth accept');
        $this->assertSame(0, $openLeft);
        $this->assertSame(1, $debits, 'Wallet must be debited exactly once');
        $this->assertSame(90.0, round($creditBefore - $creditAfter, 2));

        // Admin sync-data style listing still sees accepted
        $list = $this->actingAs($this->admin)->getJson('/api/training-invitations');
        $list->assertOk();
        $adminAccepted = collect($list->json())->where('memberId', $j3->id)->where('status', 'accepted')->count();
        $this->assertSame(3, $adminAccepted);

        $memberList = $this->actingAs($u3)->getJson('/api/training-invitations');
        $memberAccepted = collect($memberList->json())->where('memberId', $j3->id)->where('status', 'accepted')->count();
        $this->assertSame(3, $memberAccepted);
    }

    public function test_group_adult_accept_with_training_eligible_false_does_not_orphan_debit(): void
    {
        [$u1, $a1] = $this->makeAdult('one', true);
        [$u2, $a2] = $this->makeAdult('two', true);
        [$u3, $a3] = $this->makeAdult('three', false); // group roster allows; sync treats as ineligible
        [$u4, $a4] = $this->makeAdult('four', false);

        $group = LeagueGroup::create([
            'id' => (string) Str::uuid(),
            'name' => 'Team A Adults',
            'group_type' => 'Adult',
        ]);
        $group->members()->sync([$a1->id, $a2->id]);

        $create = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'Adult Team Training',
            'startDate' => '2026-10-08 14:00:00',
            'endDate' => '2026-10-22',
            'repeatWeeks' => 3,
            'repeatMonths' => 1,
            'slots' => 2,
            'duration' => '1 hour',
            'fees' => 90.0,
            'coach' => 'Coach',
            'location' => 'Main Hall',
            'targetType' => 'adult',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $create->assertStatus(201);
        $parentId = $create->json('id');
        $sessions = Training::where('parent_id', $parentId)->orWhere('id', $parentId)->orderBy('start_date')->get();

        foreach ([$a1, $a2] as $adult) {
            $this->actingAs($this->admin)->postJson("/api/trainings/{$sessions[0]->id}/update-member-invitation", [
                'memberId' => $adult->id,
                'sessionIds' => $sessions->pluck('id')->all(),
            ])->assertOk();
            $ids = TrainingInvitation::where('member_id', $adult->id)->where('status', 'open')->pluck('id')->all();
            $this->actingAs($adult->user_id === $u1->id ? $u1 : $u2)->postJson('/api/training-invitations/respond-bulk', [
                'inviteIds' => $ids,
                'status' => 'accepted',
            ])->assertOk();
        }

        // Growing the group does not alter the already-created training snapshot or capacity.
        $group->members()->sync([$a1->id, $a2->id, $a3->id, $a4->id]);
        $this->assertSame(2, (int) $sessions[0]->fresh()->slots);
        $this->assertEqualsCanonicalizing([$a1->id, $a2->id], $sessions[0]->fresh()->group_member_ids);

        // A NEW training created with the grown group includes a3 (training_eligible=false).
        $newCreate = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'Adult Team Training v2',
            'startDate' => '2026-11-05 14:00:00',
            'endDate' => '2026-11-19',
            'repeatWeeks' => 3,
            'repeatMonths' => 1,
            'slots' => 4,
            'duration' => '1 hour',
            'fees' => 90.0,
            'coach' => 'Coach',
            'location' => 'Main Hall',
            'targetType' => 'adult',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $newCreate->assertStatus(201);
        $newParentId = $newCreate->json('id');
        $newSessions = Training::where('parent_id', $newParentId)->orWhere('id', $newParentId)->orderBy('start_date')->get();
        $this->assertSame(4, (int) $newSessions[0]->slots);

        $this->actingAs($this->admin)->postJson("/api/trainings/{$newSessions[0]->id}/update-member-invitation", [
            'memberId' => $a3->id,
            'sessionIds' => $newSessions->pluck('id')->all(),
        ])->assertOk();

        $creditBefore = (float) $a3->fresh()->credit;
        $ids = TrainingInvitation::where('member_id', $a3->id)->where('status', 'open')->pluck('id')->all();
        $this->assertCount(3, $ids);

        $res = $this->actingAs($u3)->postJson('/api/training-invitations/respond-bulk', [
            'inviteIds' => $ids,
            'status' => 'accepted',
        ]);
        $res->assertOk();

        $accepted = TrainingInvitation::where('member_id', $a3->id)->where('status', 'accepted')->count();
        $debits = Transaction::where('member_id', $a3->id)->where('type', 'debit')->count();
        $this->assertSame(3, $accepted, 'Group roster members must keep Accepted after wallet debit');
        $this->assertSame(1, $debits);
        $this->assertSame(90.0, round($creditBefore - (float) $a3->fresh()->credit, 2));

        $adminAccepted = collect($this->actingAs($this->admin)->getJson('/api/training-invitations')->json())
            ->where('memberId', $a3->id)
            ->where('status', 'accepted')
            ->count();
        $this->assertSame(3, $adminAccepted);

        $memberAccepted = collect($this->actingAs($u3)->getJson('/api/training-invitations')->json())
            ->where('memberId', $a3->id)
            ->where('status', 'accepted')
            ->count();
        $this->assertSame(3, $memberAccepted);
    }

    public function test_sequential_self_wallet_accept_does_not_orphan_later_sessions(): void
    {
        [$user, $adult] = $this->makeAdult('seq', true);

        $group = LeagueGroup::create([
            'id' => (string) Str::uuid(),
            'name' => 'Team Seq',
            'group_type' => 'Adult',
        ]);
        $group->members()->sync([$adult->id]);

        $create = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'Seq Training',
            'startDate' => '2026-10-08 14:00:00',
            'endDate' => '2026-10-22',
            'repeatWeeks' => 3,
            'repeatMonths' => 1,
            'slots' => 1,
            'duration' => '1 hour',
            'fees' => 90.0,
            'coach' => 'Coach',
            'location' => 'Main Hall',
            'targetType' => 'adult',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $create->assertStatus(201);
        $parentId = $create->json('id');
        $sessions = Training::where('parent_id', $parentId)->orWhere('id', $parentId)->orderBy('start_date')->get();

        foreach ($sessions as $session) {
            $this->actingAs($this->admin)->postJson("/api/trainings/{$session->id}/release", [
                'memberIds' => [$adult->id],
            ])->assertOk();
        }

        $invites = TrainingInvitation::where('member_id', $adult->id)
            ->get()
            ->sortBy(fn ($inv) => $sessions->search(fn ($s) => $s->id === $inv->training_id))
            ->values();
        $this->assertCount(3, $invites);

        // Accept first session alone, then remaining two — wallet save must not wipe open invites.
        $this->actingAs($user)->postJson('/api/training-invitations/' . $invites[0]->id . '/respond', [
            'status' => 'accepted',
        ])->assertOk();
        $this->assertSame('accepted', $invites[0]->fresh()->status);

        $this->actingAs($user)->postJson('/api/training-invitations/respond-bulk', [
            'inviteIds' => [$invites[1]->id, $invites[2]->id],
            'status' => 'accepted',
        ])->assertOk();

        $this->assertSame(3, TrainingInvitation::where('member_id', $adult->id)->where('status', 'accepted')->count());
        $this->assertSame(2, Transaction::where('member_id', $adult->id)->where('type', 'debit')->count());
    }

    /**
     * Group training capacity stays frozen at the creation-time snapshot even when
     * the group later grows (e.g. 4 → 6). Both finished and upcoming sessions of
     * the existing training preserve slots=4; a newly created training picks up 6.
     */
    public function test_existing_training_keeps_creation_capacity_after_roster_growth(): void
    {
        [$u1, $p1, $j1] = $this->makeParentAndJunior('f1');
        [$u2, $p2, $j2] = $this->makeParentAndJunior('f2');
        [$u3, $p3, $j3] = $this->makeParentAndJunior('f3');
        [$u4, $p4, $j4] = $this->makeParentAndJunior('f4');
        [$u5, $p5, $j5] = $this->makeParentAndJunior('f5');
        [$u6, $p6, $j6] = $this->makeParentAndJunior('f6');

        $group = LeagueGroup::create([
            'id' => (string) Str::uuid(),
            'name' => 'Monday 6PM',
            'group_type' => 'Junior',
        ]);
        $group->members()->sync([$j1->id, $j2->id, $j3->id, $j4->id]);

        Carbon::setTestNow(Carbon::parse('2026-11-01 09:00:00', SessionTimingHelper::clubTimezone()));

        $create = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'November 2026(Monday)6:00PM',
            'startDate' => '2026-11-02 19:00:00',
            'endDate' => '2026-11-30',
            'repeatWeeks' => 5,
            'repeatMonths' => 1,
            'slots' => 4,
            'duration' => '1 hour',
            'fees' => 100.0,
            'coach' => 'Coach',
            'location' => 'Main Hall',
            'targetType' => 'junior',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $create->assertStatus(201);
        $parentId = $create->json('id');
        $sessions = Training::where('parent_id', $parentId)->orWhere('id', $parentId)->orderBy('start_date')->get();
        $this->assertCount(5, $sessions);
        $this->assertSame(4, (int) $sessions[0]->slots);

        foreach ([$j1, $j2, $j3, $j4] as $junior) {
            $this->actingAs($this->admin)->postJson("/api/trainings/{$sessions[0]->id}/update-member-invitation", [
                'memberId' => $junior->id,
                'sessionIds' => $sessions->pluck('id')->all(),
            ])->assertOk();
        }

        foreach ([[$u1, $j1], [$u2, $j2], [$u3, $j3], [$u4, $j4]] as [$user, $junior]) {
            $ids = TrainingInvitation::where('member_id', $junior->id)->where('status', 'open')->pluck('id')->all();
            $this->actingAs($user)->postJson('/api/training-invitations/respond-bulk', [
                'inviteIds' => $ids,
                'status' => 'accepted',
            ])->assertOk();
        }

        // Roster grows 4 → 6; existing training must stay at slots=4 and original 4 members.
        $group->members()->sync([$j1->id, $j2->id, $j3->id, $j4->id, $j5->id, $j6->id]);

        // Mid-month: earlier weekly sessions are finished; later ones still upcoming.
        Carbon::setTestNow(Carbon::parse('2026-11-18 13:00:00', SessionTimingHelper::clubTimezone()));

        foreach ($sessions as $session) {
            $fresh = $session->fresh();
            $this->assertSame(4, (int) $fresh->getRawOriginal('slots'));
            $this->assertSame(4, (int) $fresh->slots, 'Existing sessions must keep creation-time capacity');
            $this->assertEqualsCanonicalizing(
                [$j1->id, $j2->id, $j3->id, $j4->id],
                $fresh->group_member_ids
            );
        }

        $apiList = $this->actingAs($this->admin)->getJson('/api/trainings');
        $apiList->assertOk();
        foreach ($sessions as $session) {
            $apiSession = collect($apiList->json())->firstWhere('id', $session->id);
            $this->assertNotNull($apiSession);
            $this->assertSame(4, (int) $apiSession['slots']);
        }

        // A NEW training created with the grown group uses slots=6 and all 6 members.
        $newCreate = $this->actingAs($this->admin)->postJson('/api/trainings', [
            'name' => 'December 2026(Monday)6:00PM',
            'startDate' => '2026-12-07 19:00:00',
            'endDate' => '2026-12-28',
            'repeatWeeks' => 4,
            'repeatMonths' => 1,
            'slots' => 6,
            'duration' => '1 hour',
            'fees' => 100.0,
            'coach' => 'Coach',
            'location' => 'Main Hall',
            'targetType' => 'junior',
            'isGroupTraining' => true,
            'leagueGroupIds' => [$group->id],
        ]);
        $newCreate->assertStatus(201);
        $this->assertSame(6, (int) $newCreate->json('slots'));
        $this->assertEqualsCanonicalizing(
            [$j1->id, $j2->id, $j3->id, $j4->id, $j5->id, $j6->id],
            $newCreate->json('groupMemberIds')
        );
    }
}
