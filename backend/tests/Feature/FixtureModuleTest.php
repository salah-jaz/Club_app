<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\Grade;
use App\Models\LeagueGroup;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FixtureModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $memberUserWithGroup;
    protected User $memberUserNoGroup;
    protected Member $memberWithGroup;
    protected Member $memberNoGroup;
    protected LeagueGroup $group1;
    protected LeagueGroup $group2;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(
            ['key' => 'match_types'],
            ['value' => json_encode(['Friendly', 'League Cup', 'Championship'])]
        );
        Setting::updateOrCreate(
            ['key' => 'venue_types'],
            ['value' => json_encode(['Home', 'Away', 'Neutral'])]
        );

        Grade::firstOrCreate(['name' => 'Division 1'], ['type' => 'adult']);
        Grade::firstOrCreate(['name' => 'Division 2'], ['type' => 'adult']);

        \App\Models\PlayerPosition::firstOrCreate(['name' => 'Captain']);
        \App\Models\PlayerPosition::firstOrCreate(['name' => 'Player']);

        // Create Admin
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

        // Create Member User with Group
        $this->memberUserWithGroup = User::create([
            'id' => 'u_mem1_' . Str::random(8),
            'first_name' => 'Member',
            'last_name' => 'One',
            'sex' => 'female',
            'dob' => '1992-01-01',
            'email' => 'member1_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000001',
            'address' => 'Mem Addr 1',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->memberWithGroup = Member::create([
            'id' => 'm_' . Str::random(8),
            'user_id' => $this->memberUserWithGroup->id,
            'first_name' => 'Member',
            'last_name' => 'One',
            'email' => $this->memberUserWithGroup->email,
            'sex' => 'female',
            'dob' => '1992-01-01',
            'member_type' => 'adult',
            'membership' => true,
            'status' => 'active',
            'credit' => 50.0,
            'grade' => 'Division 1',
        ]);

        // Create Member User with No Group
        $this->memberUserNoGroup = User::create([
            'id' => 'u_mem2_' . Str::random(8),
            'first_name' => 'Member',
            'last_name' => 'Two',
            'sex' => 'male',
            'dob' => '1995-01-01',
            'email' => 'member2_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000002',
            'address' => 'Mem Addr 2',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->memberNoGroup = Member::create([
            'id' => 'm_' . Str::random(8),
            'user_id' => $this->memberUserNoGroup->id,
            'first_name' => 'Member',
            'last_name' => 'Two',
            'email' => $this->memberUserNoGroup->email,
            'sex' => 'male',
            'dob' => '1995-01-01',
            'member_type' => 'adult',
            'membership' => true,
            'status' => 'active',
            'credit' => 50.0,
            'grade' => 'Division 1',
        ]);

        // Groups
        $this->group1 = LeagueGroup::create([
            'id' => 'lg_grp1_' . Str::random(8),
            'name' => 'Lions Team',
            'description' => 'First League Group',
            'group_type' => 'Adult',
        ]);

        $this->group2 = LeagueGroup::create([
            'id' => 'lg_grp2_' . Str::random(8),
            'name' => 'Tigers Team',
            'description' => 'Second League Group',
            'group_type' => 'Adult',
        ]);

        // Add memberWithGroup to group1
        $this->group1->members()->sync([
            $this->memberWithGroup->id => ['position' => 'Player'],
        ]);
    }

    public function test_settings_returns_match_types_and_venue_types(): void
    {
        $response = $this->actingAs($this->admin)->getJson('/api/settings');
        $response->assertOk();
        $this->assertIsArray($response->json('matchTypes'));
        $this->assertIsArray($response->json('venueTypes'));
        $this->assertContains('Friendly', $response->json('matchTypes'));
        $this->assertContains('Home', $response->json('venueTypes'));
    }

    public function test_settings_can_update_match_types_and_venue_types(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/api/settings', [
            'matchTypes' => ['Friendly', 'Tournament', 'Playoff'],
            'venueTypes' => ['Home', 'Away', 'Neutral Arena'],
        ]);
        $response->assertOk();
        $this->assertContains('Tournament', $response->json('matchTypes'));
        $this->assertContains('Neutral Arena', $response->json('venueTypes'));
    }

    public function test_admin_can_crud_fixtures(): void
    {
        // 1. Create
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Championship Match 1',
            'date' => '2026-08-15 14:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Hawks FC',
            'teamName' => 'Lions Alpha',
            'grade' => 'Division 1',
            'status' => 'Created',
        ]);
        $createRes->assertStatus(201);
        $fixtureId = $createRes->json('id');
        $this->assertNotNull($fixtureId);
        $this->assertEquals('Championship Match 1', $createRes->json('name'));

        // 2. Read (All)
        $listRes = $this->actingAs($this->admin)->getJson('/api/fixtures');
        $listRes->assertOk();
        $ids = collect($listRes->json())->pluck('id')->all();
        $this->assertContains($fixtureId, $ids);

        // 3. Read (Single)
        $showRes = $this->actingAs($this->admin)->getJson('/api/fixtures/' . $fixtureId);
        $showRes->assertOk();
        $this->assertEquals('Championship Match 1', $showRes->json('name'));
        $this->assertEquals('Lions Team', $showRes->json('leagueGroupName'));

        // 4. Update
        $updateRes = $this->actingAs($this->admin)->putJson('/api/fixtures/' . $fixtureId, [
            'name' => 'Championship Match 1 Updated',
            'date' => '2026-08-15 15:30:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Away',
            'oppositionClub' => 'Hawks FC',
            'teamName' => 'Lions Alpha',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
        ]);
        $updateRes->assertOk();
        $this->assertEquals('Championship Match 1 Updated', $updateRes->json('name'));
        $this->assertEquals('Away', $updateRes->json('venueType'));
        $this->assertEquals('Scheduled', $updateRes->json('status'));

        $confirmedRes = $this->actingAs($this->admin)->putJson('/api/fixtures/' . $fixtureId, [
            'name' => 'Championship Match 1 Updated',
            'date' => '2026-08-15 15:30:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Away',
            'oppositionClub' => 'Hawks FC',
            'teamName' => 'Lions Alpha',
            'grade' => 'Division 1',
            'status' => 'Confirmed',
        ]);
        $confirmedRes->assertOk();
        $this->assertEquals('Confirmed', $confirmedRes->json('status'));

        // 5. Delete
        $deleteRes = $this->actingAs($this->admin)->deleteJson('/api/fixtures/' . $fixtureId);
        $deleteRes->assertOk();
        $this->assertDatabaseMissing('fixtures', ['id' => $fixtureId]);
    }

    public function test_editing_existing_fixture_persists_all_fields_for_admin_and_member(): void
    {
        // 1. Admin creates fixture for group1
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Original Name',
            'date' => '2026-08-15 14:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Original Opp Club',
            'teamName' => 'Original Team',
            'grade' => 'Division 1',
            'status' => 'Created',
        ]);
        $createRes->assertStatus(201);
        $fixtureId = $createRes->json('id');

        // 2. Admin edits EVERY field via PATCH (what frontend store uses)
        $patchRes = $this->actingAs($this->admin)->patchJson('/api/fixtures/' . $fixtureId, [
            'name' => 'Admin Updated Name',
            'date' => '2026-09-20 18:30:00',
            'leagueGroupId' => $this->group2->id,
            'matchType' => 'League Cup',
            'venueType' => 'Away',
            'oppositionClub' => 'Admin Updated Opp Club',
            'teamName' => 'Admin Updated Team',
            'grade' => 'Division 2',
            'status' => 'Scheduled',
        ]);
        $patchRes->assertOk();

        // Check backend database persistence
        $fixture = Fixture::find($fixtureId);
        $this->assertEquals('Admin Updated Name', $fixture->name);
        $this->assertEquals('2026-09-20 18:30:00', $fixture->date);
        $this->assertEquals($this->group2->id, $fixture->league_group_id);
        $this->assertEquals('League Cup', $fixture->match_type);
        $this->assertEquals('Away', $fixture->venue_type);
        $this->assertEquals('Admin Updated Opp Club', $fixture->opposition_club);
        $this->assertEquals('Admin Updated Team', $fixture->team_name);
        $this->assertEquals('Division 2', $fixture->grade);
        $this->assertEquals('Scheduled', $fixture->status);

        // 3. Now test member editing a fixture in their group
        // Add member to group2 as well
        $this->group2->members()->sync([
            $this->memberWithGroup->id => ['position' => 'Captain'],
        ]);

        $memberPatchRes = $this->actingAs($this->memberUserWithGroup)->patchJson('/api/fixtures/' . $fixtureId, [
            'name' => 'Member Final Name',
            'date' => '2026-10-05 19:45:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Championship',
            'venueType' => 'Neutral',
            'oppositionClub' => 'Member Final Opp Club',
            'teamName' => 'Member Final Team',
            'grade' => 'Division 1',
            'status' => 'Completed',
        ]);
        $memberPatchRes->assertOk();

        $fixture = $fixture->fresh();
        $this->assertEquals('Member Final Name', $fixture->name);
        $this->assertEquals('2026-10-05 19:45:00', $fixture->date);
        $this->assertEquals($this->group1->id, $fixture->league_group_id);
        $this->assertEquals('Championship', $fixture->match_type);
        $this->assertEquals('Neutral', $fixture->venue_type);
        $this->assertEquals('Member Final Opp Club', $fixture->opposition_club);
        $this->assertEquals('Member Final Team', $fixture->team_name);
        $this->assertEquals('Division 1', $fixture->grade);
        $this->assertEquals('Completed', $fixture->status);

        // 4. Reopen fixture via GET /api/fixtures/{id} (both Admin and Member)
        $adminShow = $this->actingAs($this->admin)->getJson('/api/fixtures/' . $fixtureId);
        $adminShow->assertOk();
        $this->assertEquals('Member Final Name', $adminShow->json('name'));
        $this->assertEquals('2026-10-05T19:45:00', $adminShow->json('date'));
        $this->assertEquals($this->group1->id, $adminShow->json('leagueGroupId'));
        $this->assertEquals('Championship', $adminShow->json('matchType'));
        $this->assertEquals('Neutral', $adminShow->json('venueType'));
        $this->assertEquals('Member Final Opp Club', $adminShow->json('oppositionClub'));
        $this->assertEquals('Member Final Team', $adminShow->json('teamName'));
        $this->assertEquals('Division 1', $adminShow->json('grade'));
        $this->assertEquals('Completed', $adminShow->json('status'));

        $memberShow = $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures/' . $fixtureId);
        $memberShow->assertOk();
        $this->assertEquals('Member Final Name', $memberShow->json('name'));

        // 5. Refresh data via GET /api/sync-data
        $syncRes = $this->actingAs($this->memberUserWithGroup)->getJson('/api/sync-data');
        $syncRes->assertOk();
        $syncedFixtures = collect($syncRes->json('fixtures'));
        $matching = $syncedFixtures->firstWhere('id', $fixtureId);
        $this->assertNotNull($matching);
        $this->assertEquals('Member Final Name', $matching['name']);
        $this->assertEquals('Completed', $matching['status']);
        $this->assertEquals('Championship', $matching['matchType']);
    }

    public function test_family_member_parent_can_edit_fixtures_for_junior_group(): void
    {
        // Create Junior Group
        $juniorGroup = LeagueGroup::create([
            'id' => 'lg_jr_' . Str::random(8),
            'name' => 'Junior Cubs',
            'description' => 'Junior Group',
            'group_type' => 'Junior',
        ]);

        // Create Junior Member linked to parent memberWithGroup (without direct user_id)
        $juniorMember = Member::create([
            'id' => 'm_jr_' . Str::random(8),
            'user_id' => null,
            'parent_member_id' => $this->memberWithGroup->id,
            'first_name' => 'Junior',
            'last_name' => 'One',
            'email' => $this->memberWithGroup->email,
            'sex' => 'female',
            'dob' => '2015-05-01',
            'member_type' => 'junior',
            'membership' => true,
            'status' => 'active',
            'credit' => 0.0,
            'grade' => 'Division 2',
        ]);

        $juniorGroup->members()->sync([
            $juniorMember->id => ['position' => 'Player'],
        ]);

        // Create fixture in junior group by Admin
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Junior Tournament 1',
            'date' => '2026-12-01 10:00:00',
            'leagueGroupId' => $juniorGroup->id,
            'matchType' => 'Tournament',
            'venueType' => 'Home',
            'oppositionClub' => 'Junior Tigers',
            'teamName' => 'Cubs Alpha',
            'grade' => 'Division 2',
            'status' => 'Created',
        ]);
        $createRes->assertStatus(201);
        $fixtureId = $createRes->json('id');

        // Parent memberUserWithGroup edits the junior fixture
        $editRes = $this->actingAs($this->memberUserWithGroup)->patchJson('/api/fixtures/' . $fixtureId, [
            'name' => 'Junior Tournament 1 Updated by Parent',
            'date' => '2026-12-01 11:30:00',
            'leagueGroupId' => $juniorGroup->id,
            'matchType' => 'Friendly',
            'venueType' => 'Away',
            'oppositionClub' => 'Junior Tigers Updated',
            'teamName' => 'Cubs Alpha Updated',
            'grade' => 'Division 2',
            'status' => 'Scheduled',
        ]);
        $editRes->assertOk();
        $this->assertEquals('Junior Tournament 1 Updated by Parent', $editRes->json('name'));
        $this->assertEquals('Scheduled', $editRes->json('status'));

        $fixture = Fixture::find($fixtureId);
        $this->assertEquals('Junior Tournament 1 Updated by Parent', $fixture->name);
        $this->assertEquals('Scheduled', $fixture->status);
    }

    public function test_member_without_groups_cannot_access_fixtures_api(): void
    {
        // Member with no groups gets 403 on GET /api/fixtures
        $this->actingAs($this->memberUserNoGroup)
            ->getJson('/api/fixtures')
            ->assertStatus(403);

        // Cannot create fixture
        $this->actingAs($this->memberUserNoGroup)
            ->postJson('/api/fixtures', [
                'name' => 'Unauthorized Match',
                'date' => '2026-08-20 10:00:00',
                'leagueGroupId' => $this->group1->id,
                'matchType' => 'Friendly',
                'venueType' => 'Home',
                'oppositionClub' => 'Wolves',
                'teamName' => 'Lions Alpha',
                'grade' => 'Division 1',
                'status' => 'Opened',
            ])
            ->assertStatus(403);
    }

    public function test_fixtures_visibility_across_groups_for_admin_and_members(): void
    {
        // Setup Group C and Member 3 (belongs only to Group C)
        $group3 = LeagueGroup::create([
            'id' => 'lg_grp3_' . Str::random(8),
            'name' => 'Eagles Team',
            'description' => 'Third League Group',
            'group_type' => 'Adult',
        ]);

        $memberUserGroup3 = User::create([
            'id' => 'u_mem3_' . Str::random(8),
            'first_name' => 'Member',
            'last_name' => 'Three',
            'sex' => 'male',
            'dob' => '1993-01-01',
            'email' => 'member3_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000003',
            'address' => 'Mem Addr 3',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $member3 = Member::create([
            'id' => 'm_' . Str::random(8),
            'user_id' => $memberUserGroup3->id,
            'first_name' => 'Member',
            'last_name' => 'Three',
            'email' => $memberUserGroup3->email,
            'sex' => 'male',
            'dob' => '1993-01-01',
            'member_type' => 'adult',
            'membership' => true,
            'status' => 'active',
            'credit' => 50.0,
            'grade' => 'Division 1',
        ]);

        $group3->members()->sync([
            $member3->id => ['position' => 'Player'],
        ]);

        // Setup Member 2 in Group B (group2)
        $memberUserGroup2 = User::create([
            'id' => 'u_mem_b_' . Str::random(8),
            'first_name' => 'Member',
            'last_name' => 'Two',
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => 'member_b_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000004',
            'address' => 'Mem Addr B',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $member2 = Member::create([
            'id' => 'm_' . Str::random(8),
            'user_id' => $memberUserGroup2->id,
            'first_name' => 'Member',
            'last_name' => 'Two',
            'email' => $memberUserGroup2->email,
            'sex' => 'male',
            'dob' => '1990-01-01',
            'member_type' => 'adult',
            'membership' => true,
            'status' => 'active',
            'credit' => 50.0,
            'grade' => 'Division 1',
        ]);

        $this->group2->members()->sync([
            $member2->id => ['position' => 'Player'],
        ]);

        // 1. Admin creates a fixture for Group A (group1) -> all members with Fixtures access can see it
        $adminCreateRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Admin Fixture Group A',
            'date' => '2026-08-20 10:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Opp Club A',
            'teamName' => 'Team A',
            'grade' => 'Division 1',
            'status' => 'Opened',
        ]);
        $adminCreateRes->assertStatus(201);
        $fixtureAId = $adminCreateRes->json('id');

        // All members with Fixtures access (memberUserWithGroup, memberUserGroup2, memberUserGroup3) can see fixture A
        $resMem1 = $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures');
        $resMem1->assertOk();
        $this->assertContains($fixtureAId, collect($resMem1->json())->pluck('id')->all());

        $resMem2 = $this->actingAs($memberUserGroup2)->getJson('/api/fixtures');
        $resMem2->assertOk();
        $this->assertContains($fixtureAId, collect($resMem2->json())->pluck('id')->all());

        $resMem3 = $this->actingAs($memberUserGroup3)->getJson('/api/fixtures');
        $resMem3->assertOk();
        $this->assertContains($fixtureAId, collect($resMem3->json())->pluck('id')->all());

        // Single view for fixture A is allowed for all members with fixtures access
        $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures/' . $fixtureAId)->assertOk();
        $this->actingAs($memberUserGroup2)->getJson('/api/fixtures/' . $fixtureAId)->assertOk();
        $this->actingAs($memberUserGroup3)->getJson('/api/fixtures/' . $fixtureAId)->assertOk();
        $this->actingAs($this->admin)->getJson('/api/fixtures/' . $fixtureAId)->assertOk();

        // 2. A member (Member 2 in Group B) creates a fixture for Group B -> all members with access and Admin can see it
        $memberCreateRes = $this->actingAs($memberUserGroup2)->postJson('/api/fixtures', [
            'name' => 'Member Fixture Group B',
            'date' => '2026-08-22 14:00:00',
            'leagueGroupId' => $this->group2->id,
            'matchType' => 'League Cup',
            'venueType' => 'Away',
            'oppositionClub' => 'Opp Club B',
            'teamName' => 'Team B',
            'grade' => 'Division 1',
            'status' => 'Opened',
        ]);
        $memberCreateRes->assertStatus(201);
        $fixtureBId = $memberCreateRes->json('id');

        // Admin can see it
        $adminList = $this->actingAs($this->admin)->getJson('/api/fixtures');
        $adminList->assertOk();
        $this->assertContains($fixtureBId, collect($adminList->json())->pluck('id')->all());
        $this->actingAs($this->admin)->getJson('/api/fixtures/' . $fixtureBId)->assertOk();

        // 3. A member who belongs to Group C but not A or B (memberUserGroup3) can still see both fixtures
        $resMem3AfterBoth = $this->actingAs($memberUserGroup3)->getJson('/api/fixtures');
        $resMem3AfterBoth->assertOk();
        $idsForMem3 = collect($resMem3AfterBoth->json())->pluck('id')->all();
        $this->assertContains($fixtureAId, $idsForMem3);
        $this->assertContains($fixtureBId, $idsForMem3);

        $this->actingAs($memberUserGroup3)->getJson('/api/fixtures/' . $fixtureAId)->assertOk();
        $this->actingAs($memberUserGroup3)->getJson('/api/fixtures/' . $fixtureBId)->assertOk();

        // Member 1 (belongs to Group A, not B) can also see both fixtures
        $resMem1AfterBoth = $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures');
        $resMem1AfterBoth->assertOk();
        $idsForMem1 = collect($resMem1AfterBoth->json())->pluck('id')->all();
        $this->assertContains($fixtureAId, $idsForMem1);
        $this->assertContains($fixtureBId, $idsForMem1);

        // 4. A member with no group membership cannot access Fixtures
        $this->actingAs($this->memberUserNoGroup)->getJson('/api/fixtures')->assertStatus(403);
        $this->actingAs($this->memberUserNoGroup)->getJson('/api/fixtures/' . $fixtureAId)->assertStatus(403);
        $this->actingAs($this->memberUserNoGroup)->getJson('/api/fixtures/' . $fixtureBId)->assertStatus(403);
        $this->actingAs($this->memberUserNoGroup)->postJson('/api/fixtures', [
            'name' => 'Forbidden Fixture',
            'date' => '2026-08-25 10:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Opp Club',
            'teamName' => 'Team',
            'grade' => 'Division 1',
            'status' => 'Opened',
        ])->assertStatus(403);

        // 5. Verify Members still cannot delete fixtures
        $delResMem1 = $this->actingAs($this->memberUserWithGroup)->deleteJson('/api/fixtures/' . $fixtureAId);
        $delResMem1->assertStatus(403);
        $this->assertDatabaseHas('fixtures', ['id' => $fixtureAId]);

        $delResMem2 = $this->actingAs($memberUserGroup2)->deleteJson('/api/fixtures/' . $fixtureBId);
        $delResMem2->assertStatus(403);
        $this->assertDatabaseHas('fixtures', ['id' => $fixtureBId]);

        $delResMem3 = $this->actingAs($memberUserGroup3)->deleteJson('/api/fixtures/' . $fixtureAId);
        $delResMem3->assertStatus(403);
        $this->assertDatabaseHas('fixtures', ['id' => $fixtureAId]);
    }

    /**
     * Regression (a16f105): sendMail was incorrectly locked to admin-only.
     * Members must still send for fixtures in their own groups; cross-group send stays forbidden.
     */
    public function test_member_send_mail_allowed_for_own_group_forbidden_for_other_group(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $templates = \App\Helpers\MailHelper::getDefaultTemplates();
        $templates['fixture_scheduled']['is_enabled'] = true;
        Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );

        $ownGroupFixture = Fixture::create([
            'id' => 'fix_mail_own_' . Str::random(6),
            'name' => 'Own Group Match',
            'date' => '2026-12-01 15:00:00',
            'league_group_id' => $this->group1->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Opp A',
            'team_name' => 'Home A',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
            'home_captain_email' => 'home.a@test.com',
            'opposition_captain_email' => 'opp.a@test.com',
        ]);

        $otherGroupFixture = Fixture::create([
            'id' => 'fix_mail_other_' . Str::random(6),
            'name' => 'Other Group Match',
            'date' => '2026-12-02 15:00:00',
            'league_group_id' => $this->group2->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Away',
            'opposition_club' => 'Opp B',
            'team_name' => 'Home B',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
            'home_captain_email' => 'home.b@test.com',
            'opposition_captain_email' => 'opp.b@test.com',
        ]);

        // Cross-group visibility still allows viewing the other group's fixture.
        $this->actingAs($this->memberUserWithGroup)
            ->getJson('/api/fixtures/' . $otherGroupFixture->id)
            ->assertOk();

        // Member can send mail for their own group fixture.
        $ownSend = $this->actingAs($this->memberUserWithGroup)
            ->postJson('/api/fixtures/' . $ownGroupFixture->id . '/send-mail');
        $ownSend->assertOk();
        $this->assertEquals(['opp.a@test.com'], $ownSend->json('to'));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);

        // Member cannot send mail for another group's fixture (ACL preserved).
        \Illuminate\Support\Facades\Mail::fake();
        $otherSend = $this->actingAs($this->memberUserWithGroup)
            ->postJson('/api/fixtures/' . $otherGroupFixture->id . '/send-mail');
        $otherSend->assertStatus(403);
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        // Member with no groups still cannot send.
        $noGroupSend = $this->actingAs($this->memberUserNoGroup)
            ->postJson('/api/fixtures/' . $ownGroupFixture->id . '/send-mail');
        $noGroupSend->assertStatus(403);

        // Admin with fixtures.edit can send for any group.
        \Illuminate\Support\Facades\Mail::fake();
        $adminSend = $this->actingAs($this->admin)
            ->postJson('/api/fixtures/' . $otherGroupFixture->id . '/send-mail');
        $adminSend->assertOk();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);
    }

    public function test_member_can_create_and_edit_for_their_groups_but_cannot_delete(): void
    {
        // 1. Member creates fixture for group 1 (permitted)
        $createRes = $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures', [
            'name' => 'Member Created Fixture',
            'date' => '2026-09-01 12:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Opp Team',
            'teamName' => 'Our Team',
            'grade' => 'Division 1',
            'status' => 'Opened',
        ]);
        $createRes->assertStatus(201);
        $fixtureId = $createRes->json('id');

        // 2. Member tries to create fixture for group 2 (forbidden)
        $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures', [
            'name' => 'Member Forbidden Group Fixture',
            'date' => '2026-09-01 12:00:00',
            'leagueGroupId' => $this->group2->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Opp Team',
            'teamName' => 'Our Team',
            'grade' => 'Division 1',
            'status' => 'Opened',
        ])->assertStatus(403);

        // 3. Member edits their fixture (permitted)
        $editRes = $this->actingAs($this->memberUserWithGroup)->putJson('/api/fixtures/' . $fixtureId, [
            'name' => 'Member Updated Name',
            'date' => '2026-09-01 13:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Opp Team',
            'teamName' => 'Our Team',
            'grade' => 'Division 1',
            'status' => 'In Progress',
        ]);
        $editRes->assertOk();
        $this->assertEquals('Member Updated Name', $editRes->json('name'));

        // 4. Member tries to delete fixture (STRICTLY FORBIDDEN: 403)
        $delRes = $this->actingAs($this->memberUserWithGroup)->deleteJson('/api/fixtures/' . $fixtureId);
        $delRes->assertStatus(403);
        $this->assertDatabaseHas('fixtures', ['id' => $fixtureId]);
    }

    public function test_adding_and_removing_group_membership_updates_access_automatically(): void
    {
        // Currently, memberNoGroup has 0 groups and is denied
        $this->actingAs($this->memberUserNoGroup)
            ->getJson('/api/fixtures')
            ->assertStatus(403);

        // Add memberNoGroup to group2
        $this->group2->members()->sync([
            $this->memberNoGroup->id => ['position' => 'Player'],
        ]);

        // Now member has access automatically
        $res = $this->actingAs($this->memberUserNoGroup)
            ->getJson('/api/fixtures');
        $res->assertOk();

        // Remove member from group2
        $this->group2->members()->detach($this->memberNoGroup->id);

        // Access is automatically revoked (403)
        $this->actingAs($this->memberUserNoGroup)
            ->getJson('/api/fixtures')
            ->assertStatus(403);
    }

    public function test_match_result_is_optional_on_creation_and_can_be_updated_by_admin(): void
    {
        // 1. Create fixture without match result (match result is optional)
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Championship Quarterfinal',
            'date' => '2026-09-10 14:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Championship',
            'venueType' => 'Home',
            'oppositionClub' => 'Bristol Smashers',
            'teamName' => 'Lions United',
            'grade' => 'Division 1',
            'status' => 'Opened',
        ]);
        $createRes->assertStatus(201);
        $fixtureId = $createRes->json('id');
        $this->assertNull($createRes->json('result'));
        $this->assertNull($createRes->json('homeTotalMatches'));
        $this->assertEquals('Lions United', $createRes->json('homeTeamName'));
        $this->assertEquals('Bristol Smashers', $createRes->json('visitingTeamName'));

        // 2. Admin edits fixture to record Match Result = Win, with table statistics
        $patchRes = $this->actingAs($this->admin)->patchJson('/api/fixtures/' . $fixtureId, [
            'result' => 'Win',
            'homeTeamName' => 'Lions United',
            'homeTotalMatches' => 5,
            'homeTotalGames' => 10,
            'homeTotalPoints' => 210,
            'visitingTeamName' => 'Bristol Smashers',
            'visitingTotalMatches' => 1,
            'visitingTotalGames' => 3,
            'visitingTotalPoints' => 145,
            'status' => 'Closed',
        ]);
        $patchRes->assertOk();
        $this->assertEquals('Win', $patchRes->json('result'));
        $this->assertEquals('Lions United', $patchRes->json('homeTeamName'));
        $this->assertEquals(5, $patchRes->json('homeTotalMatches'));
        $this->assertEquals(10, $patchRes->json('homeTotalGames'));
        $this->assertEquals(210, $patchRes->json('homeTotalPoints'));
        $this->assertEquals('Bristol Smashers', $patchRes->json('visitingTeamName'));
        $this->assertEquals(1, $patchRes->json('visitingTotalMatches'));
        $this->assertEquals(3, $patchRes->json('visitingTotalGames'));
        $this->assertEquals(145, $patchRes->json('visitingTotalPoints'));

        // 3. Database verification
        $fixture = Fixture::find($fixtureId);
        $this->assertEquals('Win', $fixture->result);
        $this->assertEquals('Lions United', $fixture->home_team_name);
        $this->assertEquals(5, $fixture->home_total_matches);
        $this->assertEquals(10, $fixture->home_total_games);
        $this->assertEquals(210, $fixture->home_total_points);
        $this->assertEquals('Bristol Smashers', $fixture->visiting_team_name);
        $this->assertEquals(1, $fixture->visiting_total_matches);
        $this->assertEquals(3, $fixture->visiting_total_games);
        $this->assertEquals(145, $fixture->visiting_total_points);

        // 4. Reload fixture (View Fixture page API)
        $showRes = $this->actingAs($this->admin)->getJson('/api/fixtures/' . $fixtureId);
        $showRes->assertOk();
        $this->assertEquals('Win', $showRes->json('result'));
        $this->assertEquals(5, $showRes->json('homeTotalMatches'));
        $this->assertEquals(10, $showRes->json('homeTotalGames'));
        $this->assertEquals(210, $showRes->json('homeTotalPoints'));
        $this->assertEquals(1, $showRes->json('visitingTotalMatches'));
        $this->assertEquals(3, $showRes->json('visitingTotalGames'));
        $this->assertEquals(145, $showRes->json('visitingTotalPoints'));
    }

    public function test_authorized_member_can_edit_match_result_and_stats_and_clear_result(): void
    {
        // 1. Create fixture for group1
        $fixture = Fixture::create([
            'id' => 'fix_res_' . Str::random(6),
            'name' => 'League Match Round 3',
            'date' => '2026-09-15 18:00:00',
            'league_group_id' => $this->group1->id,
            'match_type' => 'League Cup',
            'venue_type' => 'Away',
            'opposition_club' => 'Oxford Racquets',
            'team_name' => 'Lions Team',
            'grade' => 'Division 1',
            'status' => 'In Progress',
            'result' => 'Win',
            'home_team_name' => 'Lions Team',
            'home_total_matches' => 4,
            'home_total_games' => 9,
            'home_total_points' => 195,
            'visiting_team_name' => 'Oxford Racquets',
            'visiting_total_matches' => 2,
            'visiting_total_games' => 5,
            'visiting_total_points' => 160,
        ]);

        // 2. Member who belongs to group1 edits the result to "Loss" and updates scores
        $memberPatch = $this->actingAs($this->memberUserWithGroup)->patchJson('/api/fixtures/' . $fixture->id, [
            'result' => 'Loss',
            'homeTotalMatches' => 2,
            'homeTotalGames' => 4,
            'homeTotalPoints' => 150,
            'visitingTotalMatches' => 4,
            'visitingTotalGames' => 8,
            'visitingTotalPoints' => 190,
        ]);
        $memberPatch->assertOk();
        $this->assertEquals('Loss', $memberPatch->json('result'));
        $this->assertEquals(2, $memberPatch->json('homeTotalMatches'));
        $this->assertEquals(4, $memberPatch->json('visitingTotalMatches'));

        // 3. Member clears the match result back to optional/null
        $clearPatch = $this->actingAs($this->memberUserWithGroup)->patchJson('/api/fixtures/' . $fixture->id, [
            'result' => '',
            'homeTotalMatches' => null,
            'homeTotalGames' => null,
            'homeTotalPoints' => null,
            'visitingTotalMatches' => null,
            'visitingTotalGames' => null,
            'visitingTotalPoints' => null,
        ]);
        $clearPatch->assertOk();
        $this->assertNull($clearPatch->json('result'));
        $this->assertNull($clearPatch->json('homeTotalMatches'));
        $this->assertNull($clearPatch->json('visitingTotalMatches'));

        // 4. Sync endpoint reloads cleared state accurately
        $syncRes = $this->actingAs($this->memberUserWithGroup)->getJson('/api/sync-data');
        $syncRes->assertOk();
        $item = collect($syncRes->json('fixtures'))->firstWhere('id', $fixture->id);
        $this->assertNotNull($item);
        $this->assertNull($item['result']);

        // 5. Unauthorized member (not belonging to group1) cannot edit fixture result
        // Create user in another group
        $otherUser = User::create([
            'id' => 'u_other_' . Str::random(8),
            'first_name' => 'Other',
            'last_name' => 'User',
            'sex' => 'male',
            'dob' => '1991-01-01',
            'email' => 'other_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000099',
            'address' => 'Other Addr',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);
        $otherMember = Member::create([
            'id' => 'm_oth_' . Str::random(8),
            'user_id' => $otherUser->id,
            'first_name' => 'Other',
            'last_name' => 'Member',
            'email' => $otherUser->email,
            'sex' => 'male',
            'dob' => '1991-01-01',
            'member_type' => 'adult',
            'membership' => true,
            'status' => 'active',
            'credit' => 50.0,
            'grade' => 'Division 1',
        ]);
        $this->group2->members()->sync([
            $otherMember->id => ['position' => 'Player'],
        ]);

        $unauthRes = $this->actingAs($otherUser)->patchJson('/api/fixtures/' . $fixture->id, [
            'result' => 'Win',
            'homeTotalMatches' => 6,
        ]);
        $unauthRes->assertStatus(403);
    }

    public function test_fixture_date_and_time_persists_in_club_timezone(): void
    {
        Setting::updateOrCreate(['key' => 'timezone'], ['value' => 'Europe/Dublin']);
        \App\Helpers\SessionTimingHelper::applyClubTimezone();

        // 1. Admin creates a fixture for December 1, 2026, at 1:00 PM
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Tuesday · Dec 1, 2026 · 1:00 PM',
            'date' => '2026-12-01T13:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'League',
            'venueType' => 'Home',
            'oppositionClub' => 'Dublin City BC',
            'teamName' => 'Home Tigers',
            'grade' => 'Division 1',
            'status' => 'Opened',
        ]);
        $createRes->assertCreated();
        $fixtureId = $createRes->json('id');
        $this->assertEquals('2026-12-01T13:00:00', $createRes->json('date'));

        // Verify stored in DB
        $fixture = Fixture::find($fixtureId);
        $this->assertEquals('2026-12-01 13:00:00', $fixture->date);

        // 2. Member who belongs to group1 can view exact same date
        $showRes = $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures/' . $fixtureId);
        $showRes->assertOk();
        $this->assertEquals('2026-12-01T13:00:00', $showRes->json('date'));

        // 3. Edit fixture to December 2, 2026, at 2:00 PM
        $editRes = $this->actingAs($this->memberUserWithGroup)->patchJson('/api/fixtures/' . $fixtureId, [
            'name' => 'Wednesday · Dec 2, 2026 · 2:00 PM',
            'date' => '2026-12-02T14:00',
        ]);
        $editRes->assertOk();
        $this->assertEquals('2026-12-02T14:00:00', $editRes->json('date'));

        // Verify in DB and fresh retrieval
        $fixture->refresh();
        $this->assertEquals('2026-12-02 14:00:00', $fixture->date);
        $this->assertEquals('Wednesday · Dec 2, 2026 · 2:00 PM', $fixture->name);
    }

    public function test_january_1_2027_2pm_fixture_reproduction(): void
    {
        Setting::updateOrCreate(['key' => 'timezone'], ['value' => 'Europe/Dublin']);
        \App\Helpers\SessionTimingHelper::applyClubTimezone();

        // 1. Admin creates a fixture for January 1, 2027, at 2:00 PM (14:00)
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Friday · Jan 1, 2027 · 2:00 PM',
            'date' => '2027-01-01T14:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Opposition Club',
            'teamName' => 'Home Team',
            'grade' => 'Beginner',
            'status' => 'Opened',
        ]);
        $createRes->assertCreated();
        $fixtureId = $createRes->json('id');
        $this->assertEquals('2027-01-01T14:00:00', $createRes->json('date'));
        $this->assertEquals('Friday · Jan 1, 2027 · 2:00 PM', $createRes->json('name'));

        // Verify stored directly in DB as 2027-01-01 14:00:00 without shift
        $fixture = Fixture::find($fixtureId);
        $this->assertEquals('2027-01-01 14:00:00', $fixture->date);

        // 2. Member view
        $showRes = $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures/' . $fixtureId);
        $showRes->assertOk();
        $this->assertEquals('2027-01-01T14:00:00', $showRes->json('date'));

        // 3. Member edits it to January 2, 2027, at 3:30 PM (15:30)
        $editRes = $this->actingAs($this->memberUserWithGroup)->patchJson('/api/fixtures/' . $fixtureId, [
            'name' => 'Saturday · Jan 2, 2027 · 3:30 PM',
            'date' => '2027-01-02T15:30',
        ]);
        $editRes->assertOk();
        $this->assertEquals('2027-01-02T15:30:00', $editRes->json('date'));

        $fixture->refresh();
        $this->assertEquals('2027-01-02 15:30:00', $fixture->date);
        $this->assertEquals('Saturday · Jan 2, 2027 · 3:30 PM', $fixture->name);
    }

    public function test_fixture_club_location_persists_and_reloads_correctly(): void
    {
        // 1. Create fixture with clubLocation
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Location Test Match',
            'date' => '2026-11-10 18:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'League',
            'venueType' => 'Home',
            'oppositionClub' => 'Court Masters',
            'teamName' => 'Lions Alpha',
            'grade' => 'Division 1',
            'status' => 'Created',
            'clubLocation' => 'Center Court Hall A',
        ]);
        $createRes->assertStatus(201);
        $fixtureId = $createRes->json('id');
        $this->assertEquals('Center Court Hall A', $createRes->json('clubLocation'));

        // DB check
        $fixture = Fixture::find($fixtureId);
        $this->assertEquals('Center Court Hall A', $fixture->club_location);

        // 2. Member reloads via GET /api/fixtures/{id}
        $showRes = $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures/' . $fixtureId);
        $showRes->assertOk();
        $this->assertEquals('Center Court Hall A', $showRes->json('clubLocation'));

        // 3. Update club location
        $updateRes = $this->actingAs($this->memberUserWithGroup)->patchJson('/api/fixtures/' . $fixtureId, [
            'clubLocation' => 'Olympic Arena',
        ]);
        $updateRes->assertOk();
        $this->assertEquals('Olympic Arena', $updateRes->json('clubLocation'));
        $this->assertEquals('Olympic Arena', $fixture->fresh()->club_location);
    }

    public function test_fixture_captain_emails_support_comma_separated_and_reject_semicolons_and_invalid_formats(): void
    {
        // 1. Valid multiple comma-separated emails with surrounding whitespace
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Email Test Match',
            'date' => '2026-11-12 19:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Smash Club',
            'teamName' => 'Lions Alpha',
            'grade' => 'Division 1',
            'status' => 'Created',
            'homeCaptainEmail' => ' captain1@example.com , captain2@example.com ',
            'oppositionCaptainEmail' => 'opp1@example.com, opp2@example.com',
        ]);
        $createRes->assertStatus(201);
        $fixtureId = $createRes->json('id');
        $this->assertEquals('captain1@example.com, captain2@example.com', $createRes->json('homeCaptainEmail'));
        $this->assertEquals('opp1@example.com, opp2@example.com', $createRes->json('oppositionCaptainEmail'));

        // 2. Reject semicolon separated emails
        $semicolonRes = $this->actingAs($this->admin)->patchJson('/api/fixtures/' . $fixtureId, [
            'homeCaptainEmail' => 'captain1@example.com; captain2@example.com',
        ]);
        $semicolonRes->assertStatus(422);

        $semicolonOppRes = $this->actingAs($this->admin)->patchJson('/api/fixtures/' . $fixtureId, [
            'oppositionCaptainEmail' => 'opp1@example.com; opp2@example.com',
        ]);
        $semicolonOppRes->assertStatus(422);

        // 3. Reject invalid email address format
        $invalidEmailRes = $this->actingAs($this->admin)->patchJson('/api/fixtures/' . $fixtureId, [
            'homeCaptainEmail' => 'valid@example.com, not-an-email',
        ]);
        $invalidEmailRes->assertStatus(422);

        // 4. Update with single valid address
        $validSingle = $this->actingAs($this->memberUserWithGroup)->patchJson('/api/fixtures/' . $fixtureId, [
            'homeCaptainEmail' => 'single@example.com',
            'oppositionCaptainEmail' => 'single-opp@example.com',
        ]);
        $validSingle->assertOk();
        $this->assertEquals('single@example.com', $validSingle->json('homeCaptainEmail'));
        $this->assertEquals('single-opp@example.com', $validSingle->json('oppositionCaptainEmail'));
    }

    public function test_send_fixture_mail_validates_and_delivers_using_mail_system(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        // Ensure template is enabled
        $templates = \App\Helpers\MailHelper::getDefaultTemplates();
        $templates['fixture_scheduled']['is_enabled'] = true;
        \App\Models\Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );

        // Create fixture with captain emails
        $fixture = Fixture::create([
            'id' => 'fix_mail_' . Str::random(6),
            'name' => 'Cup Semi-Final',
            'date' => '2026-11-20 15:00:00',
            'league_group_id' => $this->group1->id,
            'match_type' => 'Tournament',
            'venue_type' => 'Home',
            'opposition_club' => 'Titans BC',
            'team_name' => 'Lions Team',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
            'club_location' => 'Main Sports Complex',
            'home_captain_email' => 'home.captain@test.com, manager@test.com',
            'opposition_captain_email' => 'opp.captain@titans.com',
        ]);

        // 1. Send mail without opposition recipient (To) should fail with 422
        $failRes = $this->actingAs($this->admin)->postJson('/api/fixtures/send-mail', [
            'name' => 'Test',
            'date' => '2026-11-20',
            'teamName' => 'Team',
            'oppositionClub' => 'Opp',
            'homeCaptainEmail' => 'onlyhome@test.com',
        ]);
        $failRes->assertStatus(422);
        $this->assertStringContainsString('Opposition Club / Team Captain Email', $failRes->json('message'));

        // 2. When template toggle is OFF, sending fails with 422 and clear disabled message
        $templates['fixture_scheduled']['is_enabled'] = false;
        \App\Models\Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );

        $disabledRes = $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $disabledRes->assertStatus(422);
        $this->assertStringContainsString('disabled', $disabledRes->json('message'));
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        // Re-enable template for subsequent tests
        $templates['fixture_scheduled']['is_enabled'] = true;
        \App\Models\Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );

        // 3. Send mail via POST /api/fixtures/{id}/send-mail with To, CC, and subject
        \Illuminate\Support\Facades\Mail::fake();
        $sendRes = $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $sendRes->assertOk();
        $this->assertEquals(['opp.captain@titans.com'], $sendRes->json('to'));
        $this->assertEquals(['home.captain@test.com', 'manager@test.com'], $sendRes->json('cc'));
        $this->assertCount(3, $sendRes->json('recipients'));

        // Verify exactly 1 email sent with To and CC
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, function ($mail) {
            return $mail->hasTo('opp.captain@titans.com') &&
                $mail->hasCc('home.captain@test.com') &&
                $mail->hasCc('manager@test.com') &&
                $mail->customSubject === 'Lions Team vs Titans BC - November 20, 2026';
        });

        // 3a. Verify database persistence of email_sent status
        $fixture->refresh();
        $this->assertTrue((bool)$fixture->email_sent);
        $this->assertNotNull($fixture->email_sent_at);

        // 3b. Verify GET /api/fixtures/{id} returns emailSent = true after page refresh/reload
        $getRes = $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures/' . $fixture->id);
        $getRes->assertOk();
        $this->assertTrue($getRes->json('emailSent'));
        $this->assertTrue($getRes->json('email_sent'));
        $this->assertNotNull($getRes->json('emailSentAt'));

        // 3c. Subsequent deliberate resend succeeds and sends another email
        \Illuminate\Support\Facades\Mail::fake();
        $resendAttempt = $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $resendAttempt->assertOk();
        $this->assertEquals('Fixture notification email sent successfully.', $resendAttempt->json('message'));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);

        // 3d. Verify concurrent in-flight request prevention via lock
        $lockFixture = Fixture::create([
            'id' => 'fix_lock_' . Str::random(6),
            'name' => 'Concurrency Match',
            'date' => '2026-11-29 15:00:00',
            'league_group_id' => $this->group1->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Eagles FC',
            'team_name' => 'Lions Team',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
            'opposition_captain_email' => 'opp@eagles.com',
        ]);

        $lock = \Illuminate\Support\Facades\Cache::lock("fixture_mail_send_{$lockFixture->id}", 20);
        $lock->get();

        $concurrentRes = $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures/' . $lockFixture->id . '/send-mail');
        $concurrentRes->assertStatus(422);
        $this->assertStringContainsString('already in progress', $concurrentRes->json('message'));

        $lock->release();

        // 4. Test duplicate prevention across To and CC
        \Illuminate\Support\Facades\Mail::fake();
        $dupSend = $this->actingAs($this->admin)->postJson('/api/fixtures/send-mail', [
            'name' => 'Custom Cup Final',
            'date' => '2026-12-01 19:30:00',
            'teamName' => 'RTR',
            'oppositionClub' => 'NSR',
            'matchType' => 'Final',
            'venueType' => 'Home',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
            'clubLocation' => 'National Arena',
            'oppositionCaptainEmail' => 'nsr@test.com, shared@test.com',
            'homeCaptainEmail' => 'rtr@test.com, shared@test.com, rtr@test.com',
        ]);
        $dupSend->assertOk();
        $this->assertEquals(['nsr@test.com', 'shared@test.com'], $dupSend->json('to'));
        // 'shared@test.com' was in both To and CC, so it is removed from CC
        $this->assertEquals(['rtr@test.com'], $dupSend->json('cc'));

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, function ($mail) {
            $html = $mail->htmlContent ?? $mail->build()->html;
            return $mail->hasTo('nsr@test.com') &&
                $mail->hasTo('shared@test.com') &&
                $mail->hasCc('rtr@test.com') &&
                !$mail->hasCc('shared@test.com') &&
                $mail->customSubject === 'RTR vs NSR - December 1, 2026' &&
                str_contains($html, 'RTR') &&
                str_contains($html, 'NSR') &&
                str_contains($html, 'Final') &&
                str_contains($html, 'Home') &&
                str_contains($html, 'National Arena') &&
                str_contains($html, 'Scheduled');
        });

        // 5. Invalid email addresses fail with 422
        $invalidEmailRes = $this->actingAs($this->admin)->postJson('/api/fixtures/send-mail', [
            'name' => 'Invalid Test',
            'date' => '2026-12-01 19:30:00',
            'teamName' => 'RTR',
            'oppositionClub' => 'NSR',
            'oppositionCaptainEmail' => 'invalid-email-address',
        ]);
        $invalidEmailRes->assertStatus(422);
        $this->assertStringContainsString('invalid email', $invalidEmailRes->json('message'));

        // 6. Semicolon email separator fails with 422
        $semicolonRes = $this->actingAs($this->admin)->postJson('/api/fixtures/send-mail', [
            'name' => 'Semicolon Test',
            'date' => '2026-12-01 19:30:00',
            'teamName' => 'RTR',
            'oppositionClub' => 'NSR',
            'oppositionCaptainEmail' => 'opp1@test.com; opp2@test.com',
        ]);
        $semicolonRes->assertStatus(422);
        $this->assertStringContainsString('comma-separated', $semicolonRes->json('message'));

        // 7. Verify success response message format
        $this->assertEquals('Fixture notification email sent successfully.', $dupSend->json('message'));
    }

    public function test_legacy_fixture_statuses_safely_map_to_new_statuses(): void
    {
        // 1. Storing with legacy status 'Opened' gets saved/formatted as 'Created'
        $resOpened = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Legacy Opened Match',
            'date' => '2026-11-15 14:00:00',
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'Friendly',
            'venueType' => 'Home',
            'oppositionClub' => 'Club A',
            'teamName' => 'Team A',
            'grade' => 'Division 1',
            'status' => 'Opened',
        ]);
        $resOpened->assertStatus(201);
        $this->assertEquals('Created', $resOpened->json('status'));
        $fixtureId = $resOpened->json('id');
        $this->assertEquals('Created', Fixture::find($fixtureId)->status);

        // 2. Updating with legacy status 'In Progress' gets saved/formatted as 'Scheduled'
        $resProg = $this->actingAs($this->admin)->patchJson('/api/fixtures/' . $fixtureId, [
            'status' => 'In Progress',
        ]);
        $resProg->assertOk();
        $this->assertEquals('Scheduled', $resProg->json('status'));
        $this->assertEquals('Scheduled', Fixture::find($fixtureId)->status);

        // 3. Updating with legacy status 'Closed' gets saved/formatted as 'Completed'
        $resClosed = $this->actingAs($this->admin)->patchJson('/api/fixtures/' . $fixtureId, [
            'status' => 'Closed',
        ]);
        $resClosed->assertOk();
        $this->assertEquals('Completed', $resClosed->json('status'));
        $this->assertEquals('Completed', Fixture::find($fixtureId)->status);

        // 4. Storing with new statuses directly
        $resNew = $this->actingAs($this->admin)->patchJson('/api/fixtures/' . $fixtureId, [
            'status' => 'Created',
        ]);
        $resNew->assertOk();
        $this->assertEquals('Created', $resNew->json('status'));
    }

    public function test_send_fixture_mail_failure_leaves_button_enabled_and_does_not_mark_sent(): void
    {
        $templates = \App\Helpers\MailHelper::getDefaultTemplates();
        $templates['fixture_scheduled']['is_enabled'] = true;
        \App\Models\Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );

        $fixture = Fixture::create([
            'id' => 'fix_fail_' . Str::random(6),
            'name' => 'Retry Test Match',
            'date' => '2026-11-25 15:00:00',
            'league_group_id' => $this->group1->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Hawks FC',
            'team_name' => 'Lions Team',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
            'opposition_captain_email' => 'opp@hawks.com',
        ]);

        \Illuminate\Support\Facades\Mail::shouldReceive('to')->once()->andThrow(new \Exception('SMTP connection timeout'));

        $errorRes = $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $errorRes->assertStatus(500);

        // Verify fixture is NOT marked as sent after delivery failure
        $fixture->refresh();
        $this->assertFalse((bool)$fixture->email_sent);
        $this->assertNull($fixture->email_sent_at);
    }

    public function test_send_fixture_mail_retry_succeeds_and_marks_as_sent(): void
    {
        $templates = \App\Helpers\MailHelper::getDefaultTemplates();
        $templates['fixture_scheduled']['is_enabled'] = true;
        \App\Models\Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );

        $fixture = Fixture::create([
            'id' => 'fix_retry_ok_' . Str::random(6),
            'name' => 'Retry OK Match',
            'date' => '2026-11-25 15:00:00',
            'league_group_id' => $this->group1->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Hawks FC',
            'team_name' => 'Lions Team',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
            'opposition_captain_email' => 'opp@hawks.com',
            'email_sent' => false,
        ]);

        \Illuminate\Support\Facades\Mail::fake();
        $retryRes = $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $retryRes->assertOk();

        $fixture->refresh();
        $this->assertTrue((bool)$fixture->email_sent);
        $this->assertNotNull($fixture->email_sent_at);

        // Subsequent send succeeds and allows deliberate resending
        \Illuminate\Support\Facades\Mail::fake();
        $resendRes = $this->actingAs($this->memberUserWithGroup)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $resendRes->assertOk();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);
    }

    public function test_create_fixture_allows_past_date_and_persists_correctly(): void
    {
        $pastDate = '2024-03-15 14:00:00';
        $createRes = $this->actingAs($this->admin)->postJson('/api/fixtures', [
            'name' => 'Past Date Match',
            'date' => $pastDate,
            'leagueGroupId' => $this->group1->id,
            'matchType' => 'League',
            'venueType' => 'Home',
            'oppositionClub' => 'Old Rivals',
            'teamName' => 'Senior Team',
            'grade' => 'Division 1',
            'status' => 'Completed',
            'result' => 'Won',
        ]);

        $createRes->assertCreated();
        $fixtureId = $createRes->json('id');
        $this->assertEquals('Past Date Match', $createRes->json('name'));
        $this->assertEquals('2024-03-15T14:00:00', $createRes->json('date'));

        // Verify retrieval via show endpoint
        $showRes = $this->actingAs($this->admin)->getJson('/api/fixtures/' . $fixtureId);
        $showRes->assertOk();
        $this->assertEquals('2024-03-15T14:00:00', $showRes->json('date'));

        // Verify listing includes the past fixture
        $listRes = $this->actingAs($this->admin)->getJson('/api/fixtures');
        $listRes->assertOk();
        $fixtureIds = collect($listRes->json())->pluck('id')->all();
        $this->assertContains($fixtureId, $fixtureIds);
    }

    public function test_resending_fixture_emails_multiple_times_succeeds_and_updates_email_sent_at(): void
    {
        $templates = \App\Helpers\MailHelper::getDefaultTemplates();
        $templates['fixture_scheduled']['is_enabled'] = true;
        \App\Models\Setting::updateOrCreate(
            ['key' => 'email_templates'],
            ['value' => json_encode($templates)]
        );

        $fixture = Fixture::create([
            'id' => 'fix_resend_' . Str::random(6),
            'name' => 'Resend Verification Match',
            'date' => '2026-11-28 10:00:00',
            'league_group_id' => $this->group1->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Panthers FC',
            'teamName' => 'Lions Team',
            'team_name' => 'Lions Team',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
            'opposition_captain_email' => 'opp@panthers.com',
            'home_captain_email' => 'home@lions.com',
            'email_sent' => false,
        ]);

        // First send
        \Illuminate\Support\Facades\Mail::fake();
        $send1 = $this->actingAs($this->admin)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $send1->assertOk();
        $this->assertEquals('Fixture notification email sent successfully.', $send1->json('message'));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);

        $fixture->refresh();
        $this->assertTrue((bool)$fixture->email_sent);
        $firstSentAt = $fixture->email_sent_at;
        $this->assertNotNull($firstSentAt);

        // Second send (resend)
        \Illuminate\Support\Facades\Mail::fake();
        $send2 = $this->actingAs($this->admin)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $send2->assertOk();
        $this->assertEquals('Fixture notification email sent successfully.', $send2->json('message'));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);

        $fixture->refresh();
        $this->assertTrue((bool)$fixture->email_sent);
        $this->assertNotNull($fixture->email_sent_at);

        // Third send (resend again)
        \Illuminate\Support\Facades\Mail::fake();
        $send3 = $this->actingAs($this->admin)->postJson('/api/fixtures/' . $fixture->id . '/send-mail');
        $send3->assertOk();
        $this->assertEquals('Fixture notification email sent successfully.', $send3->json('message'));
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\GenericMailable::class, 1);
    }

    public function test_member_fixture_visibility_filtered_by_group_type_and_family(): void
    {
        $juniorGroup = LeagueGroup::create([
            'id' => 'lg_jr_vis_' . Str::random(6),
            'name' => 'Junior Hawks',
            'description' => 'Junior Group',
            'group_type' => 'Junior',
        ]);

        $adultFixture = Fixture::create([
            'id' => 'fix_adult_' . Str::random(6),
            'name' => 'Adult League Match',
            'date' => '2026-12-10 19:00:00',
            'league_group_id' => $this->group1->id,
            'match_type' => 'League Cup',
            'venue_type' => 'Home',
            'opposition_club' => 'Adult Opp',
            'team_name' => 'Adult Team',
            'grade' => 'Division 1',
            'status' => 'Scheduled',
        ]);

        $juniorFixture = Fixture::create([
            'id' => 'fix_junior_' . Str::random(6),
            'name' => 'Junior League Match',
            'date' => '2026-12-11 10:00:00',
            'league_group_id' => $juniorGroup->id,
            'match_type' => 'Friendly',
            'venue_type' => 'Home',
            'opposition_club' => 'Junior Opp',
            'team_name' => 'Junior Team',
            'grade' => 'Division 2',
            'status' => 'Scheduled',
        ]);

        // Junior-only user
        $juniorUser = User::create([
            'id' => 'u_jr_' . Str::random(6),
            'first_name' => 'Junior',
            'last_name' => 'Only',
            'sex' => 'male',
            'dob' => '2014-01-01',
            'email' => 'jr_' . Str::random(6) . '@test.com',
            'mobile' => '+1000000088',
            'address' => 'Jr Addr',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);
        $juniorMember = Member::create([
            'id' => 'm_jr_' . Str::random(6),
            'user_id' => $juniorUser->id,
            'first_name' => 'Junior',
            'last_name' => 'Only',
            'email' => $juniorUser->email,
            'sex' => 'male',
            'dob' => '2014-01-01',
            'member_type' => 'junior',
            'membership' => true,
            'status' => 'active',
            'credit' => 0,
            'grade' => 'Division 2',
        ]);
        $juniorGroup->members()->attach($juniorMember->id, ['position' => 'Player']);

        // 1. No group -> 403
        $this->actingAs($this->memberUserNoGroup)
            ->getJson('/api/fixtures')
            ->assertStatus(403);

        // 2. Adult-only member -> sees only Adult fixture
        $adultIds = collect(
            $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures')->assertOk()->json()
        )->pluck('id')->all();
        $this->assertContains($adultFixture->id, $adultIds);
        $this->assertNotContains($juniorFixture->id, $adultIds);
        $this->actingAs($this->memberUserWithGroup)
            ->getJson('/api/fixtures/' . $juniorFixture->id)
            ->assertStatus(403);

        // 3. Junior-only member -> sees only Junior fixture
        $juniorIds = collect(
            $this->actingAs($juniorUser)->getJson('/api/fixtures')->assertOk()->json()
        )->pluck('id')->all();
        $this->assertContains($juniorFixture->id, $juniorIds);
        $this->assertNotContains($adultFixture->id, $juniorIds);
        $this->actingAs($juniorUser)
            ->getJson('/api/fixtures/' . $adultFixture->id)
            ->assertStatus(403);

        // 4. Family: 1 adult in Adult group + juniors linked to parent with junior in Junior group -> sees BOTH
        $child1 = Member::create([
            'id' => 'm_c1_' . Str::random(6),
            'user_id' => null,
            'parent_member_id' => $this->memberWithGroup->id,
            'first_name' => 'Child',
            'last_name' => 'One',
            'email' => $this->memberWithGroup->email,
            'sex' => 'female',
            'dob' => '2015-01-01',
            'member_type' => 'junior',
            'membership' => true,
            'status' => 'active',
            'credit' => 0,
            'grade' => 'Division 2',
        ]);
        $juniorGroup->members()->attach($child1->id, ['position' => 'Player']);

        $familyIds = collect(
            $this->actingAs($this->memberUserWithGroup)->getJson('/api/fixtures')->assertOk()->json()
        )->pluck('id')->all();
        $this->assertContains($adultFixture->id, $familyIds);
        $this->assertContains($juniorFixture->id, $familyIds);
        $this->actingAs($this->memberUserWithGroup)
            ->getJson('/api/fixtures/' . $juniorFixture->id)
            ->assertOk();
    }
}


