<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\CreditRequestController;
use App\Http\Controllers\Api\ExpenseCategoryController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\PlayScheduleController;
use App\Http\Controllers\Api\TrainingController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\LeagueGroupController;
use App\Http\Controllers\Api\FixtureController;
use App\Http\Controllers\Api\FixtureTeamController;
use App\Http\Controllers\Api\FixtureAwayTeamController;
use App\Http\Controllers\Api\AdminRoleController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\PolicyController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\ReportController;
use Illuminate\Support\Facades\Route;

// Public auth routes
// Login has no IP-wide route throttle: AuthController already rate-limits failed
// attempts per email+IP. A tight IP-only bucket (e.g. 5/min) locks out legitimate
// users on shared club Wi-Fi / NAT after a few successful logins.
// Other auth endpoints keep a generous per-IP flood guard; controllers add tighter
// per-email+IP limits where needed.
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:30,1,auth-register');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:30,1,auth-forgot');
Route::post('/verify-reset-otp', [AuthController::class, 'verifyResetOtp'])->middleware('throttle:30,1,auth-verify-otp');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:30,1,auth-reset');
Route::get('/settings', [SettingController::class, 'index']);

// Public policy access routes (preview & download enforce appropriate member/public rules)
Route::get('/policies', [PolicyController::class, 'index']);
Route::get('/policies/{type}', [PolicyController::class, 'show']);
Route::get('/policies/{type}/preview', [PolicyController::class, 'preview']);
Route::get('/policies/{type}/download', [PolicyController::class, 'download']);
Route::get('/policies/{type}/external', [PolicyController::class, 'external']);

// Public fixture proposal response routes (token-protected, one-time lock)
Route::get('/fixture-proposal/{token}', [FixtureController::class, 'showProposal'])->middleware('throttle:60,1,fixture-proposal-view');
Route::post('/fixture-proposal/{token}/select', [FixtureController::class, 'selectProposalDate'])->middleware('throttle:20,1,fixture-proposal-select');

// Authenticated API routes
Route::middleware(['auth:sanctum', 'active.user'])->group(function () {
    Route::get('/sync-data', [SyncController::class, 'index']);
    // Session / Info
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/exit-login-as', [MemberController::class, 'exitLoginAs']);
    Route::post('/members/exit-login-as', [MemberController::class, 'exitLoginAs']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/profile', [AuthController::class, 'me']);
    Route::match(['post', 'put', 'patch'], '/profile', [AuthController::class, 'updateProfile']);
    
    // Settings constants
    Route::post('/settings', [SettingController::class, 'update']);
    Route::post('/settings/test-smtp', [SettingController::class, 'testSmtp']);
    Route::post('/policies/{type}', [PolicyController::class, 'upload']);
    Route::put('/policies/{type}', [PolicyController::class, 'updateSource']);
    Route::post('/policies/{type}/source', [PolicyController::class, 'updateSource']);
    Route::delete('/policies/{type}', [PolicyController::class, 'destroy']);

    // User admin management
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users/{id}/approve', [UserController::class, 'approve']);
    Route::post('/users/{id}/reject', [UserController::class, 'reject']);
    Route::patch('/users/{id}/role', [UserController::class, 'setRole']);

    // Members CRUD
    Route::get('/members/next-bi-member-id', [MemberController::class, 'nextBiMemberId']);
    Route::get('/members', [MemberController::class, 'index']);
    Route::post('/members', [MemberController::class, 'store']);
    Route::post('/members/bulk-upload', [MemberController::class, 'bulkUpload']);
    Route::post('/members/bulk-delete', [MemberController::class, 'bulkDelete']);
    Route::post('/members/{id}/login-as', [MemberController::class, 'loginAs']);
    Route::post('/members/{id}/approve', [MemberController::class, 'approve']);
    Route::post('/members/{id}/reject', [MemberController::class, 'reject']);
    Route::patch('/members/{id}', [MemberController::class, 'update']);
    Route::delete('/members/{id}', [MemberController::class, 'destroy']);

    // Credit Requests
    Route::get('/credit-requests', [CreditRequestController::class, 'index']);
    Route::post('/credit-requests', [CreditRequestController::class, 'store']);
    Route::post('/credit-requests/{id}/approve', [CreditRequestController::class, 'approve']);
    Route::post('/credit-requests/{id}/reject', [CreditRequestController::class, 'reject']);
    Route::delete('/credit-requests/{id}', [CreditRequestController::class, 'destroy']);

    // Transactions
    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::delete('/transactions/{id}', [TransactionController::class, 'destroy']);

    // Expense Categories
    Route::get('/expense-categories', [ExpenseCategoryController::class, 'index']);
    Route::post('/expense-categories', [ExpenseCategoryController::class, 'store']);
    Route::delete('/expense-categories/{id}', [ExpenseCategoryController::class, 'destroy']);

    // Play Schedules & Rotations
    Route::get('/schedules/upcoming-play-sessions', [PlayScheduleController::class, 'upcomingDashboardPlaySessions']);
    Route::get('/dashboard/upcoming-play-sessions', [PlayScheduleController::class, 'upcomingDashboardPlaySessions']);
    Route::get('/schedules', [PlayScheduleController::class, 'index']);
    Route::get('/schedules/{id}', [PlayScheduleController::class, 'show']);
    Route::get('/schedules/{id}/players', [PlayScheduleController::class, 'showPlayers']);
    Route::post('/schedules', [PlayScheduleController::class, 'store']);
    Route::patch('/schedules/{id}', [PlayScheduleController::class, 'update']);
    Route::delete('/schedules/{id}', [PlayScheduleController::class, 'destroy']);
    Route::post('/schedules/{id}/release', [PlayScheduleController::class, 'release']);
    Route::post('/schedules/{id}/close', [PlayScheduleController::class, 'close']);
    Route::post('/schedules/{id}/cancel', [PlayScheduleController::class, 'cancel']);
    Route::post('/schedules/{id}/rotate', [PlayScheduleController::class, 'rotate']);
    Route::post('/schedules/{id}/publish', [PlayScheduleController::class, 'publish']);
    Route::post('/schedules/{id}/revert-rotation', [PlayScheduleController::class, 'revertRotation']);
    Route::patch('/schedules/{id}/rotation', [PlayScheduleController::class, 'updateRotation']);
    Route::patch('/schedules/{id}/rotation/show-grades', [PlayScheduleController::class, 'updateRotationShowGrades']);
    Route::post('/schedules/{id}/enroll', [PlayScheduleController::class, 'enroll']);
    Route::post('/schedules/{id}/replace-player', [PlayScheduleController::class, 'replacePlayer']);
    
    // Play Invitations
    Route::get('/play-invitations', [PlayScheduleController::class, 'listInvitations']);
    Route::post('/play-invitations/{id}/respond', [PlayScheduleController::class, 'respondInvitation']);
    Route::get('/rotations', [PlayScheduleController::class, 'listRotations']);

    // Trainings & Dates & Attendance
    Route::get('/trainings', [TrainingController::class, 'index']);
    Route::post('/trainings', [TrainingController::class, 'store']);
    Route::patch('/trainings/{id}', [TrainingController::class, 'update']);
    Route::delete('/trainings/{id}', [TrainingController::class, 'destroy']);
    Route::post('/trainings/{id}/release', [TrainingController::class, 'release']);
    Route::post('/trainings/{id}/update-member-invitation', [TrainingController::class, 'updateMemberInvitation']);
    Route::post('/trainings/{id}/send-accept-reminders', [TrainingController::class, 'sendAcceptReminders']);
    Route::post('/trainings/{id}/process-overpayment-refund', [TrainingController::class, 'processOverpaymentRefund']);
    Route::post('/trainings/{id}/enroll', [TrainingController::class, 'enroll']);
    Route::post('/trainings/{id}/cancel', [TrainingController::class, 'cancel']);
    Route::post('/trainings/{id}/close', [TrainingController::class, 'close']);
    
    // Training Invitations & Dates
    Route::get('/training-invitations', [TrainingController::class, 'listInvitations']);
    Route::post('/training-invitations/respond-bulk', [TrainingController::class, 'respondBulk']);
    Route::post('/training-invitations/{id}/respond', [TrainingController::class, 'respondInvitation']);
    Route::get('/training-dates', [TrainingController::class, 'listDates']);
    Route::post('/training-dates/ensure', [TrainingController::class, 'ensureDate']);
    Route::patch('/training-dates/{id}/attendance', [TrainingController::class, 'markAttendance']);
    Route::post('/training-dates/{id}/process-refund', [TrainingController::class, 'processRefund']);

    // Training Update Requests
    Route::get('/training-update-requests', [TrainingController::class, 'listUpdateRequests']);
    Route::post('/trainings/{id}/send-update-request', [TrainingController::class, 'sendUpdateRequest']);
    Route::post('/training-update-requests/{id}/respond', [TrainingController::class, 'respondUpdateRequest']);
    // League Groups
    Route::get('/league-groups', [LeagueGroupController::class, 'index']);
    Route::post('/league-groups', [LeagueGroupController::class, 'store']);
    Route::patch('/league-groups/{id}', [LeagueGroupController::class, 'update']);
    Route::delete('/league-groups/{id}', [LeagueGroupController::class, 'destroy']);

    // Fixtures
    Route::get('/fixtures', [FixtureController::class, 'index']);
    Route::post('/fixtures/send-mail', [FixtureController::class, 'sendMail']);
    Route::post('/fixtures/bulk-delete', [FixtureController::class, 'bulkDelete']);
    Route::get('/fixtures/{id}', [FixtureController::class, 'show']);
    Route::post('/fixtures', [FixtureController::class, 'store']);
    Route::match(['put', 'patch'], '/fixtures/{id}', [FixtureController::class, 'update']);
    Route::delete('/fixtures/{id}', [FixtureController::class, 'destroy']);
    Route::post('/fixtures/{id}/send-mail', [FixtureController::class, 'sendMail']);
    Route::post('/fixtures/{id}/send-proposal', [FixtureController::class, 'sendProposal']);
    Route::post('/fixtures/{id}/create-play-schedule', [FixtureController::class, 'createPlaySchedule']);

    // Fixture Teams & Away Teams
    Route::get('/fixture-teams', [FixtureTeamController::class, 'index']);
    Route::post('/fixture-teams', [FixtureTeamController::class, 'store']);
    Route::match(['put', 'patch'], '/fixture-teams/{id}', [FixtureTeamController::class, 'update']);
    Route::delete('/fixture-teams/{id}', [FixtureTeamController::class, 'destroy']);
    Route::get('/fixture-away-teams', [FixtureAwayTeamController::class, 'index']);
    Route::post('/fixture-away-teams', [FixtureAwayTeamController::class, 'store']);
    Route::match(['put', 'patch'], '/fixture-away-teams/{id}', [FixtureAwayTeamController::class, 'update']);
    Route::delete('/fixture-away-teams/{id}', [FixtureAwayTeamController::class, 'destroy']);

    // Admin Roles CRUD
    Route::get('/admin-roles', [AdminRoleController::class, 'index']);
    Route::get('/admin-roles/permissions', [AdminRoleController::class, 'permissions']);
    Route::get('/admin-roles/{id}', [AdminRoleController::class, 'show']);
    Route::post('/admin-roles', [AdminRoleController::class, 'store']);
    Route::patch('/admin-roles/{id}', [AdminRoleController::class, 'update']);
    Route::delete('/admin-roles/{id}', [AdminRoleController::class, 'destroy']);

    // Admin Users CRUD
    Route::get('/admin-users', [AdminUserController::class, 'index']);
    Route::post('/admin-users', [AdminUserController::class, 'store']);
    Route::patch('/admin-users/{id}', [AdminUserController::class, 'update']);
    Route::delete('/admin-users/{id}', [AdminUserController::class, 'destroy']);
    Route::post('/admin-users/{id}/reset-password', [AdminUserController::class, 'resetPassword']);

    // Database Backups & Recovery
    Route::get('/backups', [BackupController::class, 'index']);
    Route::post('/backups', [BackupController::class, 'store']);
    Route::post('/backups/{filename}/verify', [BackupController::class, 'verify']);
    Route::post('/backups/{filename}/restore', [BackupController::class, 'restore']);
    Route::get('/backups/{filename}/download', [BackupController::class, 'download']);
    Route::delete('/backups/{filename}', [BackupController::class, 'destroy']);

    // Monthly Reports
    Route::get('/reports/monthly', [ReportController::class, 'monthly']);
    Route::get('/reports/monthly/excel', [ReportController::class, 'monthlyExcel']);
});
