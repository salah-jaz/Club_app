<?php

namespace App\Http\Controllers\Api;

use App\Models\PlaySchedule;
use App\Models\PlayInvitation;
use App\Models\Member;
use App\Models\Transaction;
use App\Helpers\FeeHelper;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Grade;
use App\Models\Holiday;
use App\Models\PlayerPosition;
use App\Models\Setting;
use App\Helpers\MailHelper;
use App\Helpers\PermissionHelper;
use App\Http\Controllers\Api\PolicyController;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    private $settingKeys = [
        'appName' => 'app_name',
        'appLogoText' => 'app_logo_text',
        'appLogoBase64' => 'app_logo_base64',
        'currency' => 'currency',
        'skipCreditConsumption' => 'skip_credit_consumption',
        'mailHost' => 'mail_host',
        'mailPort' => 'mail_port',
        'mailUsername' => 'mail_username',
        'mailPassword' => 'mail_password',
        'mailEncryption' => 'mail_encryption',
        'mailFromAddress' => 'mail_from_address',
        'mailFromName' => 'mail_from_name',
        'emailPrimaryColor' => 'email_primary_color',
        'emailBgColor' => 'email_bg_color',
        'emailTextColor' => 'email_text_color',
        'emailCardBgColor' => 'email_card_bg_color',
        'emailFooterText' => 'email_footer_text',
        'cancellationLockHours' => 'cancellation_lock_hours',
        'debitTimingHours' => 'debit_timing_hours',
        'autoPublishRotation' => 'auto_publish_rotation',
        'showGradeInCourtRotation' => 'show_grade_in_court_rotation',
        'adultDiscountPercent' => 'adult_discount_percent',
        'adultDiscountAmount' => 'adult_discount_amount',
        'adultDiscountMode' => 'adult_discount_mode',
        'juniorDiscountPercent' => 'junior_discount_percent',
        'juniorDiscountAmount' => 'junior_discount_amount',
        'juniorDiscountMode' => 'junior_discount_mode',
        'timezone' => 'timezone',
        'portalEyebrow' => 'portal_eyebrow',
        'portalTitle' => 'portal_title',
        'portalDescription' => 'portal_description',
    ];

    public function index()
    {
        $dbSettings = Setting::all()->pluck('value', 'key');

        $data = [
            'locations'       => Location::pluck('name')->toArray(),
            'grades'          => Grade::orderBy('rank')->orderBy('name')->pluck('name')->toArray(),
            'adultGrades'     => Grade::where('type', 'adult')->orderBy('rank')->orderBy('name')->pluck('name')->toArray(),
            'juniorGrades'    => Grade::where('type', 'junior')->orderBy('rank')->orderBy('name')->pluck('name')->toArray(),
            'holidays'        => Holiday::pluck('date')->toArray(),
            'holidayItems'    => Holiday::orderBy('date')->get()->map(fn ($h) => [
                'name' => $h->name ?? '',
                'date' => $h->date,
            ])->values()->all(),
            'playerPositions' => PlayerPosition::orderBy('name')->pluck('name')->toArray(),
            'playerPositionItems' => PlayerPosition::orderBy('name')->get()->map(fn ($p) => [
                'name' => $p->name,
                'skipLeagueFee' => (bool) $p->skip_league_fee,
            ])->values()->all(),
            'coaches' => json_decode($dbSettings->get('coaches') ?? '', true) ?: ['Coach Lee', 'Coach Alex', 'Coach Sarah'],
            'matchTypes' => json_decode($dbSettings->get('match_types') ?? '', true) ?: ['Friendly', 'League', 'Tournament', 'Practice'],
            'venueTypes' => json_decode($dbSettings->get('venue_types') ?? '', true) ?: ['Home', 'Away'],
            'proposalSlots' => $this->normalizeProposalSlots(json_decode($dbSettings->get('proposal_slots') ?? '', true)),
        ];

        foreach ($this->settingKeys as $camel => $snake) {
            $val = $dbSettings->get($snake);
            if (in_array($camel, ['skipCreditConsumption', 'showGradeInCourtRotation', 'autoPublishRotation'], true)) {
                if ($camel === 'autoPublishRotation') {
                    $data[$camel] = $val === null ? true : $val === 'true';
                } else {
                    $data[$camel] = $val === 'true';
                }
            } else if ($camel === 'cancellationLockHours' || $camel === 'debitTimingHours') {
                $data[$camel] = $val !== null ? (int)$val : null;
            } else if (in_array($camel, ['adultDiscountPercent', 'adultDiscountAmount', 'juniorDiscountPercent', 'juniorDiscountAmount'], true)) {
                $data[$camel] = $val !== null && $val !== '' ? (float)$val : 0;
            } else {
                $data[$camel] = $val;
            }
        }

        // Apply fallback defaults if not set in DB
        if (empty($data['appName'])) $data['appName'] = 'Connect App';
        if (empty($data['appLogoText'])) $data['appLogoText'] = 'C';
        if (empty($data['appLogoBase64'])) $data['appLogoBase64'] = '/logo.png';
        if (empty($data['portalEyebrow'])) $data['portalEyebrow'] = 'Private Member Portal';
        if (empty($data['portalTitle'])) $data['portalTitle'] = 'Run your badminton club without the spreadsheet chaos.';
        if (empty($data['portalDescription'])) $data['portalDescription'] = 'Manage memberships, credits, court rotations, and training schedules in one premium, unified interface.';
        if (empty($data['currency'])) $data['currency'] = '$';
        if (empty($data['timezone'])) {
            $data['timezone'] = 'Europe/Dublin';
            Setting::updateOrCreate(['key' => 'timezone'], ['value' => 'Europe/Dublin']);
        }
        if ($data['cancellationLockHours'] === null) $data['cancellationLockHours'] = 24;
        if ($data['debitTimingHours'] === null) $data['debitTimingHours'] = 24;
        if (!isset($data['autoPublishRotation'])) $data['autoPublishRotation'] = true;
        foreach (['adultDiscountPercent', 'adultDiscountAmount', 'juniorDiscountPercent', 'juniorDiscountAmount'] as $discountKey) {
            if (!isset($data[$discountKey])) $data[$discountKey] = 0;
        }
        foreach (['adultDiscountMode', 'juniorDiscountMode'] as $modeKey) {
            if (($data[$modeKey] ?? null) !== 'percent' && ($data[$modeKey] ?? null) !== 'amount') {
                $amountKey = str_replace('Mode', 'Amount', $modeKey);
                $percentKey = str_replace('Mode', 'Percent', $modeKey);
                $data[$modeKey] = (($data[$amountKey] ?? 0) > 0 && ($data[$percentKey] ?? 0) <= 0) ? 'amount' : 'percent';
            }
        }

        $defaultTemplates = MailHelper::getDefaultTemplates();
        $customTemplates = json_decode($dbSettings->get('email_templates') ?? '', true) ?: [];
        $mergedTemplates = [];
        foreach ($defaultTemplates as $key => $tpl) {
            $custom = $customTemplates[$key] ?? [];
            if (array_key_exists('is_enabled', $custom)) {
                $custom['is_enabled'] = filter_var($custom['is_enabled'], FILTER_VALIDATE_BOOLEAN);
            }
            $mergedTemplates[$key] = array_merge($tpl, $custom);
        }
        $data['emailTemplates'] = $mergedTemplates;
        $data['policies'] = PolicyController::getAllPoliciesData();

        // SEC-02: never expose SMTP credentials / template internals to non-privileged callers.
        $request = request();
        $caller = $request->user() ?: $request->user('sanctum');
        $isSettingsAdmin = $caller
            && $caller->role === 'admin'
            && (PermissionHelper::userHasPermission($caller, 'settings.view')
                || PermissionHelper::userHasPermission($caller, 'settings.edit'));

        if (!$isSettingsAdmin) {
            foreach (['mailPassword', 'mailHost', 'mailPort', 'mailUsername', 'mailEncryption'] as $secretKey) {
                unset($data[$secretKey]);
            }

            if ($caller) {
                // Authenticated non-settings users only need the per-template enabled flags.
                $data['emailTemplates'] = collect($mergedTemplates)
                    ->map(fn ($tpl) => ['is_enabled' => $tpl['is_enabled'] ?? true])
                    ->all();
            } else {
                $data['emailTemplates'] = new \stdClass();
            }
        }

        return response()->json($data);
    }

    public function update(Request $request)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'settings.edit')) {
            return $response;
        }

        // 1. Save standard settings
        foreach ($this->settingKeys as $camel => $snake) {
            if ($request->has($camel)) {
                $val = $request->input($camel);
                if (in_array($camel, ['skipCreditConsumption', 'showGradeInCourtRotation', 'autoPublishRotation'], true)) {
                    $val = filter_var($val, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
                }
                if (in_array($camel, ['adultDiscountMode', 'juniorDiscountMode'], true)) {
                    $val = $val === 'amount' ? 'amount' : 'percent';
                }
                Setting::updateOrCreate(['key' => $snake], ['value' => $val]);
            }
        }

        // 2. Save lists if provided
        if ($request->has('emailTemplates')) {
            $templates = $request->input('emailTemplates');
            if (is_array($templates)) {
                Setting::updateOrCreate(['key' => 'email_templates'], ['value' => json_encode($templates)]);
            }
        }

        if ($request->has('coaches')) {
            $newCoaches = array_values(array_filter($request->coaches ?? [], fn($c) => is_string($c) && trim($c) !== ''));
            Setting::updateOrCreate(['key' => 'coaches'], ['value' => json_encode($newCoaches)]);
        }

        if ($request->has('matchTypes')) {
            $newMatchTypes = array_values(array_filter($request->matchTypes ?? [], fn($m) => is_string($m) && trim($m) !== ''));
            Setting::updateOrCreate(['key' => 'match_types'], ['value' => json_encode($newMatchTypes)]);
        }

        if ($request->has('venueTypes')) {
            $newVenueTypes = array_values(array_filter($request->venueTypes ?? [], fn($v) => is_string($v) && trim($v) !== ''));
            Setting::updateOrCreate(['key' => 'venue_types'], ['value' => json_encode($newVenueTypes)]);
        }

        if ($request->has('proposalSlots')) {
            $oldSlotsJson = Setting::where('key', 'proposal_slots')->value('value');
            $oldSlots = json_decode($oldSlotsJson ?? '', true);
            if (is_array($oldSlots) && !empty($oldSlots)) {
                $legacyFixtures = \App\Models\Fixture::whereNotNull('proposed_dates')
                    ->whereNull('proposal_slot_limits')
                    ->get();
                foreach ($legacyFixtures as $lf) {
                    $snapshot = [];
                    foreach (($lf->proposed_dates ?? []) as $dtStr) {
                        try {
                            $dt = \App\Helpers\SessionTimingHelper::parseDateTime($dtStr);
                        } catch (\Throwable $e) {
                            continue;
                        }
                        $dayName = $dt->format('l');
                        $timeKey = $dt->format('H:i');
                        $dateKey = $dt->format('Y-m-d');
                        $daySlots = array_values(array_filter($oldSlots, function ($s) use ($dayName) {
                            return is_array($s) && trim((string) ($s['day'] ?? '')) === $dayName;
                        }));
                        if (empty($daySlots)) {
                            continue;
                        }
                        $exact = null;
                        foreach ($daySlots as $s) {
                            if (trim((string) ($s['startTime'] ?? $s['start_time'] ?? '')) === $timeKey) {
                                $exact = $s;
                                break;
                            }
                        }
                        $limit = $exact !== null
                            ? max(1, (int) ($exact['slots'] ?? 1))
                            : max(1, array_sum(array_map(fn ($s) => max(1, (int) ($s['slots'] ?? 1)), $daySlots)));
                        $snapshot[$dateKey] = $limit;
                    }
                    if (!empty($snapshot)) {
                        $lf->proposal_slot_limits = $snapshot;
                        $lf->save();
                    }
                }
            }

            $normalizedSlots = $this->normalizeProposalSlots($request->input('proposalSlots'));
            Setting::updateOrCreate(['key' => 'proposal_slots'], ['value' => json_encode($normalizedSlots)]);
        }

        if ($request->has('locations')) {
            $newLocations = $request->locations ?? [];
            Location::whereNotIn('name', $newLocations)->delete();
            $now = now();
            foreach ($newLocations as $loc) {
                Location::firstOrCreate(['name' => $loc], ['created_at' => $now, 'updated_at' => $now]);
            }
        }

        if ($request->has('adultGrades')) {
            $newAdultGrades = array_values(array_filter($request->adultGrades ?? [], fn($g) => is_string($g) && $g !== ''));
            Grade::where('type', 'adult')->whereNotIn('name', $newAdultGrades)->delete();
            $now = now();
            foreach ($newAdultGrades as $index => $g) {
                $rank = $index + 1;
                $grade = Grade::firstOrNew(['name' => $g]);
                $grade->type = 'adult';
                $grade->rank = $rank;
                if (!$grade->exists) {
                    $grade->created_at = $now;
                }
                $grade->updated_at = $now;
                $grade->save();
            }
        }

        if ($request->has('juniorGrades')) {
            $newJuniorGrades = array_values(array_filter($request->juniorGrades ?? [], fn($g) => is_string($g) && $g !== ''));
            Grade::where('type', 'junior')->whereNotIn('name', $newJuniorGrades)->delete();
            $now = now();
            foreach ($newJuniorGrades as $index => $g) {
                $rank = $index + 1;
                $grade = Grade::firstOrNew(['name' => $g]);
                $grade->type = 'junior';
                $grade->rank = $rank;
                if (!$grade->exists) {
                    $grade->created_at = $now;
                }
                $grade->updated_at = $now;
                $grade->save();
            }
        }

        $savedHolidayDates = [];
        if ($request->has('holidayItems')) {
            Holiday::truncate();
            $now = now();
            foreach ($request->holidayItems as $h) {
                if (is_array($h)) {
                    $date = $h['date'] ?? null;
                    $name = trim($h['name'] ?? '');
                } else {
                    $date = $h;
                    $name = '';
                }
                if ($date) {
                    Holiday::create(['date' => $date, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
                    $savedHolidayDates[] = \Carbon\Carbon::parse($date)->toDateString();
                }
            }
        } elseif ($request->has('holidays')) {
            Holiday::truncate();
            $now = now();
            foreach ($request->holidays as $h) {
                if (is_array($h)) {
                    $date = $h['date'] ?? null;
                    $name = trim($h['name'] ?? '');
                } else {
                    $date = $h;
                    $name = '';
                }
                if ($date) {
                    Holiday::create(['date' => $date, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
                    $savedHolidayDates[] = \Carbon\Carbon::parse($date)->toDateString();
                }
            }
        }

        $allHolidayDates = Holiday::pluck('date')->toArray();
        if (!empty($allHolidayDates)) {
            $this->processHolidayRefunds($allHolidayDates);
        }

        if ($request->has('playerPositionItems')) {
            $items = $request->playerPositionItems ?? [];
            $names = [];
            $now = now();
            foreach ($items as $item) {
                if (is_string($item)) {
                    $name = trim($item);
                    $skip = false;
                } elseif (is_array($item)) {
                    $name = trim((string) ($item['name'] ?? ''));
                    $skip = filter_var($item['skipLeagueFee'] ?? false, FILTER_VALIDATE_BOOLEAN);
                } else {
                    continue;
                }
                if ($name === '') {
                    continue;
                }
                $names[] = $name;
                $pos = PlayerPosition::firstOrNew(['name' => $name]);
                $pos->skip_league_fee = $skip;
                if (!$pos->exists) {
                    $pos->created_at = $now;
                }
                $pos->updated_at = $now;
                $pos->save();
            }
            if (!empty($names)) {
                PlayerPosition::whereNotIn('name', $names)->delete();
            } else {
                PlayerPosition::query()->delete();
            }
        } elseif ($request->has('playerPositions')) {
            // Legacy: name list only — preserve skip_league_fee for existing names
            $newPositions = array_values(array_filter(
                $request->playerPositions ?? [],
                fn($p) => is_string($p) && $p !== ''
            ));
            PlayerPosition::whereNotIn('name', $newPositions)->delete();
            $now = now();
            foreach ($newPositions as $pos) {
                PlayerPosition::firstOrCreate(
                    ['name' => $pos],
                    ['skip_league_fee' => false, 'created_at' => $now, 'updated_at' => $now]
                );
            }
        }

        \App\Helpers\SessionTimingHelper::applyClubTimezone();
        \App\Http\Controllers\Api\PlayScheduleController::processAutoPublishAndRotation();
        return $this->index();
    }

    public function testSmtp(Request $request)
    {
        if ($response = PermissionHelper::requireAdminPermission($request, 'settings.edit')) {
            return $response;
        }

        $request->validate([
            'mailHost' => 'required|string',
            'mailPort' => 'required',
            'mailUsername' => 'nullable|string',
            'mailPassword' => 'nullable|string',
            'mailEncryption' => 'nullable|string',
            'mailFromAddress' => 'required|email',
            'mailFromName' => 'required|string',
            'testEmail' => 'sometimes|email',
        ]);

        try {
            MailHelper::applySmtpSettings([
                'mailHost' => $request->mailHost,
                'mailPort' => $request->mailPort,
                'mailEncryption' => $request->mailEncryption,
                'mailUsername' => $request->mailUsername,
                'mailPassword' => $request->mailPassword,
                'mailFromAddress' => $request->mailFromAddress,
                'mailFromName' => $request->mailFromName,
            ]);

            $to = $request->input('testEmail', $request->user()->email);
            $subject = "SMTP Test Connection Success";
            $content = "
                <h2 style=\"color: #34D399; font-size: 18px; margin-top: 0;\">SMTP Connection Successful!</h2>
                <p>Hello,</p>
                <p>This is a test email sent from the club portal settings panel.</p>
                <p>If you are reading this email, it means your SMTP server configurations are correct and working perfectly.</p>
            ";

            MailHelper::sendEmail($to, $subject, $content);

            return response()->json([
                'status' => 'success',
                'message' => 'Test email sent successfully to ' . $to,
            ]);
        } catch (\Exception $e) {
            $msg = $e->getMessage();

            // Daily sending limit exceeded (e.g. Gmail 550 5.4.5)
            if (str_contains($msg, '550-5.4.5') || str_contains($msg, '550 5.4.5') || str_contains($msg, 'Daily user sending limit exceeded')) {
                return response()->json([
                    'status' => 'warning',
                    'message' => 'SMTP server authentication succeeded, but email delivery was blocked because your Gmail account (' . $request->mailUsername . ') exceeded its daily sending limit (500 emails/day). Please wait 24 hours or switch to an SMTP provider (e.g. SendGrid or Resend).',
                ], 200);
            }

            // Authentication failure
            if (str_contains($msg, '535') || str_contains($msg, 'Authentication failed') || str_contains($msg, 'BadCredentialsException')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'SMTP Authentication failed for username ' . $request->mailUsername . '. Please check your credentials or Google App Password.',
                ], 200);
            }

            // Connection / Socket failure
            if (str_contains($msg, 'Could not connect') || str_contains($msg, 'Connection refused') || str_contains($msg, 'Connection timed out') || str_contains($msg, 'stream_socket_client')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to connect to SMTP host (' . $request->mailHost . ':' . $request->mailPort . '). Check your host, port, and network.',
                ], 200);
            }

            // Extract clean message if formatted like Expected response code ... with message "..."
            if (preg_match('/with message "(.*?)"/s', $msg, $matches)) {
                $cleanMsg = $matches[1];
            } else {
                $cleanMsg = $msg;
            }

            return response()->json([
                'status' => 'error',
                'message' => 'SMTP Error: ' . $cleanMsg,
            ], 200);
        }
    }

    public function processHolidayRefunds(array $holidayDates): void
    {
        $holidayDates = array_values(array_unique(array_filter($holidayDates)));
        if (empty($holidayDates)) {
            return;
        }

        foreach ($holidayDates as $hDate) {
            $scheduleDateStr = \Carbon\Carbon::parse($hDate)->toDateString();

            $schedules = PlaySchedule::whereDate('date', $scheduleDateStr)->get();

            foreach ($schedules as $schedule) {
                $memberIdsToRefund = [];

                $invitations = PlayInvitation::where('schedule_id', $schedule->id)->get();
                foreach ($invitations as $invite) {
                    if ($invite->debited && is_string($invite->member_id) && !str_starts_with($invite->member_id, 'guest_')) {
                        $memberIdsToRefund[$invite->member_id] = $invite;
                    }
                }

                $debitTxns = Transaction::where('type', 'debit')
                    ->where(function ($q) use ($schedule) {
                        $q->where('description', 'Play session: ' . $schedule->name)
                          ->orWhere('description', 'like', '%' . $schedule->name . '%');
                    })
                    ->get();

                foreach ($debitTxns as $dt) {
                    if ($dt->member_id && !str_starts_with($dt->member_id, 'guest_')) {
                        if (!isset($memberIdsToRefund[$dt->member_id])) {
                            $memberIdsToRefund[$dt->member_id] = null;
                        }
                    }
                }

                foreach ($memberIdsToRefund as $memberId => $invite) {
                    $member = Member::find($memberId);
                    if (!$member) {
                        continue;
                    }

                    $walletMember = \App\Helpers\WalletHelper::resolveMember($member);

                    if ($walletMember->skip_credit_consumption || $this->memberSkipsLeagueFee($schedule, $member->id)) {
                        if ($invite) {
                            $invite->debited = false;
                            if (isset($invite->debited_amount)) {
                                $invite->debited_amount = null;
                            }
                            $invite->save();
                        }
                        continue;
                    }

                    $desc = 'Refund – Club Holiday: ' . $scheduleDateStr;
                    $descHyphen = 'Refund - Club Holiday: ' . $scheduleDateStr;

                    $alreadyRefunded = Transaction::where('member_id', $walletMember->id)
                        ->whereIn('type', Transaction::inflowTypes())
                        ->where(function ($q) use ($desc, $descHyphen, $scheduleDateStr) {
                            $q->where('description', $desc)
                              ->orWhere('description', $descHyphen)
                              ->orWhere('description', 'like', 'Refund%Club Holiday%' . $scheduleDateStr . '%');
                        })
                        ->exists();

                    if (!$alreadyRefunded) {
                        $refundAmount = null;
                        if ($invite && isset($invite->debited_amount) && $invite->debited_amount !== null) {
                            $refundAmount = (float) $invite->debited_amount;
                        } else {
                            $debitTxn = Transaction::where('member_id', $walletMember->id)
                                ->where('type', 'debit')
                                ->where(function ($q) use ($schedule) {
                                    $q->where('description', 'Play session: ' . $schedule->name)
                                      ->orWhere('description', 'like', 'Play session: ' . $schedule->name . '%')
                                      ->orWhere('description', 'like', '%' . $schedule->name . '%');
                                })
                                ->latest()
                                ->first();

                            $refundAmount = $debitTxn
                                ? (float) $debitTxn->amount
                                : FeeHelper::playSessionFee((float) $schedule->session_rate, 0, 1, $member);
                        }

                        if ($refundAmount > 0) {
                            $freshWallet = Member::where('id', $walletMember->id)->lockForUpdate()->first();
                            if ($freshWallet) {
                                $freshWallet->credit = round((float) $freshWallet->credit + $refundAmount, 2);
                                $freshWallet->save();

                                $transaction = Transaction::create([
                                    'id' => 't_' . Str::random(8),
                                    'member_id' => $freshWallet->id,
                                    'type' => 'refund',
                                    'amount' => $refundAmount,
                                    'description' => $desc,
                                    'date' => now(),
                                ]);

                                try {
                                    MailHelper::sendTransactionEmail($freshWallet, $transaction);
                                } catch (\Exception $e) {
                                    logger()->error("Holiday refund email failed for member {$freshWallet->id}: " . $e->getMessage());
                                }
                            }
                        }
                    }

                    if ($invite) {
                        $invite->debited = false;
                        if (isset($invite->debited_amount)) {
                            $invite->debited_amount = null;
                        }
                        $invite->save();
                    }
                }
            }
        }
    }

    private function memberSkipsLeagueFee(PlaySchedule $schedule, string $memberId): bool
    {
        if (!$schedule->is_league_match || empty($schedule->league_group_ids)) {
            return false;
        }

        $positions = DB::table('league_group_member')
            ->whereIn('league_group_id', $schedule->league_group_ids)
            ->where('member_id', $memberId)
            ->whereNotNull('position')
            ->pluck('position')
            ->unique()
            ->filter()
            ->values()
            ->all();

        if (empty($positions)) {
            return false;
        }

        return PlayerPosition::whereIn('name', $positions)
            ->where('skip_league_fee', true)
            ->exists();
    }

    private function normalizeProposalSlots($rawSlots): array
    {
        if (!is_array($rawSlots)) {
            return [];
        }

        $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $dayOrder = array_flip($validDays);
        $normalized = [];
        $seenDays = [];

        foreach ($rawSlots as $slot) {
            if (!is_array($slot)) {
                continue;
            }

            $day = trim((string) ($slot['day'] ?? ''));
            if (!in_array($day, $validDays, true) || isset($seenDays[$day])) {
                continue;
            }
            $seenDays[$day] = true;

            $startTime = trim((string) ($slot['startTime'] ?? $slot['start_time'] ?? ''));
            if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $startTime, $m)) {
                continue;
            }

            $startMinutes = ((int) $m[1]) * 60 + ((int) $m[2]);
            $endMinutes = ($startMinutes + 120) % 1440;
            $endTime = sprintf('%02d:%02d', intdiv($endMinutes, 60), $endMinutes % 60);

            $slotsCount = (int) ($slot['slots'] ?? 0);
            if ($slotsCount < 1) {
                $slotsCount = 1;
            }

            $id = trim((string) ($slot['id'] ?? ''));
            if ($id === '') {
                $id = 'ps_' . Str::random(8);
            }

            $normalized[] = [
                'id' => $id,
                'day' => $day,
                'startTime' => $startTime,
                'endTime' => $endTime,
                'slots' => $slotsCount,
            ];
        }

        usort($normalized, function ($a, $b) use ($dayOrder) {
            $dayDiff = ($dayOrder[$a['day']] ?? 99) <=> ($dayOrder[$b['day']] ?? 99);
            if ($dayDiff !== 0) {
                return $dayDiff;
            }
            return strcmp($a['startTime'], $b['startTime']);
        });

        return array_values($normalized);
    }
}
