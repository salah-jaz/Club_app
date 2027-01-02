<?php

namespace Tests\Feature;

use App\Models\AdminRole;
use App\Models\Fixture;
use App\Models\Grade;
use App\Models\LeagueGroup;
use App\Models\Location;
use App\Models\Member;
use App\Models\PlayInvitation;
use App\Models\PlaySchedule;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FixtureCreatePlayScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $memberUser;
    private Member $member1;
    private Member $member2;
    private LeagueGroup $group;
    private Location $loc1;
    private Location $loc2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loc1 = Location::firstOrCreate(['name' => 'Main Hall']);
        $this->loc2 = Location::firstOrCreate(['name' => 'OldBawn Community School']);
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

        $this->memberUser = User::create([
            'id' => 'u_mem_' . Str::random(8),
            'first_name' => 'Member',
            'last_name' => 'One',
            'sex' => 'female',
            'dob' => '1992-01-01',
            'email' => 'mem_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000001',
            'address' => 'Mem Addr',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->member1 = Member::create([
            'id' => 'm_' . Str::random(8),
            'user_id' => $this->memberUser->id,
            'first_name' => 'Member',
            'last_name' => 'One',
            'email' => $this->memberUser->email,
            'sex' => 'female',
            'dob' => '1992-01-01',
            'member_type' => 'adult',
            'membership' => true,
            'status' => 'active',
            'credit' => 50.0,
            'grade' => 'Division 1',
        ]);

        $memberUser2 = User::create([
            'id' => 'u_mem2_' . Str::random(8),
            'first_name' => 'Member',
            'last_name' => 'Two',
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => 'mem2_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000002',
            'address' => 'Mem Addr 2',
            'password' => bcrypt('password'),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->member2 = Member::create([
            'id' => 'm_' . Str::random(8),
            'user_id' => $memberUser2->id,
            'first_name' => 'Member',
            'last_name' => 'Two',
            'email' => $memberUser2->email,
            'sex' => 'male',
            'dob' => '1990-01-01',
            'member_type' => 'adult',
            'membership' => true,
            'status' => 'active',
            'credit' => 50.0,
            'grade' => 'Division 1',
        ]);

        $this->group = LeagueGroup::create([
            'id' => 'lg_' . Str::random(8),
            'name' => 'L2',
            'description' => 'Ladies 2',
            'group_type' => 'Adult',
        ]);
        $this->group->members()->sync([$this->member1->id, $this->member2->id]);
    }

    public function test_admin_can_create_open_play_schedule_from_fixture(): void
    {
        $fixture = Fixture::create([
            'id' => 'fix_' . Str::random(8),
            'name' => 'AeroShuttle L2 vs Swords L3 - Cup',
            'date' => '2026-10-21 20:00:00',
            'league_group_id' => $this->group->id,
            'match_type' => 'Cup',
            'venue_type' => 'Home',
            'opposition_club' => 'Swords L3',
            'team_name' => 'AeroShuttle L2',
            'club_location' => $this->loc2->name,
            'grade' => 'Div 9',
            'status' => 'Confirmed',
        ]);

        $res = $this->actingAs($this->admin)
            ->postJson("/api/fixtures/{$fixture->id}/create-play-schedule");

        $res->assertCreated()
            ->assertJson([
                'name' => 'AeroShuttle L2 vs Swords L3 - Cup',
                'location' => $this->loc2->name,
                'status' => 'open',
                'isLeagueMatch' => true,
                'leagueGroupIds' => [$this->group->id],
                'players' => 2,
                'courts' => 2,
            ]);

        $scheduleId = $res->json('id');
        $this->assertDatabaseHas('play_schedules', [
            'id' => $scheduleId,
            'name' => 'AeroShuttle L2 vs Swords L3 - Cup',
            'location' => $this->loc2->name,
            'status' => 'open',
            'is_league_match' => true,
            'players' => 2,
        ]);
        $this->assertEquals(0, PlayInvitation::where('schedule_id', $scheduleId)->count());
        $this->assertDatabaseHas('fixtures', [
            'id' => $fixture->id,
            'play_schedule_id' => $scheduleId,
        ]);

        // Clicking again must NOT create a duplicate play schedule
        $res2 = $this->actingAs($this->admin)
            ->postJson("/api/fixtures/{$fixture->id}/create-play-schedule");

        $res2->assertStatus(409)
            ->assertJson([
                'playScheduleId' => $scheduleId,
                'hasPlaySchedule' => true,
            ]);
        $this->assertEquals(1, PlaySchedule::count());

        // Fixture GET endpoint reports the linked play schedule so the button stays disabled
        $this->actingAs($this->admin)
            ->getJson("/api/fixtures/{$fixture->id}")
            ->assertOk()
            ->assertJson([
                'id' => $fixture->id,
                'playScheduleId' => $scheduleId,
                'hasPlaySchedule' => true,
            ]);
    }

    public function test_away_fixture_without_club_location_falls_back_to_configured_location(): void
    {
        $fixture = Fixture::create([
            'id' => 'fix_' . Str::random(8),
            'name' => 'AeroShuttle M5 vs Swords M4',
            'date' => '2026-10-29 20:00:00',
            'league_group_id' => $this->group->id,
            'match_type' => 'Cup',
            'venue_type' => 'Away',
            'opposition_club' => 'Swords M4',
            'team_name' => 'AeroShuttle M5',
            'club_location' => null,
            'grade' => 'Div 9',
            'status' => 'Completed',
        ]);

        $res = $this->actingAs($this->admin)
            ->postJson("/api/fixtures/{$fixture->id}/create-play-schedule");

        $res->assertCreated()
            ->assertJson([
                'name' => 'AeroShuttle M5 vs Swords M4',
                'location' => $this->loc1->name,
                'status' => 'open',
                'isLeagueMatch' => true,
                'leagueGroupIds' => [$this->group->id],
            ]);
    }

    public function test_member_cannot_create_play_schedule_from_fixture(): void
    {
        $fixture = Fixture::create([
            'id' => 'fix_' . Str::random(8),
            'name' => 'Restricted Fixture',
            'date' => '2026-11-06 19:00:00',
            'league_group_id' => $this->group->id,
            'match_type' => 'Cup',
            'venue_type' => 'Home',
            'opposition_club' => 'Velocity M2',
            'team_name' => 'AeroShuttle M1',
            'club_location' => $this->loc2->name,
            'grade' => 'Div 6',
            'status' => 'Confirmed',
        ]);

        $this->actingAs($this->memberUser)
            ->postJson("/api/fixtures/{$fixture->id}/create-play-schedule")
            ->assertStatus(403);

        $this->assertEquals(0, PlaySchedule::count());
    }

    public function test_admin_without_schedule_create_permission_is_forbidden(): void
    {
        $perm = Permission::firstOrCreate(
            ['id' => 'fixtures.view'],
            ['module' => 'fixtures', 'action' => 'view', 'label' => 'View fixtures']
        );
        $role = AdminRole::create([
            'id' => 'role_' . Str::random(8),
            'name' => 'Fixture Viewer Only',
            'is_super' => false,
            'is_system' => false,
        ]);
        $role->permissions()->sync([$perm->id]);

        $restrictedAdmin = User::create([
            'id' => 'u_radmin_' . Str::random(8),
            'first_name' => 'Limited',
            'last_name' => 'Admin',
            'sex' => 'male',
            'dob' => '1990-01-01',
            'email' => 'ladmin_' . Str::random(8) . '@test.com',
            'mobile' => '+1000000099',
            'address' => 'Addr',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'status' => 'active',
            'is_super_admin' => false,
            'admin_role_id' => $role->id,
        ]);

        $fixture = Fixture::create([
            'id' => 'fix_' . Str::random(8),
            'name' => 'Permission Fixture',
            'date' => '2026-11-06 19:00:00',
            'league_group_id' => $this->group->id,
            'match_type' => 'Cup',
            'venue_type' => 'Home',
            'opposition_club' => 'Velocity M2',
            'team_name' => 'AeroShuttle M1',
            'club_location' => $this->loc2->name,
            'grade' => 'Div 6',
            'status' => 'Confirmed',
        ]);

        $this->actingAs($restrictedAdmin)
            ->postJson("/api/fixtures/{$fixture->id}/create-play-schedule")
            ->assertStatus(403);

        $this->assertEquals(0, PlaySchedule::count());
    }
}
