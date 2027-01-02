<?php

namespace App\Http\Controllers\Api;

use App\Helpers\MailHelper;
use App\Helpers\PermissionHelper;
use App\Helpers\SessionTimingHelper;
use App\Http\Controllers\Controller;
use App\Models\Fixture;
use App\Models\LeagueGroup;
use App\Models\Location;
use App\Models\Member;
use App\Models\PlaySchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FixtureController extends Controller
{
    /**
     * Retrieve all group IDs the authenticated user belongs to.
     */
    private function getMemberGroupIds($user): array
    {
        if (!$user) {
            return [];
        }

        $memberIds = Member::where('user_id', $user->id)
            ->orWhereIn('parent_member_id', function ($query) use ($user) {
                $query->select('id')->from('members')->where('user_id', $user->id);
            })
            ->pluck('id')
            ->all();

        if (empty($memberIds)) {
            return [];
        }

        return DB::table('league_group_member')
            ->whereIn('member_id', $memberIds)
            ->pluck('league_group_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Retrieve normalized lowercase group types (e.g. ['adult'], ['junior'], or ['adult', 'junior'])
     * for the given group IDs.
     */
    private function getMemberGroupTypes(array $groupIds): array
    {
        if (empty($groupIds)) {
            return [];
        }

        return LeagueGroup::whereIn('id', $groupIds)
            ->pluck('group_type')
            ->filter()
            ->map(fn ($type) => strtolower(trim((string) $type)))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Normalize fixture status names between legacy and new requirements.
     */
    private function normalizeStatus(?string $status): string
    {
        return match ($status) {
            'Opened' => 'Created',
            'In Progress' => 'Scheduled',
            'Closed' => 'Completed',
            'Created', 'Accepted', 'Scheduled', 'Confirmed', 'Completed' => $status,
            default => $status ?? 'Created',
        };
    }

    /**
     * Validate and normalize multiple comma-separated captain email addresses.
     * Rejects semicolons and invalid email formats.
     */
    private function parseAndValidateCaptainEmails(?string $emails, string $fieldName): ?string
    {
        if ($emails === null || trim($emails) === '') {
            return null;
        }

        if (str_contains($emails, ';')) {
            abort(response()->json([
                'message' => "The {$fieldName} must use comma-separated email addresses only. Semicolons and other separators are not allowed."
            ], 422));
        }

        $parts = explode(',', $emails);
        $validList = [];

        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed === '') {
                abort(response()->json([
                    'message' => "The {$fieldName} contains empty entries between commas."
                ], 422));
            }

            if (!filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                abort(response()->json([
                    'message' => "The {$fieldName} contains an invalid email address: '{$trimmed}'."
                ], 422));
            }

            $validList[] = $trimmed;
        }

        return implode(', ', $validList);
    }

    /**
     * Normalize an array of proposed date/time strings into unique, sorted 'Y-m-d H:i:s' values.
     */
    private function parseAndNormalizeProposedDates($rawDates): array
    {
        if (!is_array($rawDates) || empty($rawDates)) {
            return [];
        }

        SessionTimingHelper::applyClubTimezone();
        $normalized = [];

        foreach ($rawDates as $item) {
            if (!is_string($item) || trim($item) === '') {
                continue;
            }
            try {
                $dt = SessionTimingHelper::parseDateTime(trim($item))->format('Y-m-d H:i:s');
                $normalized[$dt] = $dt;
            } catch (\Throwable $e) {
                abort(response()->json([
                    'message' => "Invalid proposed date & time value: '{$item}'."
                ], 422));
            }
        }

        ksort($normalized);
        return array_values($normalized);
    }

    /**
     * Enforce proposal weekday restrictions configured in Settings (proposal_slots).
     * Existing already-saved dates on the fixture are exempted so legacy edits do not break.
     */
    private function validateProposedDatesAgainstSettings(array $proposedDates, array $existingDates = []): ?string
    {
        if (empty($proposedDates)) {
            return null;
        }

        $rawSlots = \App\Models\Setting::where('key', 'proposal_slots')->value('value');
        $slots = json_decode($rawSlots ?? '', true);
        if (!is_array($slots) || empty($slots)) {
            return null;
        }

        $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $dayOrder = array_flip($validDays);
        $allowedDays = [];
        foreach ($slots as $slot) {
            if (!is_array($slot)) {
                continue;
            }
            $day = trim((string) ($slot['day'] ?? ''));
            if (in_array($day, $validDays, true) && !in_array($day, $allowedDays, true)) {
                $allowedDays[] = $day;
            }
        }
        if (empty($allowedDays)) {
            return null;
        }
        usort($allowedDays, fn($a, $b) => ($dayOrder[$a] ?? 99) <=> ($dayOrder[$b] ?? 99));

        SessionTimingHelper::applyClubTimezone();
        $existingMap = [];
        foreach ($existingDates as $ex) {
            if (!is_string($ex) || trim($ex) === '') {
                continue;
            }
            try {
                $key = SessionTimingHelper::parseDateTime(trim($ex))->format('Y-m-d H:i:s');
                $existingMap[$key] = true;
            } catch (\Throwable $e) {
                continue;
            }
        }

        foreach ($proposedDates as $dtStr) {
            if (isset($existingMap[$dtStr])) {
                continue;
            }
            try {
                $dt = SessionTimingHelper::parseDateTime($dtStr);
            } catch (\Throwable $e) {
                continue;
            }
            $dayName = $dt->format('l');
            if (!in_array($dayName, $allowedDays, true)) {
                return "Proposed date '{$dt->format('M j, Y')}' falls on {$dayName}, which is not allowed. Allowed days configured in Settings: " . implode(', ', $allowedDays) . '.';
            }
        }

        return null;
    }

    /**
     * Resolve configured slot limit for a single proposed datetime from Settings (proposal_slots).
     *
     * Returns ['limit' => int|null, 'matchByTime' => bool, 'dateKey' => string|null, 'timeKey' => string|null].
     */
    private function resolveCurrentSlotSettingForDate(string $dtStr): array
    {
        SessionTimingHelper::applyClubTimezone();
        try {
            $dt = SessionTimingHelper::parseDateTime($dtStr);
        } catch (\Throwable $e) {
            return ['limit' => null, 'matchByTime' => false, 'dateKey' => null, 'timeKey' => null];
        }

        $dayName = $dt->format('l');
        $timeKey = $dt->format('H:i');
        $dateKey = $dt->format('Y-m-d');

        $rawSlots = \App\Models\Setting::where('key', 'proposal_slots')->value('value');
        $slots = json_decode($rawSlots ?? '', true);
        if (!is_array($slots) || empty($slots)) {
            return ['limit' => null, 'matchByTime' => false, 'dateKey' => $dateKey, 'timeKey' => $timeKey];
        }

        $daySlots = array_values(array_filter($slots, function ($slot) use ($dayName) {
            return is_array($slot) && trim((string) ($slot['day'] ?? '')) === $dayName;
        }));

        if (empty($daySlots)) {
            return ['limit' => null, 'matchByTime' => false, 'dateKey' => $dateKey, 'timeKey' => $timeKey];
        }

        $exactSlot = null;
        foreach ($daySlots as $slot) {
            $sTime = trim((string) ($slot['startTime'] ?? $slot['start_time'] ?? ''));
            if ($sTime === $timeKey) {
                $exactSlot = $slot;
                break;
            }
        }

        $matchByTime = count($daySlots) > 1 && $exactSlot !== null;
        if ($exactSlot !== null) {
            $limit = max(1, (int) ($exactSlot['slots'] ?? 1));
        } else {
            $limit = 0;
            foreach ($daySlots as $slot) {
                $limit += max(1, (int) ($slot['slots'] ?? 1));
            }
            $limit = max(1, $limit);
        }

        return [
            'limit' => $limit,
            'matchByTime' => $matchByTime,
            'dateKey' => $dateKey,
            'timeKey' => $timeKey,
        ];
    }

    /**
     * Capture per-date slot limits at fixture creation / when new proposed dates are added.
     * Existing snapshot limits are preserved unchanged so later Settings updates only affect new fixtures.
     */
    private function buildProposalSlotLimitsSnapshot(array $proposedDates, ?array $existingLimits = null): ?array
    {
        if (empty($proposedDates)) {
            return null;
        }

        $existing = is_array($existingLimits) ? $existingLimits : [];
        $snapshot = [];

        foreach ($proposedDates as $dtStr) {
            $setting = $this->resolveCurrentSlotSettingForDate($dtStr);
            $dateKey = $setting['dateKey'];
            if (!$dateKey) {
                continue;
            }

            if (array_key_exists($dateKey, $existing) && is_numeric($existing[$dateKey])) {
                $snapshot[$dateKey] = max(1, (int) $existing[$dateKey]);
            } elseif ($setting['limit'] !== null) {
                $snapshot[$dateKey] = $setting['limit'];
            }
        }

        return !empty($snapshot) ? $snapshot : null;
    }

    /**
     * Compute slot capacity and live booking status for a single proposed datetime.
     * Prefers the fixture's saved slot limit snapshot (proposal_slot_limits) over current Settings.
     *
     * Returns ['limit' => int|null, 'booked' => int, 'remaining' => int|null, 'isFull' => bool].
     */
    private function getProposalSlotAvailability(string $dtStr, ?Fixture $fixture = null): array
    {
        $setting = $this->resolveCurrentSlotSettingForDate($dtStr);
        $dateKey = $setting['dateKey'];
        $timeKey = $setting['timeKey'];
        $matchByTime = $setting['matchByTime'];

        if (!$dateKey) {
            return ['limit' => null, 'booked' => 0, 'remaining' => null, 'isFull' => false];
        }

        $limit = $setting['limit'];
        $snapshot = $fixture?->proposal_slot_limits;
        if (is_array($snapshot) && array_key_exists($dateKey, $snapshot) && is_numeric($snapshot[$dateKey])) {
            $limit = max(1, (int) $snapshot[$dateKey]);
        }

        if ($limit === null) {
            return ['limit' => null, 'booked' => 0, 'remaining' => null, 'isFull' => false];
        }

        $query = Fixture::where('proposal_locked', true)
            ->whereNotNull('proposal_selected_date')
            ->whereDate('proposal_selected_date', $dateKey);

        if ($fixture?->id) {
            $query->where('id', '!=', $fixture->id);
        }

        $bookedFixtures = $query->get(['id', 'proposal_selected_date']);
        $booked = 0;
        foreach ($bookedFixtures as $bf) {
            if (!$matchByTime) {
                $booked++;
                continue;
            }
            try {
                $bDt = SessionTimingHelper::parseDateTime($bf->proposal_selected_date);
                if ($bDt->format('H:i') === $timeKey) {
                    $booked++;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        $remaining = max(0, $limit - $booked);
        return [
            'limit' => $limit,
            'booked' => $booked,
            'remaining' => $remaining,
            'isFull' => $booked >= $limit,
        ];
    }

    /**
     * Resolve the frontend base URL so clickable proposal links open the web app directly.
     */
    private function resolveFrontendBaseUrl(Request $request): string
    {
        $origin = trim((string) $request->headers->get('origin', ''));
        if ($origin !== '') {
            $parsed = parse_url($origin);
            if (!empty($parsed['scheme']) && !empty($parsed['host']) && in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
                $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
                return rtrim($parsed['scheme'] . '://' . $parsed['host'] . $port, '/');
            }
        }

        $configured = trim((string) env('FRONTEND_URL', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        return rtrim(url('/'), '/');
    }

    public function index(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([]);
        }

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.view')) {
                return $response;
            }
            $fixtures = Fixture::with(['leagueGroup', 'playSchedule:id'])
                ->orderByRaw('CASE WHEN date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('date', 'asc')
                ->orderBy('created_at', 'desc')
                ->get();
            return response()->json($fixtures->map(fn($f) => $this->formatFixture($f)));
        }

        // Member access: must belong to at least one group to access Fixtures module
        $groupIds = $this->getMemberGroupIds($user);
        if (empty($groupIds)) {
            return response()->json([
                'message' => 'Access denied. You must belong to at least one group to access Fixtures.'
            ], 403);
        }

        // Filter fixtures by the group types (Adult / Junior / both for families) of the member's groups
        $groupTypes = $this->getMemberGroupTypes($groupIds);
        if (empty($groupTypes)) {
            return response()->json([]);
        }

        $placeholders = implode(',', array_fill(0, count($groupTypes), '?'));
        $fixtures = Fixture::with(['leagueGroup', 'playSchedule:id'])
            ->whereHas('leagueGroup', function ($query) use ($placeholders, $groupTypes) {
                $query->whereRaw("LOWER(group_type) IN ({$placeholders})", $groupTypes);
            })
            ->orderByRaw('CASE WHEN date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('date', 'asc')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($fixtures->map(fn($f) => $this->formatFixture($f)));
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.view')) {
                return $response;
            }
            $fixture = Fixture::with(['leagueGroup', 'playSchedule:id'])->findOrFail($id);
            return response()->json($this->formatFixture($fixture));
        }

        // Member access: must belong to at least one group to access Fixtures module
        $groupIds = $this->getMemberGroupIds($user);
        if (empty($groupIds)) {
            return response()->json([
                'message' => 'Access denied. You must belong to at least one group to access Fixtures.'
            ], 403);
        }

        $groupTypes = $this->getMemberGroupTypes($groupIds);
        $fixture = Fixture::with(['leagueGroup', 'playSchedule:id'])->findOrFail($id);
        $fixtureGroupType = strtolower(trim((string) ($fixture->leagueGroup?->group_type ?? '')));
        if (empty($groupTypes) || !in_array($fixtureGroupType, $groupTypes, true)) {
            return response()->json([
                'message' => 'Access denied. You can only view fixtures matching your group type.'
            ], 403);
        }

        return response()->json($this->formatFixture($fixture));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $targetGroupId = $request->input('leagueGroupId') ?? $request->input('league_group_id');

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.create')) {
                return $response;
            }
        } else {
            $groupIds = $this->getMemberGroupIds($user);
            if (empty($groupIds)) {
                return response()->json([
                    'message' => 'Access denied. You must belong to at least one group to access Fixtures.'
                ], 403);
            }
            if ($targetGroupId && !in_array($targetGroupId, $groupIds, true)) {
                return response()->json([
                    'message' => 'You can only create fixtures for groups you belong to.'
                ], 403);
            }
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'date' => 'nullable|date',
            'proposedDates' => 'nullable|array',
            'proposedDates.*' => 'date',
            'proposed_dates' => 'nullable|array',
            'proposed_dates.*' => 'date',
            'leagueGroupId' => 'sometimes|required_without:league_group_id|string|exists:league_groups,id',
            'league_group_id' => 'sometimes|required_without:leagueGroupId|string|exists:league_groups,id',
            'matchType' => 'sometimes|required_without:match_type|string|max:255',
            'match_type' => 'sometimes|required_without:matchType|string|max:255',
            'venueType' => 'sometimes|required_without:venue_type|string|max:255',
            'venue_type' => 'sometimes|required_without:venueType|string|max:255',
            'oppositionClub' => 'sometimes|required_without:opposition_club|string|max:255',
            'opposition_club' => 'sometimes|required_without:oppositionClub|string|max:255',
            'teamName' => 'sometimes|required_without:team_name|string|max:255',
            'team_name' => 'sometimes|required_without:teamName|string|max:255',
            'grade' => 'required|string|max:255',
            'status' => 'required|string|in:Created,Accepted,Scheduled,Confirmed,Completed,Opened,In Progress,Closed',
            'clubLocation' => 'nullable|string|max:255',
            'club_location' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'homeCaptainEmail' => 'nullable|string',
            'home_captain_email' => 'nullable|string',
            'oppositionCaptainEmail' => 'nullable|string',
            'opposition_captain_email' => 'nullable|string',
            'oppositionClubEmail' => 'nullable|string',
            'opposition_club_email' => 'nullable|string',
        ]);

        $matchType = $request->input('matchType') ?? $request->input('match_type');
        $venueType = $request->input('venueType') ?? $request->input('venue_type');
        $oppositionClub = $request->input('oppositionClub') ?? $request->input('opposition_club');
        $teamName = $request->input('teamName') ?? $request->input('team_name');
        $clubLocation = $request->input('clubLocation') ?? $request->input('club_location') ?? $request->input('location');

        $rawHomeCaptainEmail = $request->input('homeCaptainEmail') ?? $request->input('home_captain_email');
        $homeCaptainEmail = $this->parseAndValidateCaptainEmails($rawHomeCaptainEmail, 'Home Captain Email');

        $rawOppCaptainEmail = $request->input('oppositionCaptainEmail') ?? $request->input('opposition_captain_email')
            ?? $request->input('oppositionClubEmail') ?? $request->input('opposition_club_email');
        $oppositionCaptainEmail = $this->parseAndValidateCaptainEmails($rawOppCaptainEmail, 'Opposition Club / Team Captain Email');

        $rawProposedDates = $request->input('proposedDates', $request->input('proposed_dates'));
        $proposedDates = $this->parseAndNormalizeProposedDates($rawProposedDates);

        if ($slotError = $this->validateProposedDatesAgainstSettings($proposedDates)) {
            return response()->json(['message' => $slotError], 422);
        }

        SessionTimingHelper::applyClubTimezone();
        $rawDate = $request->input('date');
        $date = (!empty($rawDate))
            ? SessionTimingHelper::parseDateTime($rawDate)->format('Y-m-d H:i:s')
            : null;

        if ($date === null && empty($proposedDates)) {
            return response()->json([
                'message' => 'Please select a Date & Time or add at least one Proposed Date & Time.'
            ], 422);
        }

        $status = $this->normalizeStatus($request->status);

        $rawEmailSent = $request->input('emailSent') ?? $request->input('email_sent');
        $emailSent = $rawEmailSent !== null ? filter_var($rawEmailSent, FILTER_VALIDATE_BOOLEAN) : false;
        $emailSentAt = null;
        if ($emailSent) {
            $rawEmailSentAt = $request->input('emailSentAt') ?? $request->input('email_sent_at');
            $emailSentAt = $rawEmailSentAt ? SessionTimingHelper::parseDateTime($rawEmailSentAt)->format('Y-m-d H:i:s') : now();
        }

        $fixture = Fixture::create([
            'id' => 'fix_' . Str::random(8),
            'name' => $request->name,
            'date' => $date,
            'proposed_dates' => !empty($proposedDates) ? $proposedDates : null,
            'proposal_slot_limits' => !empty($proposedDates)
                ? $this->buildProposalSlotLimitsSnapshot($proposedDates)
                : null,
            'league_group_id' => $targetGroupId,
            'match_type' => $matchType,
            'venue_type' => $venueType,
            'opposition_club' => $oppositionClub,
            'team_name' => $teamName,
            'club_location' => $clubLocation,
            'home_captain_email' => $homeCaptainEmail,
            'opposition_captain_email' => $oppositionCaptainEmail,
            'email_sent' => $emailSent,
            'email_sent_at' => $emailSentAt,
            'grade' => $request->grade,
            'status' => $status,
            'result' => $request->input('result'),
            'home_team_name' => $request->input('homeTeamName') ?? $request->input('home_team_name'),
            'home_total_matches' => $request->input('homeTotalMatches') ?? $request->input('home_total_matches'),
            'home_total_games' => $request->input('homeTotalGames') ?? $request->input('home_total_games'),
            'home_total_points' => $request->input('homeTotalPoints') ?? $request->input('home_total_points'),
            'visiting_team_name' => $request->input('visitingTeamName') ?? $request->input('visiting_team_name'),
            'visiting_total_matches' => $request->input('visitingTotalMatches') ?? $request->input('visiting_total_matches'),
            'visiting_total_games' => $request->input('visitingTotalGames') ?? $request->input('visiting_total_games'),
            'visiting_total_points' => $request->input('visitingTotalPoints') ?? $request->input('visiting_total_points'),
        ]);

        return response()->json($this->formatFixture($fixture->load('leagueGroup')), 201);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $fixture = Fixture::findOrFail($id);
        $targetGroupId = $request->input('leagueGroupId') ?? $request->input('league_group_id');

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.edit')) {
                return $response;
            }
        } else {
            $groupIds = $this->getMemberGroupIds($user);
            if (empty($groupIds)) {
                return response()->json([
                    'message' => 'Access denied. You must belong to at least one group to access Fixtures.'
                ], 403);
            }
            if (!in_array($fixture->league_group_id, $groupIds, true)) {
                return response()->json([
                    'message' => 'Unauthorized. You can only edit fixtures associated with your groups.'
                ], 403);
            }
            if ($targetGroupId && !in_array($targetGroupId, $groupIds, true)) {
                return response()->json([
                    'message' => 'You can only assign fixtures to groups you belong to.'
                ], 403);
            }
        }

        $intFields = [
            'homeTotalMatches', 'home_total_matches',
            'homeTotalGames', 'home_total_games',
            'homeTotalPoints', 'home_total_points',
            'visitingTotalMatches', 'visiting_total_matches',
            'visitingTotalGames', 'visiting_total_games',
            'visitingTotalPoints', 'visiting_total_points',
        ];
        $sanitized = [];
        foreach ($intFields as $field) {
            if ($request->has($field)) {
                $val = $request->input($field);
                $sanitized[$field] = ($val === '' || $val === null) ? null : (is_numeric($val) ? (int)$val : $val);
            }
        }
        if ($request->has('result')) {
            $r = $request->input('result');
            $sanitized['result'] = ($r === '' || $r === 'none') ? null : $r;
        }
        if (!empty($sanitized)) {
            $request->merge($sanitized);
        }

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'date' => 'sometimes|nullable|date',
            'proposedDates' => 'sometimes|nullable|array',
            'proposedDates.*' => 'date',
            'proposed_dates' => 'sometimes|nullable|array',
            'proposed_dates.*' => 'date',
            'leagueGroupId' => 'sometimes|required|string|exists:league_groups,id',
            'league_group_id' => 'sometimes|required|string|exists:league_groups,id',
            'matchType' => 'sometimes|required|string|max:255',
            'match_type' => 'sometimes|required_without:matchType|string|max:255',
            'venueType' => 'sometimes|required|string|max:255',
            'venue_type' => 'sometimes|required|string|max:255',
            'oppositionClub' => 'sometimes|required|string|max:255',
            'opposition_club' => 'sometimes|required|string|max:255',
            'teamName' => 'sometimes|required|string|max:255',
            'team_name' => 'sometimes|required|string|max:255',
            'grade' => 'sometimes|required|string|max:255',
            'status' => 'sometimes|required|string|in:Created,Accepted,Scheduled,Confirmed,Completed,Opened,In Progress,Closed',
            'result' => 'nullable|string|in:Win,Loss',
            'clubLocation' => 'nullable|string|max:255',
            'club_location' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'homeCaptainEmail' => 'nullable|string',
            'home_captain_email' => 'nullable|string',
            'oppositionCaptainEmail' => 'nullable|string',
            'opposition_captain_email' => 'nullable|string',
            'oppositionClubEmail' => 'nullable|string',
            'opposition_club_email' => 'nullable|string',
            'homeTeamName' => 'nullable|string|max:255',
            'home_team_name' => 'nullable|string|max:255',
            'homeTotalMatches' => 'nullable|integer|min:0',
            'home_total_matches' => 'nullable|integer|min:0',
            'homeTotalGames' => 'nullable|integer|min:0',
            'home_total_games' => 'nullable|integer|min:0',
            'homeTotalPoints' => 'nullable|integer|min:0',
            'home_total_points' => 'nullable|integer|min:0',
            'visitingTeamName' => 'nullable|string|max:255',
            'visiting_team_name' => 'nullable|string|max:255',
            'visitingTotalMatches' => 'nullable|integer|min:0',
            'visiting_total_matches' => 'nullable|integer|min:0',
            'visitingTotalGames' => 'nullable|integer|min:0',
            'visiting_total_games' => 'nullable|integer|min:0',
            'visitingTotalPoints' => 'nullable|integer|min:0',
            'visiting_total_points' => 'nullable|integer|min:0',
        ]);

        SessionTimingHelper::applyClubTimezone();

        $updates = [];
        if ($request->has('name')) $updates['name'] = $request->input('name');
        $dateTouched = $request->has('date');
        $proposedTouched = $request->has('proposedDates') || $request->has('proposed_dates');
        if ($dateTouched) {
            $rawDate = $request->input('date');
            $updates['date'] = !empty($rawDate)
                ? SessionTimingHelper::parseDateTime($rawDate)->format('Y-m-d H:i:s')
                : null;
        }
        if ($proposedTouched) {
            $rawProposedDates = $request->has('proposedDates')
                ? $request->input('proposedDates')
                : $request->input('proposed_dates');
            $normalizedProposed = $this->parseAndNormalizeProposedDates($rawProposedDates);
            if ($slotError = $this->validateProposedDatesAgainstSettings($normalizedProposed, $fixture->proposed_dates ?? [])) {
                return response()->json(['message' => $slotError], 422);
            }
            $updates['proposed_dates'] = !empty($normalizedProposed) ? $normalizedProposed : null;
            $updates['proposal_slot_limits'] = !empty($normalizedProposed)
                ? $this->buildProposalSlotLimitsSnapshot($normalizedProposed, $fixture->proposal_slot_limits)
                : null;
        }
        if ($dateTouched || $proposedTouched) {
            $effectiveDate = array_key_exists('date', $updates) ? $updates['date'] : $fixture->date;
            $effectiveProposed = array_key_exists('proposed_dates', $updates) ? $updates['proposed_dates'] : ($fixture->proposed_dates ?? []);
            if (empty($effectiveDate) && empty($effectiveProposed)) {
                return response()->json([
                    'message' => 'Please select a Date & Time or add at least one Proposed Date & Time.'
                ], 422);
            }
        }
        if ($targetGroupId !== null) $updates['league_group_id'] = $targetGroupId;

        $matchType = $request->input('matchType') ?? $request->input('match_type');
        if ($matchType !== null) $updates['match_type'] = $matchType;

        $venueType = $request->input('venueType') ?? $request->input('venue_type');
        if ($venueType !== null) $updates['venue_type'] = $venueType;

        $oppositionClub = $request->input('oppositionClub') ?? $request->input('opposition_club');
        if ($oppositionClub !== null) $updates['opposition_club'] = $oppositionClub;

        $teamName = $request->input('teamName') ?? $request->input('team_name');
        if ($teamName !== null) $updates['team_name'] = $teamName;

        if ($request->has('clubLocation') || $request->has('club_location') || $request->has('location')) {
            $updates['club_location'] = $request->input('clubLocation') ?? $request->input('club_location') ?? $request->input('location');
        }

        if ($request->has('homeCaptainEmail') || $request->has('home_captain_email')) {
            $rawHome = $request->input('homeCaptainEmail') ?? $request->input('home_captain_email');
            $updates['home_captain_email'] = $this->parseAndValidateCaptainEmails($rawHome, 'Home Captain Email');
        }

        if (
            $request->has('oppositionCaptainEmail') || $request->has('opposition_captain_email') ||
            $request->has('oppositionClubEmail') || $request->has('opposition_club_email')
        ) {
            $rawOpp = $request->input('oppositionCaptainEmail') ?? $request->input('opposition_captain_email')
                ?? $request->input('oppositionClubEmail') ?? $request->input('opposition_club_email');
            $updates['opposition_captain_email'] = $this->parseAndValidateCaptainEmails($rawOpp, 'Opposition Club / Team Captain Email');
        }

        if ($request->has('grade')) $updates['grade'] = $request->input('grade');
        if ($request->has('status')) {
            $updates['status'] = $this->normalizeStatus($request->input('status'));
        }

        if ($request->has('result')) {
            $r = $request->input('result');
            $updates['result'] = ($r === '' || $r === 'none') ? null : $r;
        }

        if ($request->has('homeTeamName') || $request->has('home_team_name')) {
            $updates['home_team_name'] = $request->input('homeTeamName') ?? $request->input('home_team_name');
        }
        if ($request->has('homeTotalMatches') || $request->has('home_total_matches')) {
            $val = $request->input('homeTotalMatches') ?? $request->input('home_total_matches');
            $updates['home_total_matches'] = ($val !== null && $val !== '') ? (int)$val : null;
        }
        if ($request->has('homeTotalGames') || $request->has('home_total_games')) {
            $val = $request->input('homeTotalGames') ?? $request->input('home_total_games');
            $updates['home_total_games'] = ($val !== null && $val !== '') ? (int)$val : null;
        }
        if ($request->has('homeTotalPoints') || $request->has('home_total_points')) {
            $val = $request->input('homeTotalPoints') ?? $request->input('home_total_points');
            $updates['home_total_points'] = ($val !== null && $val !== '') ? (int)$val : null;
        }

        if ($request->has('visitingTeamName') || $request->has('visiting_team_name')) {
            $updates['visiting_team_name'] = $request->input('visitingTeamName') ?? $request->input('visiting_team_name');
        }
        if ($request->has('visitingTotalMatches') || $request->has('visiting_total_matches')) {
            $val = $request->input('visitingTotalMatches') ?? $request->input('visiting_total_matches');
            $updates['visiting_total_matches'] = ($val !== null && $val !== '') ? (int)$val : null;
        }
        if ($request->has('visitingTotalGames') || $request->has('visiting_total_games')) {
            $val = $request->input('visitingTotalGames') ?? $request->input('visiting_total_games');
            $updates['visiting_total_games'] = ($val !== null && $val !== '') ? (int)$val : null;
        }
        if ($request->has('visitingTotalPoints') || $request->has('visiting_total_points')) {
            $val = $request->input('visitingTotalPoints') ?? $request->input('visiting_total_points');
            $updates['visiting_total_points'] = ($val !== null && $val !== '') ? (int)$val : null;
        }

        if ($request->has('emailSent') || $request->has('email_sent')) {
            $val = filter_var($request->input('emailSent') ?? $request->input('email_sent'), FILTER_VALIDATE_BOOLEAN);
            if ($val) {
                $updates['email_sent'] = true;
                if (!$fixture->email_sent_at) {
                    $updates['email_sent_at'] = now();
                }
            }
        }

        $fixture->update($updates);

        return response()->json($this->formatFixture($fixture->fresh()->load(['leagueGroup', 'playSchedule:id'])));
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role !== 'admin') {
            return response()->json(['message' => 'Members are not authorized to delete fixtures.'], 403);
        }

        if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.delete')) {
            return $response;
        }

        $fixture = Fixture::findOrFail($id);
        $fixture->delete();

        return response()->json(['message' => 'Fixture deleted successfully.']);
    }

    public function bulkDelete(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role !== 'admin') {
            return response()->json(['message' => 'Members are not authorized to delete fixtures.'], 403);
        }

        if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.delete')) {
            return $response;
        }

        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'required|string',
        ]);

        $ids = array_values(array_unique($data['ids']));
        $deleted = 0;

        DB::transaction(function () use ($ids, &$deleted) {
            $deleted = Fixture::whereIn('id', $ids)->delete();
        });

        return response()->json([
            'message' => "Deleted {$deleted} fixture" . ($deleted === 1 ? '' : 's') . ' successfully.',
            'deletedCount' => $deleted,
        ]);
    }

    /**
     * Create a draft ('open') Play Schedule from an existing fixture's details.
     * Admin-only; only creates the schedule without releasing or sending notifications.
     */
    public function createPlaySchedule(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role !== 'admin') {
            return response()->json(['message' => 'Only admins can create play schedules from fixtures.'], 403);
        }

        if ($response = PermissionHelper::requireAdminPermission($request, 'schedules.create')) {
            return $response;
        }

        $result = DB::transaction(function () use ($id) {
            $fixture = Fixture::lockForUpdate()->with('leagueGroup')->findOrFail($id);

            if (!empty($fixture->play_schedule_id) && PlaySchedule::where('id', $fixture->play_schedule_id)->exists()) {
                return response()->json([
                    'message' => 'A play schedule has already been created for this fixture.',
                    'playScheduleId' => $fixture->play_schedule_id,
                    'play_schedule_id' => $fixture->play_schedule_id,
                    'hasPlaySchedule' => true,
                    'has_play_schedule' => true,
                ], 409);
            }

            if (empty($fixture->date)) {
                return response()->json(['message' => 'This fixture does not have a date set.'], 422);
            }

            // Resolve location respecting play_schedules.location -> locations.name foreign key
            $location = null;
            if (!empty($fixture->club_location) && Location::where('name', $fixture->club_location)->exists()) {
                $location = $fixture->club_location;
            } else {
                $location = Location::orderBy('id')->value('name');
            }

            if (empty($location)) {
                return response()->json([
                    'message' => 'No club location is configured. Please add a location in Settings or set a Club Location on the fixture.'
                ], 422);
            }

            SessionTimingHelper::applyClubTimezone();
            $date = SessionTimingHelper::parseDateTime($fixture->date)->format('Y-m-d H:i:s');

            $groupIds = [];
            $players = 16;
            if (!empty($fixture->league_group_id)) {
                $groupIds = [$fixture->league_group_id];
                $groupMemberCount = DB::table('league_group_member')
                    ->where('league_group_id', $fixture->league_group_id)
                    ->distinct('member_id')
                    ->count('member_id');
                $players = max(1, $groupMemberCount);
            }

            // Keep schedule names unique by appending (2), (3), ... when base name already exists
            $desiredName = trim((string) ($fixture->name ?: 'Fixture Play Schedule'));
            $baseName = preg_replace('/ \(\d+\)$/', '', $desiredName) ?: $desiredName;
            $name = $baseName;
            if (PlaySchedule::where('name', $name)->exists()) {
                $n = 2;
                while (PlaySchedule::where('name', "{$baseName} ({$n})")->exists()) {
                    $n++;
                }
                $name = "{$baseName} ({$n})";
            }

            $schId = 's_' . Str::random(8);
            $schedule = PlaySchedule::create([
                'id' => $schId,
                'parent_id' => $schId,
                'repeat_weeks' => 1,
                'name' => $name,
                'date' => $date,
                'courts' => 2,
                'players' => $players,
                'slot_hours' => 2,
                'slot_duration' => '15',
                'session_rate' => 8,
                'hall_rate' => 40,
                'location' => $location,
                'status' => 'open',
                'is_league_match' => !empty($groupIds),
                'league_group_ids' => $groupIds,
            ]);

            $fixture->update(['play_schedule_id' => $schedule->id]);

            return response()->json([
                'message' => "Play schedule \"{$schedule->name}\" created successfully.",
                'id' => $schedule->id,
                'playScheduleId' => $schedule->id,
                'play_schedule_id' => $schedule->id,
                'hasPlaySchedule' => true,
                'has_play_schedule' => true,
                'parentId' => $schedule->parent_id,
                'name' => $schedule->name,
                'date' => $schedule->date,
                'courts' => (int) $schedule->courts,
                'players' => (int) $schedule->players,
                'slotHours' => (float) $schedule->slot_hours,
                'slotDuration' => $schedule->slot_duration,
                'sessionRate' => (float) $schedule->session_rate,
                'hallRate' => (float) $schedule->hall_rate,
                'location' => $schedule->location,
                'status' => $schedule->status,
                'isLeagueMatch' => (bool) $schedule->is_league_match,
                'leagueGroupIds' => $schedule->league_group_ids ?? [],
                'repeatWeeks' => 1,
            ], 201);
        });

        return $result;
    }

    /**
     * Validate and return multiple comma-separated email addresses as a unique array.
     * Rejects semicolons and invalid email formats.
     */
    private function parseAndValidateEmailList(?string $emails, string $fieldName): array
    {
        $normalized = $this->parseAndValidateCaptainEmails($emails, $fieldName);
        if ($normalized === null || trim($normalized) === '') {
            return [];
        }

        $list = array_map('trim', explode(',', $normalized));
        $validList = [];
        foreach ($list as $item) {
            if ($item !== '') {
                $validList[] = strtolower($item);
            }
        }

        return array_values(array_unique($validList));
    }

    /**
     * Send fixture details email to entered captain email addresses.
     */
    public function sendMail(Request $request, $id = null)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Admins need fixtures.edit. Members may send only for fixtures in their groups
        // (restored after a16f105 over-restricted this to admin-only).
        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.edit')) {
                return $response;
            }
        }

        // 1. Backend enforcement of notification toggle rule
        if (!MailHelper::isTemplateEnabled('fixture_scheduled')) {
            return response()->json([
                'message' => 'Fixture Scheduled Notification is currently disabled. Enable it under Email Templates & Notifications to send emails.',
                'notification_disabled' => true,
            ], 422);
        }

        $fixtureId = $id ?? $request->input('fixtureId') ?? $request->input('fixture_id') ?? $request->input('id');
        $fixture = null;
        if ($fixtureId) {
            $fixture = Fixture::with('leagueGroup')->findOrFail($fixtureId);
            if ($user->role !== 'admin') {
                $groupIds = $this->getMemberGroupIds($user);
                if (!in_array($fixture->league_group_id, $groupIds, true)) {
                    return response()->json([
                        'message' => 'Unauthorized. You can only send emails for fixtures associated with your groups.',
                    ], 403);
                }
            }
        } else {
            if ($user->role !== 'admin') {
                $groupIds = $this->getMemberGroupIds($user);
                if (empty($groupIds)) {
                    return response()->json(['message' => 'Unauthorized. You do not belong to any groups.'], 403);
                }
                $groupId = $request->input('leagueGroupId') ?? $request->input('league_group_id');
                if (!empty($groupId) && !in_array($groupId, $groupIds, true)) {
                    return response()->json([
                        'message' => 'Unauthorized. You can only send fixture emails for your assigned groups.',
                    ], 403);
                }
            }
        }

        // 2. Resolve captain emails for To and CC
        $rawHomeEmail = $request->input('homeCaptainEmail') ?? $request->input('home_captain_email')
            ?? ($fixture ? $fixture->home_captain_email : null);
        $rawOppEmail = $request->input('oppositionCaptainEmail') ?? $request->input('opposition_captain_email')
            ?? $request->input('oppositionClubEmail') ?? $request->input('opposition_club_email')
            ?? ($fixture ? $fixture->opposition_captain_email : null);

        $toEmails = $this->parseAndValidateEmailList($rawOppEmail, 'Opposition Club / Team Captain Email');
        $ccEmails = $this->parseAndValidateEmailList($rawHomeEmail, 'Home Captain Email');

        if (empty($toEmails)) {
            return response()->json([
                'message' => 'Please enter at least one valid email address in Opposition Club / Team Captain Email (To recipient) before sending.'
            ], 422);
        }

        // Prevent duplicate recipients across To and CC
        $ccEmails = array_values(array_diff($ccEmails, $toEmails));

        // 3. Fixture details
        $fixtureName = $request->input('name') ?? $fixture?->name;
        $fixtureDate = $request->input('date') ?? $fixture?->date;
        $teamName = $request->input('teamName') ?? $request->input('team_name') ?? $fixture?->team_name;
        $oppositionClub = $request->input('oppositionClub') ?? $request->input('opposition_club') ?? $fixture?->opposition_club;
        $matchType = $request->input('matchType') ?? $request->input('match_type') ?? $fixture?->match_type;
        $venueType = $request->input('venueType') ?? $request->input('venue_type') ?? $fixture?->venue_type;
        $grade = $request->input('grade') ?? $fixture?->grade;
        $clubLocation = $request->input('clubLocation') ?? $request->input('club_location')
            ?? $request->input('location') ?? $fixture?->club_location;
        $status = $this->normalizeStatus($request->input('status') ?? $fixture?->status);
        $result = $request->input('result') ?? $fixture?->result;

        if (empty($fixtureDate) || empty($teamName) || empty($oppositionClub)) {
            return response()->json([
                'message' => 'Please provide all essential fixture details (Date, Home Team, and Opposition Club) before sending mail.'
            ], 422);
        }

        // If fixture wasn't loaded by ID, check if a matching fixture exists in DB
        if (!$fixture) {
            SessionTimingHelper::applyClubTimezone();
            $parsedDate = SessionTimingHelper::parseDateTime($fixtureDate)->format('Y-m-d H:i:s');
            $existing = Fixture::where('date', $parsedDate)
                ->where('team_name', $teamName)
                ->where('opposition_club', $oppositionClub)
                ->first();
            if ($existing) {
                $fixture = $existing;
            }
        }

        $fixtureData = [
            'name' => $fixtureName,
            'date' => $fixtureDate,
            'team_name' => $teamName,
            'teamName' => $teamName,
            'opposition_club' => $oppositionClub,
            'oppositionClub' => $oppositionClub,
            'match_type' => $matchType,
            'matchType' => $matchType,
            'venue_type' => $venueType,
            'venueType' => $venueType,
            'grade' => $grade,
            'club_location' => $clubLocation,
            'clubLocation' => $clubLocation,
            'location' => $clubLocation,
            'status' => $status,
            'result' => $result,
        ];

        // 4. Concurrency lock to prevent simultaneous send attempts
        $lockKey = $fixture
            ? "fixture_mail_send_{$fixture->id}"
            : 'fixture_mail_send_' . md5(json_encode([$fixtureDate, $teamName, $oppositionClub, $toEmails]));

        $lock = \Illuminate\Support\Facades\Cache::lock($lockKey, 20);

        if (!$lock->get()) {
            return response()->json([
                'message' => 'An email send request is already in progress for this fixture. Please wait.',
            ], 422);
        }

        try {
            try {
                $sent = MailHelper::sendFixtureScheduledNotification($fixtureData, $toEmails, $ccEmails);
                if (!$sent) {
                    return response()->json([
                        'message' => 'Fixture Scheduled Notification is currently disabled. Enable it under Email Templates & Notifications to send emails.',
                        'notification_disabled' => true,
                    ], 422);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Fixture notification email sending failed: ' . $e->getMessage(), [
                    'exception' => $e,
                    'fixture' => $fixtureData,
                    'to' => $toEmails,
                    'cc' => $ccEmails,
                ]);

                return response()->json([
                    'message' => 'Failed to deliver fixture notification email: ' . $e->getMessage(),
                    'error' => $e->getMessage(),
                ], 500);
            }

            // Mark email as sent in DB ONLY upon confirmed successful send
            if ($fixture) {
                $fixture->update([
                    'email_sent' => true,
                    'email_sent_at' => now(),
                ]);
            }

            $allRecipients = array_values(array_unique(array_merge($toEmails, $ccEmails)));

            return response()->json([
                'message' => 'Fixture notification email sent successfully.',
                'email_sent' => true,
                'emailSent' => true,
                'email_sent_at' => optional($fixture?->fresh()?->email_sent_at)?->toISOString(),
                'emailSentAt' => optional($fixture?->fresh()?->email_sent_at)?->toISOString(),
                'to' => $toEmails,
                'cc' => $ccEmails,
                'recipients' => $allRecipients,
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Send fixture date proposal email strictly to opposition club / team captain emails.
     */
    public function sendProposal(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->role === 'admin') {
            if ($response = PermissionHelper::requireAdminPermission($request, 'fixtures.edit')) {
                return $response;
            }
        }

        if (!MailHelper::isTemplateEnabled('fixture_proposal')) {
            return response()->json([
                'message' => 'Fixture Proposal Notification is currently disabled. Enable it under Email Templates & Notifications to send proposals.',
                'notification_disabled' => true,
            ], 422);
        }

        $fixture = Fixture::with('leagueGroup')->findOrFail($id);

        if ($user->role !== 'admin') {
            $groupIds = $this->getMemberGroupIds($user);
            if (!in_array($fixture->league_group_id, $groupIds, true)) {
                return response()->json([
                    'message' => 'Unauthorized. You can only send proposals for fixtures associated with your groups.',
                ], 403);
            }
        }

        if ($fixture->proposal_locked) {
            return response()->json([
                'message' => 'A proposed date has already been confirmed and locked for this fixture.',
            ], 422);
        }

        // Allow passing latest unsaved edits from the edit screen
        $rawOppEmail = $request->input('oppositionCaptainEmail') ?? $request->input('opposition_captain_email')
            ?? $fixture->opposition_captain_email;
        $toEmails = $this->parseAndValidateEmailList($rawOppEmail, 'Opposition Club / Team Captain Email');
        if (empty($toEmails)) {
            return response()->json([
                'message' => 'Please enter at least one valid email address in Opposition Club / Team Captain Email before sending a proposal.'
            ], 422);
        }

        $rawProposed = $request->has('proposedDates')
            ? $request->input('proposedDates')
            : ($request->has('proposed_dates') ? $request->input('proposed_dates') : $fixture->proposed_dates);
        $proposedDates = $this->parseAndNormalizeProposedDates($rawProposed);
        if (empty($proposedDates)) {
            return response()->json([
                'message' => 'Please add at least one Proposed Date & Time before sending a proposal.'
            ], 422);
        }
        if ($request->has('proposedDates') || $request->has('proposed_dates')) {
            if ($slotError = $this->validateProposedDatesAgainstSettings($proposedDates, $fixture->proposed_dates ?? [])) {
                return response()->json(['message' => $slotError], 422);
            }
        }

        $teamName = $request->input('teamName') ?? $request->input('team_name') ?? $fixture->team_name;
        $oppositionClub = $request->input('oppositionClub') ?? $request->input('opposition_club') ?? $fixture->opposition_club;
        $matchType = $request->input('matchType') ?? $request->input('match_type') ?? $fixture->match_type;
        $venueType = $request->input('venueType') ?? $request->input('venue_type') ?? $fixture->venue_type;
        $grade = $request->input('grade') ?? $fixture->grade;
        $clubLocation = $request->input('clubLocation') ?? $request->input('club_location')
            ?? $request->input('location') ?? $fixture->club_location;
        $status = $this->normalizeStatus($request->input('status') ?? $fixture->status);

        $token = $fixture->proposal_token ?: Str::random(48);
        $frontendBase = $this->resolveFrontendBaseUrl($request);

        SessionTimingHelper::applyClubTimezone();
        $dateOptions = [];
        $latestDate = null;
        foreach ($proposedDates as $dtStr) {
            $parsed = SessionTimingHelper::parseDateTime($dtStr);
            if ($latestDate === null || $parsed->gt($latestDate)) {
                $latestDate = $parsed->copy();
            }
            $dateOptions[] = [
                'value' => $dtStr,
                'label' => $parsed->format('l · M j, Y · g:i A'),
                'url' => "{$frontendBase}/fixture-proposal/{$token}?date=" . urlencode($dtStr),
            ];
        }

        $minExpiry = now()->addDays(30);
        $dateExpiry = $latestDate ? $latestDate->copy()->addDay() : $minExpiry;
        $expiresAt = $dateExpiry->gt($minExpiry) ? $dateExpiry : $minExpiry;

        $fixtureData = [
            'team_name' => $teamName,
            'opposition_club' => $oppositionClub,
            'match_type' => $matchType,
            'venue_type' => $venueType,
            'grade' => $grade,
            'club_location' => $clubLocation,
            'status' => $status,
        ];

        $lockKey = "fixture_proposal_send_{$fixture->id}";
        $lock = \Illuminate\Support\Facades\Cache::lock($lockKey, 20);
        if (!$lock->get()) {
            return response()->json([
                'message' => 'A proposal email request is already in progress for this fixture. Please wait.',
            ], 422);
        }

        try {
            try {
                $sent = MailHelper::sendFixtureProposalNotification($fixtureData, $dateOptions, $toEmails);
                if (!$sent) {
                    return response()->json([
                        'message' => 'Fixture Proposal Notification is currently disabled. Enable it under Email Templates & Notifications to send proposals.',
                        'notification_disabled' => true,
                    ], 422);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Fixture proposal email sending failed: ' . $e->getMessage(), [
                    'exception' => $e,
                    'fixture_id' => $fixture->id,
                    'to' => $toEmails,
                ]);

                return response()->json([
                    'message' => 'Failed to deliver fixture proposal email: ' . $e->getMessage(),
                    'error' => $e->getMessage(),
                ], 500);
            }

            $fixture->update([
                'proposed_dates' => $proposedDates,
                'proposal_slot_limits' => $this->buildProposalSlotLimitsSnapshot($proposedDates, $fixture->proposal_slot_limits),
                'opposition_captain_email' => implode(', ', $toEmails),
                'proposal_token' => $token,
                'proposal_sent' => true,
                'proposal_sent_at' => now(),
                'proposal_expires_at' => $expiresAt,
            ]);

            $fresh = $fixture->fresh()->load(['leagueGroup', 'playSchedule:id']);

            return response()->json([
                'message' => 'Fixture proposal email sent successfully.',
                'to' => $toEmails,
                'fixture' => $this->formatFixture($fresh),
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Public endpoint: fetch fixture date proposal details by secret token.
     */
    public function showProposal(string $token)
    {
        $fixture = Fixture::where('proposal_token', $token)->first();
        if (!$fixture) {
            return response()->json(['message' => 'This proposal link is invalid or no longer exists.'], 404);
        }

        return response()->json($this->formatPublicProposal($fixture));
    }

    /**
     * Public endpoint: confirm one proposed date (one-time lock, fills fixture date & time automatically).
     */
    public function selectProposalDate(Request $request, string $token)
    {
        $request->validate([
            'date' => 'required|string',
        ]);

        return DB::transaction(function () use ($request, $token) {
            // Serialize concurrent slot bookings for the same date using the settings row lock.
            \App\Models\Setting::where('key', 'proposal_slots')->lockForUpdate()->first();

            $fixture = Fixture::lockForUpdate()->where('proposal_token', $token)->first();
            if (!$fixture) {
                return response()->json(['message' => 'This proposal link is invalid or no longer exists.'], 404);
            }

            if ($fixture->proposal_locked) {
                return response()->json([
                    'message' => 'A date has already been selected and locked for this fixture.',
                    'proposal' => $this->formatPublicProposal($fixture),
                ], 409);
            }

            if ($fixture->proposal_expires_at && now()->gt($fixture->proposal_expires_at)) {
                return response()->json([
                    'message' => 'This proposal link has expired. Please contact the club administrator.',
                    'proposal' => $this->formatPublicProposal($fixture),
                ], 410);
            }

            SessionTimingHelper::applyClubTimezone();
            try {
                $selectedNormalized = SessionTimingHelper::parseDateTime(trim((string) $request->input('date')))->format('Y-m-d H:i:s');
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Invalid date selection.'], 422);
            }

            $allowedDates = $this->parseAndNormalizeProposedDates($fixture->proposed_dates ?? []);
            if (!in_array($selectedNormalized, $allowedDates, true)) {
                return response()->json([
                    'message' => 'The selected date is not in the proposed dates list for this fixture.',
                ], 422);
            }

            $slotAvailability = $this->getProposalSlotAvailability($selectedNormalized, $fixture);
            if ($slotAvailability['isFull']) {
                $selectedParsed = SessionTimingHelper::parseDateTime($selectedNormalized);
                return response()->json([
                    'message' => "Slot not available for {$selectedParsed->format('l, M j, Y')}. Please pick another date.",
                    'slot_full' => true,
                    'proposal' => $this->formatPublicProposal($fixture->fresh()),
                ], 409);
            }

            $updates = [
                'date' => $selectedNormalized,
                'status' => 'Accepted',
                'proposal_selected_date' => $selectedNormalized,
                'proposal_responded_at' => now(),
                'proposal_responded_by' => $fixture->opposition_captain_email,
                'proposal_locked' => true,
            ];

            if (empty(trim((string) $fixture->name))) {
                $updates['name'] = trim(($fixture->team_name ?: '') . ' vs ' . ($fixture->opposition_club ?: ''));
            }

            $fixture->update($updates);

            return response()->json([
                'message' => 'Your preferred match date has been confirmed.',
                'proposal' => $this->formatPublicProposal($fixture->fresh()),
            ]);
        });
    }

    private function formatPublicProposal(Fixture $f): array
    {
        SessionTimingHelper::applyClubTimezone();
        $tz = SessionTimingHelper::clubTimezone();
        $appName = \App\Models\Setting::where('key', 'app_name')->value('value') ?? 'ClubConnect';

        $proposedFormatted = [];
        foreach (($f->proposed_dates ?? []) as $dtStr) {
            try {
                $parsed = SessionTimingHelper::parseDateTime($dtStr);
                $normalizedValue = $parsed->format('Y-m-d H:i:s');
                $slotInfo = $this->getProposalSlotAvailability($normalizedValue, $f);
                $proposedFormatted[] = [
                    'value' => $normalizedValue,
                    'iso' => $parsed->format('Y-m-d\TH:i:s'),
                    'day' => $parsed->format('l'),
                    'date' => $parsed->format('M j, Y'),
                    'time' => $parsed->format('g:i A'),
                    'label' => $parsed->format('l · M j, Y · g:i A'),
                    'slotLimit' => $slotInfo['limit'],
                    'slotsBooked' => $slotInfo['booked'],
                    'slotsRemaining' => $slotInfo['remaining'],
                    'isSlotFull' => $slotInfo['isFull'],
                ];
            } catch (\Throwable $e) {
                continue;
            }
        }

        $selectedFormatted = null;
        if (!empty($f->proposal_selected_date)) {
            $parsedSel = SessionTimingHelper::parseDateTime($f->proposal_selected_date);
            $selectedFormatted = [
                'value' => $parsedSel->format('Y-m-d H:i:s'),
                'iso' => $parsedSel->format('Y-m-d\TH:i:s'),
                'day' => $parsedSel->format('l'),
                'date' => $parsedSel->format('M j, Y'),
                'time' => $parsedSel->format('g:i A'),
                'label' => $parsedSel->format('l · M j, Y · g:i A'),
            ];
        }

        $isExpired = $f->proposal_expires_at ? now()->gt($f->proposal_expires_at) : false;

        return [
            'appName' => $appName,
            'timezone' => $tz,
            'name' => $f->name,
            'teamName' => $f->team_name,
            'oppositionClub' => $f->opposition_club,
            'matchType' => $f->match_type,
            'venueType' => $f->venue_type,
            'grade' => $f->grade,
            'clubLocation' => $f->club_location,
            'proposedDates' => $proposedFormatted,
            'proposalSentAt' => optional($f->proposal_sent_at)?->toISOString(),
            'proposalExpiresAt' => optional($f->proposal_expires_at)?->toISOString(),
            'proposalLocked' => (bool) $f->proposal_locked,
            'proposalSelectedDate' => $selectedFormatted,
            'proposalRespondedAt' => optional($f->proposal_responded_at)?->toISOString(),
            'isExpired' => $isExpired,
        ];
    }

    private function formatFixture(Fixture $f): array
    {
        SessionTimingHelper::applyClubTimezone();

        $dateStr = '';
        if ($f->date) {
            $parsed = SessionTimingHelper::parseDateTime($f->date);
            $dateStr = $parsed->format('Y-m-d\TH:i:s');
        }

        $proposedDates = [];
        foreach (($f->proposed_dates ?? []) as $pd) {
            if (!$pd) continue;
            try {
                $proposedDates[] = SessionTimingHelper::parseDateTime($pd)->format('Y-m-d\TH:i:s');
            } catch (\Throwable $e) {
                continue;
            }
        }

        $selectedProposalDate = null;
        if (!empty($f->proposal_selected_date)) {
            try {
                $selectedProposalDate = SessionTimingHelper::parseDateTime($f->proposal_selected_date)->format('Y-m-d\TH:i:s');
            } catch (\Throwable $e) {
                $selectedProposalDate = null;
            }
        }

        $status = $this->normalizeStatus($f->status);
        $playScheduleId = $f->relationLoaded('playSchedule')
            ? $f->playSchedule?->id
            : $f->play_schedule_id;

        return [
            'id' => $f->id,
            'name' => $f->name,
            'date' => $dateStr,
            'proposedDates' => $proposedDates,
            'proposed_dates' => $proposedDates,
            'proposalSent' => (bool) $f->proposal_sent,
            'proposal_sent' => (bool) $f->proposal_sent,
            'proposalSentAt' => optional($f->proposal_sent_at)?->toISOString(),
            'proposal_sent_at' => optional($f->proposal_sent_at)?->toISOString(),
            'proposalExpiresAt' => optional($f->proposal_expires_at)?->toISOString(),
            'proposal_expires_at' => optional($f->proposal_expires_at)?->toISOString(),
            'proposalSelectedDate' => $selectedProposalDate,
            'proposal_selected_date' => $selectedProposalDate,
            'proposalRespondedAt' => optional($f->proposal_responded_at)?->toISOString(),
            'proposal_responded_at' => optional($f->proposal_responded_at)?->toISOString(),
            'proposalRespondedBy' => $f->proposal_responded_by,
            'proposal_responded_by' => $f->proposal_responded_by,
            'proposalLocked' => (bool) $f->proposal_locked,
            'proposal_locked' => (bool) $f->proposal_locked,
            'leagueGroupId' => $f->league_group_id,
            'league_group_id' => $f->league_group_id,
            'leagueGroupName' => $f->leagueGroup?->name,
            'leagueGroupType' => $f->leagueGroup?->group_type,
            'matchType' => $f->match_type,
            'match_type' => $f->match_type,
            'venueType' => $f->venue_type,
            'venue_type' => $f->venue_type,
            'oppositionClub' => $f->opposition_club,
            'opposition_club' => $f->opposition_club,
            'teamName' => $f->team_name,
            'team_name' => $f->team_name,
            'clubLocation' => $f->club_location,
            'club_location' => $f->club_location,
            'homeCaptainEmail' => $f->home_captain_email,
            'home_captain_email' => $f->home_captain_email,
            'oppositionCaptainEmail' => $f->opposition_captain_email,
            'opposition_captain_email' => $f->opposition_captain_email,
            'emailSent' => (bool)$f->email_sent,
            'email_sent' => (bool)$f->email_sent,
            'emailSentAt' => optional($f->email_sent_at)?->toISOString(),
            'email_sent_at' => optional($f->email_sent_at)?->toISOString(),
            'playScheduleId' => $playScheduleId,
            'play_schedule_id' => $playScheduleId,
            'hasPlaySchedule' => !empty($playScheduleId),
            'has_play_schedule' => !empty($playScheduleId),
            'grade' => $f->grade,
            'status' => $status,
            'result' => $f->result,
            'homeTeamName' => $f->home_team_name ?? $f->team_name,
            'home_team_name' => $f->home_team_name ?? $f->team_name,
            'homeTotalMatches' => $f->home_total_matches,
            'home_total_matches' => $f->home_total_matches,
            'homeTotalGames' => $f->home_total_games,
            'home_total_games' => $f->home_total_games,
            'homeTotalPoints' => $f->home_total_points,
            'home_total_points' => $f->home_total_points,
            'visitingTeamName' => $f->visiting_team_name ?? $f->opposition_club,
            'visiting_team_name' => $f->visiting_team_name ?? $f->opposition_club,
            'visitingTotalMatches' => $f->visiting_total_matches,
            'visiting_total_matches' => $f->visiting_total_matches,
            'visitingTotalGames' => $f->visiting_total_games,
            'visiting_total_games' => $f->visiting_total_games,
            'visitingTotalPoints' => $f->visiting_total_points,
            'visiting_total_points' => $f->visiting_total_points,
            'createdAt' => optional($f->created_at)?->toISOString(),
            'updatedAt' => optional($f->updated_at)?->toISOString(),
        ];
    }
}
