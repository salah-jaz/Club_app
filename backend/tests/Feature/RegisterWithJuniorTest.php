<?php

namespace Tests\Feature;

use App\Models\Grade;
use App\Models\Member;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RegisterWithJuniorTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Grade::firstOrCreate(['name' => 'Beginner'], ['type' => 'junior']);
        Grade::firstOrCreate(['name' => 'B'], ['type' => 'adult']);

        $this->admin = User::create([
            'id' => 'u_adm_' . Str::random(6),
            'first_name' => 'Admin',
            'last_name' => 'Tester',
            'sex' => 'male',
            'dob' => '1985-01-01',
            'email' => 'admin_' . Str::random(6) . '@test.com',
            'mobile' => '0000000000',
            'address' => 'Club HQ',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'is_super_admin' => true,
            'status' => 'active',
        ]);
    }

    public function test_register_without_junior_still_works(): void
    {
        $email = 'adult_only_' . Str::random(6) . '@test.com';
        $res = $this->postJson('/api/register', [
            'firstName' => 'Alone',
            'lastName' => 'Adult',
            'sex' => 'female',
            'dob' => '1990-05-10',
            'email' => $email,
            'mobile' => '1234567890',
            'address' => '1 Main St',
            'password' => 'secret123',
            'agreedToPrivacy' => true,
        ]);

        $res->assertStatus(201);
        $userId = $res->json('user_id');

        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'email' => $email,
            'status' => 'created',
        ]);
        $this->assertDatabaseMissing('members', [
            'user_id' => $userId,
        ]);
    }

    public function test_register_with_junior_blocks_junior_approval_until_parent_approved_and_auto_links(): void
    {
        $email = 'family_' . Str::random(6) . '@test.com';
        $juniorFirst = 'Kiddo' . Str::random(4);

        // 1. Register adult + 1 minimal junior (no BI Member ID, no nickname)
        $res = $this->postJson('/api/register', [
            'firstName' => 'Parent',
            'lastName' => 'Sample',
            'sex' => 'female',
            'dob' => '1992-03-15',
            'email' => $email,
            'mobile' => '9876543210',
            'address' => '42 Park Lane',
            'password' => 'secret123',
            'agreedToPrivacy' => true,
            'registerJunior' => true,
            'junior' => [
                'firstName' => $juniorFirst,
                'lastName' => 'Sample',
                'dob' => '2018-07-20',
                'sex' => 'male',
            ],
        ]);

        $res->assertStatus(201);
        $userId = $res->json('user_id');

        $junior = Member::where('user_id', $userId)
            ->where('member_type', 'junior')
            ->first();

        $this->assertNotNull($junior);
        $this->assertSame('pending', $junior->status);
        $this->assertNull($junior->parent_member_id);
        $this->assertNull($junior->bi_member_id);
        $this->assertNull($junior->nickname);
        $this->assertSame($email, $junior->email);

        // 2. Listing pending users MUST keep adult's own name (not overwritten by pending junior)
        $usersRes = $this->actingAs($this->admin)->getJson('/api/users?status=created');
        $usersRes->assertStatus(200);
        $pendingUserRow = collect($usersRes->json())->firstWhere('id', $userId);
        $this->assertNotNull($pendingUserRow);
        $this->assertSame('Parent', $pendingUserRow['firstName']);
        $this->assertSame('Sample', $pendingUserRow['lastName']);

        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'first_name' => 'Parent',
            'last_name' => 'Sample',
        ]);

        // 3. Trying to approve junior FIRST must be blocked with clear message
        $blockRes = $this->actingAs($this->admin)->postJson("/api/members/{$junior->id}/approve", [
            'grade' => 'Beginner',
            'membership' => true,
            'trainingEligible' => true,
        ]);
        $blockRes->assertStatus(422)
            ->assertJson([
                'message' => 'Please approve the adult parent account first before approving this junior.',
            ]);
        $this->assertSame('pending', $junior->fresh()->status);

        // 4. Approving the adult parent MUST succeed and auto-link the pending junior
        $approveParentRes = $this->actingAs($this->admin)->postJson("/api/users/{$userId}/approve", [
            'memberType' => 'adult',
            'grade' => 'B',
            'membership' => true,
            'trainingEligible' => false,
        ]);
        $approveParentRes->assertStatus(200);
        $adultMemberId = $approveParentRes->json('member.id');
        $this->assertNotEmpty($adultMemberId);

        $junior->refresh();
        $this->assertSame('pending', $junior->status);
        $this->assertSame($adultMemberId, $junior->parent_member_id);

        // 5. Now approving the junior MUST succeed and keep parent_member_id linked to adult
        $approveJuniorRes = $this->actingAs($this->admin)->postJson("/api/members/{$junior->id}/approve", [
            'grade' => 'Beginner',
            'membership' => true,
            'trainingEligible' => true,
            'playEligible' => false,
        ]);
        $approveJuniorRes->assertStatus(200);

        $junior->refresh();
        $this->assertSame('active', $junior->status);
        $this->assertSame($adultMemberId, $junior->parent_member_id);
        $this->assertSame($adultMemberId, $approveJuniorRes->json('member.parentMemberId'));
    }

    public function test_register_with_duplicate_junior_is_rejected_without_creating_user(): void
    {
        $dupFirst = 'DupKid' . Str::random(4);
        $parentEmail1 = 'dup1_' . Str::random(6) . '@test.com';
        $parentEmail2 = 'dup2_' . Str::random(6) . '@test.com';

        $this->postJson('/api/register', [
            'firstName' => 'First',
            'lastName' => 'Parent',
            'sex' => 'male',
            'dob' => '1988-01-01',
            'email' => $parentEmail1,
            'mobile' => '1111111111',
            'address' => '1 St',
            'password' => 'secret123',
            'agreedToPrivacy' => true,
            'registerJunior' => true,
            'junior' => [
                'firstName' => $dupFirst,
                'lastName' => 'Smith',
                'dob' => '2019-04-05',
                'sex' => 'female',
            ],
        ])->assertStatus(201);

        $dupRes = $this->postJson('/api/register', [
            'firstName' => 'Second',
            'lastName' => 'Parent',
            'sex' => 'female',
            'dob' => '1989-02-02',
            'email' => $parentEmail2,
            'mobile' => '2222222222',
            'address' => '2 St',
            'password' => 'secret123',
            'agreedToPrivacy' => true,
            'registerJunior' => true,
            'junior' => [
                'firstName' => ' ' . strtolower($dupFirst) . ' ',
                'lastName' => 'SMITH',
                'dob' => '2019-04-05',
                'sex' => 'female',
            ],
        ]);

        $dupRes->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => $parentEmail2]);
    }
}
