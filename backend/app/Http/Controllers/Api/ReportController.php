<?php

namespace App\Http\Controllers\Api;

use App\Helpers\PermissionHelper;
use App\Helpers\SessionTimingHelper;
use App\Http\Controllers\Controller;
use App\Models\PlaySchedule;
use App\Models\Setting;
use App\Models\Training;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use ZipArchive;

class ReportController extends Controller
{
    public function monthly(Request $request)
    {
        if ($response = PermissionHelper::requireAnyAdminPermission($request, ['reports.view', 'transactions.view'])) {
            return $response;
        }

        $month = $this->resolveMonth($request->query('month'));
        $report = $this->buildMonthlyReportData($month);

        return response()->json($report);
    }

    public function monthlyExcel(Request $request)
    {
        if ($response = PermissionHelper::requireAnyAdminPermission($request, ['reports.view', 'transactions.view'])) {
            return $response;
        }

        $month = $this->resolveMonth($request->query('month'));
        $report = $this->buildMonthlyReportData($month);

        $tmpPath = $this->generateMonthlyXlsx($report);
        $safeMonth = preg_replace('/[^0-9-]/', '', $report['month']);
        $filename = "overall_report_{$safeMonth}.xlsx";

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ])->deleteFileAfterSend(true);
    }

    private function resolveMonth(mixed $raw): string
    {
        $tz = SessionTimingHelper::clubTimezone();
        if (is_string($raw) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', trim($raw))) {
            return trim($raw);
        }

        return Carbon::now($tz)->format('Y-m');
    }

    private function extractYearMonth(mixed $value, string $tz): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->setTimezone($tz)->format('Y-m');
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        // Fast path for naive DB date/datetime strings (stored in club timezone).
        if (preg_match('/^(\d{4}-\d{2})(?:-\d{2})?(?:[T\s]\d{2}:\d{2}(?::\d{2})?)?$/', $str, $m)) {
            return $m[1];
        }

        try {
            return Carbon::parse($str, $tz)->setTimezone($tz)->format('Y-m');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function normalizeScheduleName(string $name): string
    {
        return preg_replace('/\s+/', '', mb_strtolower(trim($name))) ?? '';
    }

    private function currencyLabel(string $symbol): string
    {
        return match (trim($symbol)) {
            '€' => 'Euro',
            '£' => 'GBP',
            '$' => 'USD',
            '₹' => 'INR',
            default => trim($symbol) !== '' ? trim($symbol) : 'Amount',
        };
    }

    private function trainingProgramBaseName(string $name): string
    {
        $base = explode(' - Week', $name)[0];
        $base = preg_replace('/ \(\d+\)$/', '', $base) ?? $base;
        return trim($base);
    }

    private function collectTrainingNames(array $sessions): array
    {
        $out = [];
        $seen = [];

        foreach ($sessions as $s) {
            $trimmed = trim((string) ($s->name ?? ''));
            if ($trimmed === '') {
                continue;
            }
            $key = mb_strtolower($trimmed);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $trimmed;
            }

            $base = $this->trainingProgramBaseName($trimmed);
            $baseKey = mb_strtolower($base);
            if ($base !== '' && !isset($seen[$baseKey])) {
                $seen[$baseKey] = true;
                $out[] = $base;
            }
        }

        return $out;
    }

    private function roundMoney(float $value): float
    {
        return round($value, 2);
    }

    private function buildMonthlyReportData(string $month): array
    {
        $tz = SessionTimingHelper::clubTimezone();
        $monthDate = Carbon::createFromFormat('Y-m-d', $month . '-01', $tz)->startOfMonth();
        $now = Carbon::now($tz);

        $currency = Setting::where('key', 'currency')->value('value');
        $currencySymbol = is_string($currency) && trim($currency) !== '' ? trim($currency) : '€';
        $currencyLabel = $this->currencyLabel($currencySymbol);

        $appName = Setting::where('key', 'appName')->value('value');
        if (!is_string($appName) || trim($appName) === '') {
            $appName = Setting::where('key', 'app_name')->value('value');
        }
        $clubName = is_string($appName) && trim($appName) !== '' ? trim($appName) : 'Club';

        // Load live data directly from database.
        $allTrainings = Training::orderBy('start_date', 'asc')->get();
        $allSchedules = PlaySchedule::orderBy('date', 'asc')->orderBy('name', 'asc')->get();
        $allTransactions = Transaction::orderBy('date', 'asc')->orderBy('id', 'asc')->get();

        // Track all months with activity for quick selection dropdown.
        $monthSet = [];
        foreach ($allTrainings as $t) {
            $ym = $this->extractYearMonth($t->start_date, $tz);
            if ($ym) {
                $monthSet[$ym] = true;
            }
        }
        foreach ($allSchedules as $s) {
            $ym = $this->extractYearMonth($s->date, $tz);
            if ($ym) {
                $monthSet[$ym] = true;
            }
        }

        // Pre-partition transactions for fast, exact matching.
        $trainingTxns = [];
        $playDebitByNorm = [];
        $playRefundByNorm = [];
        $expenses = [];

        foreach ($allTransactions as $tx) {
            $resolvedType = $tx->resolvedType();
            $desc = (string) ($tx->description ?? '');
            $amt = (float) $tx->amount;

            if ($resolvedType === 'expense') {
                $ym = $this->extractYearMonth($tx->date, $tz);
                if ($ym) {
                    $monthSet[$ym] = true;
                }
                if ($ym === $month) {
                    $expenses[] = [
                        'id' => $tx->id,
                        'name' => trim($desc) !== '' ? trim($desc) : (trim((string) ($tx->reason ?? '')) ?: 'Expense'),
                        'date' => $this->formatDateOnly($tx->date, $tz),
                        'amount' => $this->roundMoney($amt),
                    ];
                }
                continue;
            }

            // Training transactions (debits, refunds, and refund-reversals).
            if ($desc !== '' && stripos($desc, 'training') !== false) {
                $trainingTxns[] = $tx;
            }

            // Play session transactions.
            if ($tx->type === 'debit' && str_starts_with($desc, 'Play session:')) {
                $rest = substr($desc, strlen('Play session:'));
                $parts = explode(' - ', $rest);
                if (count($parts) >= 2) {
                    array_pop($parts);
                    $txScheduleName = implode(' - ', $parts);
                    $norm = $this->normalizeScheduleName($txScheduleName);
                    if ($norm !== '') {
                        $playDebitByNorm[$norm] = ($playDebitByNorm[$norm] ?? 0.0) + $amt;
                    }
                }
            } elseif (
                $resolvedType === 'refund' &&
                preg_match('/^Refund\s*[—–-]\s*cancelled play session:\s*(.*)$/iu', $desc, $m)
            ) {
                $parts = explode(' - ', $m[1]);
                if (count($parts) >= 2) {
                    array_pop($parts);
                    $txScheduleName = implode(' - ', $parts);
                    $norm = $this->normalizeScheduleName($txScheduleName);
                    if ($norm !== '') {
                        $playRefundByNorm[$norm] = ($playRefundByNorm[$norm] ?? 0.0) + $amt;
                    }
                }
            }
        }

        // 1. Trainings grouped by parent series + month (one row per monthly program, NOT per week).
        $trainingSeriesGroups = [];
        foreach ($allTrainings as $t) {
            if (strtolower(trim((string) $t->status)) === 'cancelled') {
                continue;
            }
            $ym = $this->extractYearMonth($t->start_date, $tz);
            if ($ym !== $month) {
                continue;
            }
            $pid = $t->parent_id ?: $t->id;
            $trainingSeriesGroups[$pid][] = $t;
        }

        $trainingRows = [];
        foreach ($trainingSeriesGroups as $pid => $sessions) {
            usort($sessions, function ($a, $b) use ($tz) {
                $da = Carbon::parse((string) $a->start_date, $tz)->getTimestamp();
                $db = Carbon::parse((string) $b->start_date, $tz)->getTimestamp();
                if ($da !== $db) {
                    return $da <=> $db;
                }
                return strcmp((string) $a->name, (string) $b->name);
            });

            $primary = $sessions[0];
            $names = $this->collectTrainingNames($sessions);
            $lowerNames = array_map(fn ($n) => mb_strtolower($n), $names);

            $collected = 0.0;
            $refunded = 0.0;
            $reversed = 0.0;
            $seenTxnIds = [];

            foreach ($trainingTxns as $tx) {
                if (isset($seenTxnIds[$tx->id])) {
                    continue;
                }
                $desc = (string) ($tx->description ?? '');
                $lowerDesc = mb_strtolower($desc);
                $matched = false;
                foreach ($lowerNames as $ln) {
                    if ($ln !== '' && str_contains($lowerDesc, $ln)) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    continue;
                }

                $seenTxnIds[$tx->id] = true;
                $amt = (float) $tx->amount;
                $trimmedDesc = trim($desc);

                if ($tx->type === 'debit') {
                    if (preg_match('/^reversed training absent\b/i', $trimmedDesc)) {
                        $reversed += $amt;
                    } else {
                        $collected += $amt;
                    }
                } elseif (
                    $tx->type === 'refund' ||
                    ($tx->type === 'credit' && $this->isTrainingRefundDescription($trimmedDesc))
                ) {
                    $refunded += $amt;
                }
            }

            $net = $this->roundMoney($collected - max(0.0, $refunded - $reversed));

            $trainingRows[] = [
                'id' => $primary->id,
                'parentId' => $pid,
                'name' => $primary->name,
                'status' => $primary->status,
                'startDate' => $this->formatDateOnly($primary->start_date, $tz),
                'weeksCount' => count($sessions),
                'amount' => $net,
                'collected' => $this->roundMoney($collected),
                'refunded' => $this->roundMoney(max(0.0, $refunded - $reversed)),
            ];
        }

        usort($trainingRows, function ($a, $b) {
            $cmp = strcmp((string) $a['startDate'], (string) $b['startDate']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp((string) $a['name'], (string) $b['name']);
        });

        // 2. Play sessions for the selected month.
        $playRows = [];
        foreach ($allSchedules as $sch) {
            if (strtolower(trim((string) $sch->status)) === 'cancelled') {
                continue;
            }
            $ym = $this->extractYearMonth($sch->date, $tz);
            if ($ym !== $month) {
                continue;
            }

            $norm = $this->normalizeScheduleName((string) $sch->name);
            $deb = $playDebitByNorm[$norm] ?? 0.0;
            $ref = $playRefundByNorm[$norm] ?? 0.0;
            $net = $this->roundMoney(max(0.0, $deb - $ref));

            $playRows[] = [
                'id' => $sch->id,
                'name' => $sch->name,
                'status' => $sch->status,
                'date' => $this->formatDateOnly($sch->date, $tz),
                'isLeagueMatch' => (bool) $sch->is_league_match,
                'amount' => $net,
                'collected' => $this->roundMoney($deb),
                'refunded' => $this->roundMoney($ref),
            ];
        }

        // Totals
        $trainingTotal = $this->roundMoney(array_sum(array_column($trainingRows, 'amount')));
        $playSessionTotal = $this->roundMoney(array_sum(array_column($playRows, 'amount')));
        $totalIncome = $this->roundMoney($trainingTotal + $playSessionTotal);
        $expenseTotal = $this->roundMoney(array_sum(array_column($expenses, 'amount')));
        $balance = $this->roundMoney($totalIncome - $expenseTotal);

        $availableMonths = array_keys($monthSet);
        sort($availableMonths);
        $availableMonths = array_reverse($availableMonths);

        return [
            'month' => $month,
            'monthLabel' => $monthDate->format('M Y'),       // e.g. "Dec 2026"
            'monthFullLabel' => $monthDate->format('F Y'),   // e.g. "December 2026"
            'shortMonthLabel' => $monthDate->format('M-y'),  // e.g. "Dec-26"
            'reportName' => 'Overall Report for ' . $monthDate->format('F Y'),
            'createdDate' => $now->format('d M Y'),
            'createdAtIso' => $now->toIso8601String(),
            'timezone' => $tz,
            'clubName' => $clubName,
            'currencySymbol' => $currencySymbol,
            'currencyLabel' => $currencyLabel,
            'trainings' => array_values($trainingRows),
            'playSessions' => array_values($playRows),
            'expenses' => array_values($expenses),
            'totals' => [
                'trainingTotal' => $trainingTotal,
                'playSessionTotal' => $playSessionTotal,
                'totalIncome' => $totalIncome,
                'expenseTotal' => $expenseTotal,
                'balance' => $balance,
            ],
            'availableMonths' => $availableMonths,
        ];
    }

    private function isTrainingRefundDescription(string $desc): bool
    {
        if (preg_match('/^training session absent\b/i', $desc)) {
            return true;
        }
        if (preg_match('/^refund\s*[—–-]\s*(cancelled|deleted|declined)\s+training/i', $desc)) {
            return true;
        }
        if (preg_match('/^training program (update|overpayment) refund\b/i', $desc)) {
            return true;
        }
        return (bool) (preg_match('/\brefund\b/i', $desc) && preg_match('/\btraining\b/i', $desc));
    }

    private function formatDateOnly(mixed $value, string $tz): string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->setTimezone($tz)->format('Y-m-d');
        }
        $str = trim((string) $value);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $str, $m)) {
            return $m[1];
        }
        try {
            return Carbon::parse($str, $tz)->setTimezone($tz)->format('Y-m-d');
        } catch (\Throwable $e) {
            return $str;
        }
    }

    private function xmlEscape(string $value): string
    {
        // Strip illegal XML 1.0 control characters.
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Resolve club logo bytes for embedding into the top-left of the XLSX report.
     *
     * @return array{bytes: string, ext: string, mime: string, width: int, height: int}|null
     */
    private function resolveLogoForXlsx(): ?array
    {
        $bytes = null;
        $raw = Setting::where('key', 'appLogoBase64')->value('value');

        if (is_string($raw) && preg_match('/^data:image\/(png|jpe?g);base64,(.+)$/i', trim($raw), $m)) {
            $decoded = base64_decode($m[2], true);
            if ($decoded !== false && $decoded !== '') {
                $bytes = $decoded;
            }
        }

        if ($bytes === null) {
            $fallback = base_path('../public/logo.png');
            if (is_file($fallback) && is_readable($fallback)) {
                $read = @file_get_contents($fallback);
                if ($read !== false && $read !== '') {
                    $bytes = $read;
                }
            }
        }

        if ($bytes === null) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return null;
        }

        $mime = strtolower((string) ($info['mime'] ?? ''));
        if ($mime === 'image/png') {
            $ext = 'png';
        } elseif ($mime === 'image/jpeg' || $mime === 'image/jpg') {
            $ext = 'jpg';
            $mime = 'image/jpeg';
        } else {
            return null;
        }

        return [
            'bytes' => $bytes,
            'ext' => $ext,
            'mime' => $mime,
            'width' => (int) $info[0],
            'height' => (int) $info[1],
        ];
    }

    /**
     * Build a genuine OOXML .xlsx workbook matching the monthly report reference layout,
     * with exact fills, borders, merged headers, embedded logo, currency formatting, and live formulas.
     */
    private function generateMonthlyXlsx(array $report): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'club_report_');
        if ($tmpFile === false) {
            throw new \RuntimeException('Failed to create temporary report file.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tmpFile);
            throw new \RuntimeException('Failed to initialize Excel archive.');
        }

        $logo = $this->resolveLogoForXlsx();

        $symbol = $report['currencySymbol'] ?: '€';
        $currencyLabel = $report['currencyLabel'] ?: 'Euro';
        $escapedSymbol = str_replace('"', '""', $symbol);
        $currencyFmtCode = "\"{$escapedSymbol}\" #,##0.00;-\"{$escapedSymbol}\" #,##0.00";

        $trainings = $report['trainings'];
        $playSessions = $report['playSessions'];
        $expenses = $report['expenses'];
        $totals = $report['totals'];

        $topRows = max(count($trainings), count($expenses), 1);
        $playRowsCount = max(count($playSessions), 1);

        $brandRow = 1;
        $headerRow = 2;
        $sectionHeaderRow = 3;
        $topStartRow = 4;
        $topEndRow = $topStartRow + $topRows - 1;
        $total1Row = $topEndRow + 1;
        $playHeaderRow = $total1Row + 1;
        $playStartRow = $playHeaderRow + 1;
        $playEndRow = $playStartRow + $playRowsCount - 1;
        $total2Row = $playEndRow + 1;
        $spacerRow = $total2Row + 1;
        $grandTotalRow = $spacerRow + 1;
        $balanceRow = $grandTotalRow;

        $isProfit = $totals['balance'] >= 0;

        // Style indexes (defined in styles.xml below):
        // 0 = default
        // 1 = Title / Report Name label (bold, 12pt, thin border)
        // 2 = Header meta bold right/center (thin border)
        // 3 = Header meta normal (thin border)
        // 4 = Peach section header (bold, #F8CBAD, thin border, left)
        // 5 = Peach section header (bold, #F8CBAD, thin border, right/center)
        // 6 = Data text (left, thin border)
        // 7 = Data text (center, thin border, muted status)
        // 8 = Data currency (right, thin border)
        // 9 = Subtotal label (bold, #D9E1F2, thin border, left)
        // 10 = Subtotal currency (bold, #D9E1F2, thin border, right)
        // 11 = Balance label profit (bold, #92D050, thin border, left)
        // 12 = Balance currency profit (bold, #92D050, thin border, right)
        // 13 = Balance label loss (bold, #FFC7CE, dark red text, thin border, left)
        // 14 = Balance currency loss (bold, #FFC7CE, dark red text, thin border, right)
        // 15 = Empty bordered cell
        // 16 = Title report name value (bold, 12pt, #FFFFFF, thin border, center)

        $makeStr = fn (string $ref, string $val, int $style = 6): string =>
            '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' .
            $this->xmlEscape($val) . '</t></is></c>';

        $makeEmpty = fn (string $ref, int $style = 15): string =>
            '<c r="' . $ref . '" s="' . $style . '"/>';

        $makeEmptyNoBorder = fn (string $ref): string =>
            '<c r="' . $ref . '" s="0"/>';

        $makeNum = fn (string $ref, float $val, int $style = 8): string =>
            '<c r="' . $ref . '" s="' . $style . '"><v>' . number_format($val, 2, '.', '') . '</v></c>';

        $makeFormula = fn (string $ref, string $formula, float $cachedVal, int $style = 10): string =>
            '<c r="' . $ref . '" s="' . $style . '"><f>' . $this->xmlEscape($formula) .
            '</f><v>' . number_format($cachedVal, 2, '.', '') . '</v></c>';

        $rowsXml = [];

        // Row 1: Brand header (Logo anchored top-left | Club name & full month top-right)
        $rowsXml[] = '<row r="' . $brandRow . '" ht="44" customHeight="1">'
            . $makeEmptyNoBorder('A1')
            . $makeEmptyNoBorder('B1')
            . $makeEmptyNoBorder('C1')
            . $makeStr('D1', ($report['clubName'] ?: 'Club') . ' · ' . $report['monthFullLabel'], 18)
            . $makeEmptyNoBorder('E1')
            . '</row>';

        // Row 2: Evenly aligned Report Name bar | Created Date (no awkward gap)
        $rowsXml[] = '<row r="' . $headerRow . '" ht="28" customHeight="1">'
            . $makeStr('A2', 'Report Name:  ' . $report['reportName'], 1)
            . $makeEmpty('B2', 1)
            . $makeEmpty('C2', 1)
            . $makeStr('D2', 'Created Date: ' . $report['createdDate'], 19)
            . $makeEmpty('E2', 19)
            . '</row>';

        // Row 3: Trainings | Status | Euro | Expense | Euro
        $rowsXml[] = '<row r="' . $sectionHeaderRow . '" ht="24" customHeight="1">'
            . $makeStr('A3', 'Trainings', 4)
            . $makeStr('B3', 'Status', 17)
            . $makeStr('C3', $currencyLabel, 5)
            . $makeStr('D3', 'Expense', 4)
            . $makeStr('E3', $currencyLabel, 5)
            . '</row>';

        // Top section rows (Trainings on left, Expenses on right)
        for ($i = 0; $i < $topRows; $i++) {
            $r = $topStartRow + $i;
            $cells = '';

            if (isset($trainings[$i])) {
                $t = $trainings[$i];
                $cells .= $makeStr("A{$r}", (string) $t['name'], 6)
                    . $makeStr("B{$r}", ucfirst((string) $t['status']), 7)
                    . $makeNum("C{$r}", (float) $t['amount'], 8);
            } else {
                $cells .= $makeEmpty("A{$r}", 15)
                    . $makeEmpty("B{$r}", 15)
                    . $makeEmpty("C{$r}", 15);
            }

            if (isset($expenses[$i])) {
                $e = $expenses[$i];
                $cells .= $makeStr("D{$r}", (string) $e['name'], 6)
                    . $makeNum("E{$r}", (float) $e['amount'], 8);
            } else {
                $cells .= $makeEmpty("D{$r}", 15)
                    . $makeEmpty("E{$r}", 15);
            }

            $rowsXml[] = '<row r="' . $r . '" ht="21" customHeight="1">' . $cells . '</row>';
        }

        // Total 1 row (Trainings subtotal + Expense total)
        $rowsXml[] = '<row r="' . $total1Row . '" ht="24" customHeight="1">'
            . $makeStr("A{$total1Row}", 'Total 1', 9)
            . $makeEmpty("B{$total1Row}", 9)
            . $makeFormula("C{$total1Row}", "SUM(C{$topStartRow}:C{$topEndRow})", (float) $totals['trainingTotal'], 10)
            . $makeStr("D{$total1Row}", 'Total', 9)
            . $makeFormula("E{$total1Row}", "SUM(E{$topStartRow}:E{$topEndRow})", (float) $totals['expenseTotal'], 10)
            . '</row>';

        // Play Session header row
        $rowsXml[] = '<row r="' . $playHeaderRow . '" ht="24" customHeight="1">'
            . $makeStr("A{$playHeaderRow}", 'Play Session', 4)
            . $makeStr("B{$playHeaderRow}", 'Status', 17)
            . $makeStr("C{$playHeaderRow}", $currencyLabel, 5)
            . $makeEmptyNoBorder("D{$playHeaderRow}")
            . $makeEmptyNoBorder("E{$playHeaderRow}")
            . '</row>';

        // Play Session rows
        for ($i = 0; $i < $playRowsCount; $i++) {
            $r = $playStartRow + $i;
            if (isset($playSessions[$i])) {
                $p = $playSessions[$i];
                $leftCells = $makeStr("A{$r}", (string) $p['name'], 6)
                    . $makeStr("B{$r}", ucfirst((string) $p['status']), 7)
                    . $makeNum("C{$r}", (float) $p['amount'], 8);
            } else {
                $leftCells = $makeEmpty("A{$r}", 15)
                    . $makeEmpty("B{$r}", 15)
                    . $makeEmpty("C{$r}", 15);
            }

            $rowsXml[] = '<row r="' . $r . '" ht="21" customHeight="1">'
                . $leftCells
                . $makeEmptyNoBorder("D{$r}")
                . $makeEmptyNoBorder("E{$r}")
                . '</row>';
        }

        // Total 2 row
        $rowsXml[] = '<row r="' . $total2Row . '" ht="24" customHeight="1">'
            . $makeStr("A{$total2Row}", 'Total 2', 9)
            . $makeEmpty("B{$total2Row}", 9)
            . $makeFormula("C{$total2Row}", "SUM(C{$playStartRow}:C{$playEndRow})", (float) $totals['playSessionTotal'], 10)
            . $makeEmptyNoBorder("D{$total2Row}")
            . $makeEmptyNoBorder("E{$total2Row}")
            . '</row>';

        // Clean unbordered spacer row
        $rowsXml[] = '<row r="' . $spacerRow . '" ht="12" customHeight="1">'
            . $makeEmptyNoBorder("A{$spacerRow}")
            . $makeEmptyNoBorder("B{$spacerRow}")
            . $makeEmptyNoBorder("C{$spacerRow}")
            . $makeEmptyNoBorder("D{$spacerRow}")
            . $makeEmptyNoBorder("E{$spacerRow}")
            . '</row>';

        // Grand Total + Balance (Profit) row
        $balLabelStyle = $isProfit ? 11 : 13;
        $balValStyle = $isProfit ? 12 : 14;
        $rowsXml[] = '<row r="' . $grandTotalRow . '" ht="26" customHeight="1">'
            . $makeStr("A{$grandTotalRow}", 'Total (Total 1 + Total 2)', 9)
            . $makeEmpty("B{$grandTotalRow}", 9)
            . $makeFormula("C{$grandTotalRow}", "C{$total1Row}+C{$total2Row}", (float) $totals['totalIncome'], 10)
            . $makeStr("D{$balanceRow}", 'Balance', $balLabelStyle)
            . $makeFormula("E{$balanceRow}", "C{$grandTotalRow}-E{$total1Row}", (float) $totals['balance'], $balValStyle)
            . '</row>';

        $sheetTitle = $this->xmlEscape(substr('Overall ' . $report['monthLabel'], 0, 31));

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews>'
            . '<cols>'
            . '<col min="1" max="1" width="46" customWidth="1"/>'
            . '<col min="2" max="2" width="14" customWidth="1"/>'
            . '<col min="3" max="3" width="18" customWidth="1"/>'
            . '<col min="4" max="4" width="40" customWidth="1"/>'
            . '<col min="5" max="5" width="18" customWidth="1"/>'
            . '</cols>'
            . '<sheetData>' . implode('', $rowsXml) . '</sheetData>'
            . '<mergeCells count="3">'
            . '<mergeCell ref="D1:E1"/>'
            . '<mergeCell ref="A2:C2"/>'
            . '<mergeCell ref="D2:E2"/>'
            . '</mergeCells>'
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . ($logo !== null ? '<drawing r:id="rId1"/>' : '')
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1">'
            . '<numFmt numFmtId="164" formatCode="' . $this->xmlEscape($currencyFmtCode) . '"/>'
            . '</numFmts>'
            . '<fonts count="6">'
            . '<font><sz val="10.5"/><name val="Calibri"/><color rgb="FF1E293B"/></font>'
            . '<font><b/><sz val="10.5"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '<font><b/><sz val="12"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF475569"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF991B1B"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF166534"/></font>'
            . '</fonts>'
            . '<fills count="7">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFCE4D6"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="20">'
            // 0: default (no border)
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            // 1: Report Name label
            . '<xf numFmtId="0" fontId="2" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 2: Header meta bold (Dec-26)
            . '<xf numFmtId="0" fontId="1" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 3: Header meta normal (Created Date / sysdate)
            . '<xf numFmtId="0" fontId="3" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 4: Soft peach section header left
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 5: Soft peach section header right
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 6: Data text left
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1" indent="1"/></xf>'
            // 7: Data status center
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 8: Data currency right
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 9: Subtotal label left (soft slate-blue #E2E8F0)
            . '<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 10: Subtotal currency right (#E2E8F0)
            . '<xf numFmtId="164" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 11: Balance label profit (soft emerald #DCFCE7)
            . '<xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 12: Balance currency profit (#DCFCE7)
            . '<xf numFmtId="164" fontId="5" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 13: Balance label loss (soft rose #FEE2E2)
            . '<xf numFmtId="0" fontId="4" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 14: Balance currency loss (#FEE2E2)
            . '<xf numFmtId="164" fontId="4" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 15: Empty bordered cell
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            // 16: Title report name value centered
            . '<xf numFmtId="0" fontId="2" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 17: Soft peach section header center
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 18: Brand row right-aligned (no border)
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 19: Header meta right-aligned (Created Date)
            . '<xf numFmtId="0" fontId="3" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" indent="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $sheetTitle . '" sheetId="1" r:id="rId1"/></sheets>'
            . '<calcPr fullCalcOnLoad="1"/>'
            . '</workbook>';

        $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . ($logo !== null
                ? '<Default Extension="' . $logo['ext'] . '" ContentType="' . $logo['mime'] . '"/>'
                : '')
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . ($logo !== null
                ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
                : '')
            . '</Types>';

        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $rootRelsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        if ($logo !== null) {
            $maxH = 476250; // ~50px in EMU, fits snugly inside 44pt row height (~58.7px)
            $aspect = $logo['width'] / max(1, $logo['height']);
            $cy = $maxH;
            $cx = (int) round($cy * $aspect);
            if ($cx > 1143000) { // cap width at ~120px
                $cx = 1143000;
                $cy = (int) round($cx / $aspect);
            }
            $rowOff = max(0, (int) round((558800 - $cy) / 2)); // vertically center in 44pt row

            $sheetRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing" Target="../drawings/drawing1.xml"/>'
                . '</Relationships>';

            $drawingXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" '
                . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
                . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<xdr:oneCellAnchor>'
                . '<xdr:from><xdr:col>0</xdr:col><xdr:colOff>57150</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>' . $rowOff . '</xdr:rowOff></xdr:from>'
                . '<xdr:ext cx="' . $cx . '" cy="' . $cy . '"/>'
                . '<xdr:pic>'
                . '<xdr:nvPicPr><xdr:cNvPr id="1" name="Club Logo"/><xdr:cNvPicPr/></xdr:nvPicPr>'
                . '<xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
                . '<xdr:spPr><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr>'
                . '</xdr:pic>'
                . '<xdr:clientData/>'
                . '</xdr:oneCellAnchor>'
                . '</xdr:wsDr>';

            $drawingRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/logo.' . $logo['ext'] . '"/>'
                . '</Relationships>';

            $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels', $sheetRelsXml);
            $zip->addFromString('xl/drawings/drawing1.xml', $drawingXml);
            $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $drawingRelsXml);
            $zip->addFromString('xl/media/logo.' . $logo['ext'], $logo['bytes']);
        }

        $zip->close();

        return $tmpFile;
    }
}
