<?php

namespace App\Services;

use Carbon\Carbon;

class SpreadsheetLedgerAnalyzerService
{
    /**
     * Analyze a raw 2D spreadsheet grid that may contain a date-column pivot dues matrix,
     * stacked/side-by-side cash sub-tables (Pengeluaran, TGL/masuk/keluar/Saldo), or both.
     */
    public function analyze(array $rawGrid, int $duesRate = 5000): array
    {
        $duesBlock = $this->detectPivotDuesBlock($rawGrid, $duesRate);
        $txStartRow = $duesBlock !== null ? ($duesBlock['end_row'] + 1) : 0;

        $txResult = $this->detectTransactionSubTables($rawGrid, $txStartRow, $duesBlock !== null);

        $notes = [];
        if ($duesBlock !== null && !empty($duesBlock['notes'])) {
            $notes = array_merge($notes, $duesBlock['notes']);
        }
        if (!empty($txResult['notes'])) {
            $notes = array_merge($notes, $txResult['notes']);
        }

        $hasPivotDues = $duesBlock !== null && !empty($duesBlock['students']);
        $hasTransactions = !empty($txResult['transactions']);

        return [
            'has_pivot_dues' => $hasPivotDues,
            'has_transactions' => $hasTransactions,
            'dues_block' => $duesBlock,
            'transactions' => $txResult['transactions'],
            'skipped_recap_rows' => $txResult['skipped_recap_rows'],
            'reported_balance' => $this->extractReportedBalance($rawGrid, $txStartRow),
            'notes' => array_values(array_unique(array_filter($notes))),
        ];
    }

    /**
     * Detect a date-column pivot dues matrix such as:
     * NAMA | 2025-09-18 | 2025-09-25 | ... | 23-26/11/26 | 2026-12-02
     */
    private function detectPivotDuesBlock(array $rawGrid, int $duesRate): ?array
    {
        $maxScan = min(10, count($rawGrid));
        $headerRowIdx = null;
        $nameCol = null;
        $npmCol = null;
        $dateCols = [];

        for ($r = 0; $r < $maxScan; $r++) {
            $row = $rawGrid[$r] ?? [];
            if (empty($row)) {
                continue;
            }

            $foundName = null;
            $foundNpm = null;
            $foundDates = [];

            foreach ($row as $c => $cell) {
                $norm = $this->normalizeHeaderToken((string) $cell);
                if ($foundName === null && preg_match('/^(?:nama|nama_lengkap|nama_mahasiswa|mahasiswa|name|student)$/', $norm)) {
                    $foundName = (int) $c;
                    continue;
                }
                if ($foundNpm === null && preg_match('/^(?:npm|nim|no_mahasiswa|nomor_pokok)$/', $norm)) {
                    $foundNpm = (int) $c;
                    continue;
                }

                $parsedDate = $this->parseFlexibleDate((string) $cell, true);
                if ($parsedDate !== null) {
                    $foundDates[(int) $c] = $parsedDate;
                }
            }

            if ($foundName !== null && count($foundDates) >= 2) {
                $headerRowIdx = $r;
                $nameCol = $foundName;
                $npmCol = $foundNpm;
                $dateCols = $foundDates;
                break;
            }
        }

        if ($headerRowIdx === null || $nameCol === null || empty($dateCols)) {
            return null;
        }

        // Resolve rare week collisions if two date columns fall on the same (year, month, week).
        $usedPeriodWeeks = [];
        foreach ($dateCols as $c => &$meta) {
            $ymKey = $meta['year'] . '-' . $meta['month'];
            if (!isset($usedPeriodWeeks[$ymKey])) {
                $usedPeriodWeeks[$ymKey] = [];
            }
            $wk = (int) $meta['week'];
            if (in_array($wk, $usedPeriodWeeks[$ymKey], true)) {
                for ($alt = 1; $alt <= 4; $alt++) {
                    if (!in_array($alt, $usedPeriodWeeks[$ymKey], true)) {
                        $wk = $alt;
                        break;
                    }
                }
            }
            $meta['week'] = $wk;
            $usedPeriodWeeks[$ymKey][] = $wk;
        }
        unset($meta);

        // First pass: collect raw student rows until hitting footer/summary or divider.
        $rawStudents = [];
        $positiveNumericValues = [];
        $endRow = $headerRowIdx;
        $reportedTotalRaw = null;
        $totalGridRows = count($rawGrid);

        for ($r = $headerRowIdx + 1; $r < $totalGridRows; $r++) {
            $row = $rawGrid[$r] ?? [];
            if (empty($row)) {
                $endRow = $r;
                break;
            }

            $rawName = trim((string) ($row[$nameCol] ?? ''));
            $normName = $this->normalizeHeaderToken($rawName);

            if ($this->isSummaryOrSectionLabel($normName)) {
                if (in_array($normName, ['all', 'total', 'grand_total', 'jumlah', 'total_all'], true)) {
                    $firstVal = $this->extractFirstNumericInRow($row, $nameCol + 1);
                    if ($firstVal !== null && $firstVal > 0 && ($reportedTotalRaw === null || $normName === 'all')) {
                        $reportedTotalRaw = $firstVal;
                    }
                    $endRow = $r;
                    continue;
                }
                // Reached a new section (e.g. Pengeluaran / TGL) without an intervening blank row.
                $endRow = $r - 1;
                break;
            }

            if ($rawName === '') {
                // Check if another sub-table header started on this row.
                if ($this->rowContainsSubTableHeader($row)) {
                    $endRow = $r - 1;
                    break;
                }
                $endRow = $r;
                continue;
            }

            $rowValues = [];
            foreach ($dateCols as $c => $dMeta) {
                $cellRaw = trim((string) ($row[$c] ?? ''));
                if ($cellRaw === '' || $cellRaw === '-' || $cellRaw === '0') {
                    continue;
                }
                $numVal = $this->parseLooseNumber($cellRaw);
                if ($numVal !== null && $numVal > 0) {
                    $positiveNumericValues[] = $numVal;
                    $rowValues[$c] = ['kind' => 'num', 'val' => $numVal];
                } elseif (in_array(strtolower($cellRaw), ['v', '✓', '✔', 'x', 'ya', 'yes', 'lunas', 'paid', 'ok', 'sudah'], true)) {
                    $rowValues[$c] = ['kind' => 'flag', 'val' => 1.0];
                }
            }

            $rawStudents[] = [
                'row_index' => $r,
                'name' => $rawName,
                'npm' => $npmCol !== null ? trim((string) ($row[$npmCol] ?? '')) : '',
                'cells' => $rowValues,
            ];
            $endRow = $r;
        }

        if (empty($rawStudents)) {
            return null;
        }

        // Detect thousands shorthand (e.g. 5 -> Rp 5.000, 2.5 -> Rp 2.500) when duesRate >= 1000.
        $scale = 1;
        $notes = [];
        if (!empty($positiveNumericValues) && $duesRate >= 1000) {
            $maxVal = max($positiveNumericValues);
            $sortedVals = $positiveNumericValues;
            sort($sortedVals);
            $medianVal = $sortedVals[(int) floor(count($sortedVals) / 2)];
            if ($medianVal > 0 && $medianVal < 500 && $maxVal < 500) {
                $scale = 1000;
                $sampleDisplay = rtrim(rtrim(number_format($medianVal, 2, '.', ''), '0'), '.');
                $notes[] = "Skala ribuan terdeteksi otomatis pada matriks iuran (angka {$sampleDisplay} dibaca sebagai Rp "
                    . number_format((int) round($medianVal * 1000), 0, ',', '.') . ').';
            }
        }

        $students = [];
        $matrixGrandTotal = 0;
        foreach ($rawStudents as $st) {
            $payments = [];
            $studentTotal = 0;

            foreach ($st['cells'] as $c => $entry) {
                $dMeta = $dateCols[$c];
                $amount = $entry['kind'] === 'flag'
                    ? $duesRate
                    : (int) round($entry['val'] * $scale);
                if ($amount < 500) {
                    $amount = $duesRate;
                }
                $payments[] = [
                    'date' => $dMeta['date'],
                    'month' => (int) $dMeta['month'],
                    'year' => (int) $dMeta['year'],
                    'week' => (int) $dMeta['week'],
                    'amount' => $amount,
                    'raw_header' => $dMeta['raw'],
                ];
                $studentTotal += $amount;
            }

            $matrixGrandTotal += $studentTotal;
            $students[] = [
                'name' => $st['name'],
                'npm' => $st['npm'],
                'payments' => $payments,
                'total_amount' => $studentTotal,
            ];
        }

        return [
            'header_row' => $headerRowIdx,
            'end_row' => $endRow,
            'date_columns' => array_values($dateCols),
            'scale' => $scale,
            'students' => $students,
            'matrix_total_amount' => $matrixGrandTotal,
            'reported_total_amount' => $reportedTotalRaw !== null ? (int) round($reportedTotalRaw * $scale) : null,
            'notes' => $notes,
        ];
    }

    /**
     * Scan rows below the dues block (or full grid) for stacked or side-by-side transaction sub-tables:
     * 1) Two-column ledger: TGL, Keterangan, masuk, keluar [, Saldo]
     * 2) Mini table: section title (Pengeluaran/Pemasukan) + tgl, jmlh/nominal, ket/keterangan
     * 3) Standard table: tanggal, jenis/tipe, nominal/jumlah, keterangan
     */
    private function detectTransactionSubTables(array $rawGrid, int $startRow, bool $hasDuesMatrix): array
    {
        $totalRows = count($rawGrid);
        $rawSubTables = [];
        $claimedHeaders = [];

        for ($r = $startRow; $r < $totalRows; $r++) {
            $row = $rawGrid[$r] ?? [];
            if (empty($row)) {
                continue;
            }

            $segments = $this->splitRowIntoHeaderSegments($row);
            foreach ($segments as $seg) {
                $detected = $this->classifyTransactionHeaderSegment($seg, $rawGrid, $r);
                if ($detected === null) {
                    continue;
                }

                $claimKey = $r . ':' . $detected['col_start'] . '-' . $detected['col_end'];
                if (isset($claimedHeaders[$claimKey])) {
                    continue;
                }
                $claimedHeaders[$claimKey] = true;

                $extracted = $this->readTransactionSubTableRows($rawGrid, $r, $detected);
                if (!empty($extracted['rows']) || !empty($extracted['skipped_recap'])) {
                    $rawSubTables[] = [
                        'schema' => $detected['schema'],
                        'priority' => $detected['schema'] === 'ledger_in_out' ? 1 : 2,
                        'rows' => $extracted['rows'],
                        'skipped_recap' => $extracted['skipped_recap'],
                        'scale' => $extracted['scale'],
                        'notes' => $extracted['notes'],
                    ];
                }
            }
        }

        // Prefer detailed two-column ledger rows first, then merge/deduplicate mini summary tables.
        usort($rawSubTables, function ($a, $b) {
            return $a['priority'] <=> $b['priority'];
        });

        $merged = [];
        $skippedRecap = [];
        $notes = [];
        $dedupCount = 0;

        foreach ($rawSubTables as $tbl) {
            $notes = array_merge($notes, $tbl['notes']);
            $skippedRecap = array_merge($skippedRecap, $tbl['skipped_recap']);

            foreach ($tbl['rows'] as $tx) {
                $matchedIdx = null;
                foreach ($merged as $idx => $existing) {
                    if (
                        $existing['date'] === $tx['date']
                        && $existing['type'] === $tx['type']
                        && (int) round($existing['amount']) === (int) round($tx['amount'])
                    ) {
                        $matchedIdx = $idx;
                        break;
                    }
                }

                if ($matchedIdx !== null) {
                    $dedupCount++;
                    // Enrich description when the two sub-tables use complementary labels (e.g. "bencana" + "donasi").
                    $existingDesc = $merged[$matchedIdx]['description'];
                    $newDesc = $tx['description'];
                    if (
                        $newDesc !== ''
                        && stripos($existingDesc, $newDesc) === false
                        && stripos($newDesc, $existingDesc) === false
                    ) {
                        $merged[$matchedIdx]['description'] = substr($existingDesc . ' / ' . $newDesc, 0, 180);
                    }
                    continue;
                }

                $merged[] = $tx;
            }
        }

        if ($dedupCount > 0) {
            $notes[] = "{$dedupCount} transaksi identik antar sub-tabel otomatis digabung agar tidak tercatat ganda.";
        }

        // When a pivot dues matrix is present in the same sheet, flag generic "kas" inflow ledger rows as optional.
        $genericInflowFlagged = 0;
        foreach ($merged as &$tx) {
            $tx['default_checked'] = true;
            $tx['optional_reason'] = null;
            if ($hasDuesMatrix && $tx['type'] === 'pemasukan') {
                $normDesc = $this->normalizeHeaderToken($tx['description']);
                if (in_array($normDesc, ['kas', 'uang_kas', 'iuran', 'iuran_kas', 'kas_kelas', 'kas_rutin', 'all'], true)) {
                    $tx['default_checked'] = false;
                    $tx['optional_reason'] = 'Opsional: kemungkinan sudah tercakup di matriks iuran atas (centang jika pemasukan terpisah)';
                    $genericInflowFlagged++;
                }
            }
        }
        unset($tx);

        if ($genericInflowFlagged > 0) {
            $notes[] = "{$genericInflowFlagged} baris pemasukan berlabel 'kas' di tabel mutasi tidak dicentang otomatis agar tidak dobel dengan matriks iuran.";
        }

        return [
            'transactions' => $merged,
            'skipped_recap_rows' => $skippedRecap,
            'notes' => array_values(array_unique(array_filter($notes))),
        ];
    }

    /**
     * Split a row into contiguous non-empty horizontal segments so side-by-side tables are isolated.
     */
    private function splitRowIntoHeaderSegments(array $row): array
    {
        $segments = [];
        $current = [];
        $maxCol = empty($row) ? -1 : max(array_keys($row));

        for ($c = 0; $c <= $maxCol; $c++) {
            $val = trim((string) ($row[$c] ?? ''));
            if ($val !== '') {
                $current[$c] = $val;
            } else {
                if (count($current) >= 2) {
                    $segments[] = $current;
                }
                $current = [];
            }
        }
        if (count($current) >= 2) {
            $segments[] = $current;
        }

        return $segments;
    }

    private function classifyTransactionHeaderSegment(array $segment, array $rawGrid, int $rowIdx): ?array
    {
        $cols = [
            'date' => null,
            'description' => null,
            'amount' => null,
            'type' => null,
            'masuk' => null,
            'keluar' => null,
            'saldo' => null,
        ];

        foreach ($segment as $c => $val) {
            $norm = $this->normalizeHeaderToken((string) $val);
            if ($cols['date'] === null && preg_match('/^(?:tgl|tanggal|date|waktu)$/', $norm)) {
                $cols['date'] = (int) $c;
            } elseif ($cols['description'] === null && preg_match('/^(?:ket|keterangan|deskripsi|uraian|catatan|description|keperluan|rincian)$/', $norm)) {
                $cols['description'] = (int) $c;
            } elseif ($cols['masuk'] === null && preg_match('/^(?:masuk|pemasukan|debit|debet|in|income|kas_masuk|uang_masuk)$/', $norm)) {
                $cols['masuk'] = (int) $c;
            } elseif ($cols['keluar'] === null && preg_match('/^(?:keluar|pengeluaran|kredit|credit|out|expense|kas_keluar|uang_keluar)$/', $norm)) {
                $cols['keluar'] = (int) $c;
            } elseif ($cols['saldo'] === null && preg_match('/^(?:saldo|saldo_rp|sisa|sisa_saldo|balance)$/', $norm)) {
                $cols['saldo'] = (int) $c;
            } elseif ($cols['amount'] === null && preg_match('/^(?:jmlh|jml|jumlah|nominal|total|amount|biaya|harga|uang|rp|rupiah)$/', $norm)) {
                $cols['amount'] = (int) $c;
            } elseif ($cols['type'] === null && preg_match('/^(?:jenis|tipe|type|kategori|arus|mutasi)$/', $norm)) {
                $cols['type'] = (int) $c;
            }
        }

        $colKeys = array_keys($segment);
        $colStart = min($colKeys);
        $colEnd = max($colKeys);

        // Schema 1: Two-column ledger (masuk + keluar).
        if ($cols['masuk'] !== null && $cols['keluar'] !== null && ($cols['date'] !== null || $cols['description'] !== null)) {
            return [
                'schema' => 'ledger_in_out',
                'col_start' => $colStart,
                'col_end' => $colEnd,
                'cols' => $cols,
                'default_type' => 'pengeluaran',
            ];
        }

        // Schema 2: Standard table with explicit type + amount.
        if ($cols['type'] !== null && $cols['amount'] !== null) {
            return [
                'schema' => 'standard_tx',
                'col_start' => $colStart,
                'col_end' => $colEnd,
                'cols' => $cols,
                'default_type' => 'pengeluaran',
            ];
        }

        // Schema 3: Mini table (tgl, jmlh, ket) with optional section title above (Pengeluaran / Pemasukan).
        if ($cols['amount'] !== null && ($cols['date'] !== null || $cols['description'] !== null)) {
            $defaultType = 'pengeluaran';
            if ($rowIdx > 0) {
                $aboveRow = $rawGrid[$rowIdx - 1] ?? [];
                for ($c = max(0, $colStart - 1); $c <= $colEnd + 1; $c++) {
                    $aboveNorm = $this->normalizeHeaderToken((string) ($aboveRow[$c] ?? ''));
                    if (preg_match('/^(?:pemasukan|kas_masuk|uang_masuk|income)$/', $aboveNorm)) {
                        $defaultType = 'pemasukan';
                        break;
                    }
                    if (preg_match('/^(?:pengeluaran|kas_keluar|uang_keluar|expense|belanja)$/', $aboveNorm)) {
                        $defaultType = 'pengeluaran';
                        break;
                    }
                }
            }

            return [
                'schema' => 'mini_tx',
                'col_start' => $colStart,
                'col_end' => $colEnd,
                'cols' => $cols,
                'default_type' => $defaultType,
            ];
        }

        return null;
    }

    private function readTransactionSubTableRows(array $rawGrid, int $headerRowIdx, array $tableMeta): array
    {
        $cols = $tableMeta['cols'];
        $colStart = $tableMeta['col_start'];
        $colEnd = $tableMeta['col_end'];
        $schema = $tableMeta['schema'];
        $defaultType = $tableMeta['default_type'];

        $totalRows = count($rawGrid);
        $rawEntries = [];
        $skippedRecap = [];
        $positiveAmounts = [];

        for ($r = $headerRowIdx + 1; $r < $totalRows; $r++) {
            $row = $rawGrid[$r] ?? [];
            $hasAnyInSpan = false;
            for ($c = $colStart; $c <= $colEnd; $c++) {
                if (trim((string) ($row[$c] ?? '')) !== '') {
                    $hasAnyInSpan = true;
                    break;
                }
            }

            if (!$hasAnyInSpan) {
                break;
            }

            $dateRaw = $cols['date'] !== null ? trim((string) ($row[$cols['date']] ?? '')) : '';
            $descRaw = $cols['description'] !== null ? trim((string) ($row[$cols['description']] ?? '')) : '';

            // Stop if a footer total or new header appears inside this column span.
            $firstCellNorm = $this->normalizeHeaderToken(trim((string) ($row[$colStart] ?? '')));
            if (in_array($firstCellNorm, ['total', 'jumlah', 'subtotal', 'grand_total', 'tgl', 'tanggal', 'pengeluaran', 'pemasukan'], true)) {
                break;
            }

            $parsedDate = $dateRaw !== '' ? $this->parseFlexibleDate($dateRaw, false) : null;
            $dateIso = $parsedDate ? $parsedDate['date'] : date('Y-m-d');

            if ($schema === 'ledger_in_out') {
                $inVal = $cols['masuk'] !== null ? $this->parseLooseNumber((string) ($row[$cols['masuk']] ?? '')) : null;
                $outVal = $cols['keluar'] !== null ? $this->parseLooseNumber((string) ($row[$cols['keluar']] ?? '')) : null;
                $saldoVal = $cols['saldo'] !== null ? $this->parseLooseNumber((string) ($row[$cols['saldo']] ?? '')) : null;

                $hasIn = $inVal !== null && $inVal > 0;
                $hasOut = $outVal !== null && $outVal > 0;

                if (!$hasIn && !$hasOut) {
                    if ($saldoVal !== null && $saldoVal > 0) {
                        $skippedRecap[] = [
                            'date' => $dateIso,
                            'description' => $descRaw !== '' ? $descRaw : 'Saldo rekap',
                            'saldo' => $saldoVal,
                        ];
                    }
                    continue;
                }

                if ($hasIn) {
                    $positiveAmounts[] = $inVal;
                    $rawEntries[] = [
                        'type' => 'pemasukan',
                        'amount' => $inVal,
                        'date' => $dateIso,
                        'description' => $descRaw !== '' ? $descRaw : 'Pemasukan kas',
                    ];
                }
                if ($hasOut) {
                    $positiveAmounts[] = $outVal;
                    $rawEntries[] = [
                        'type' => 'pengeluaran',
                        'amount' => $outVal,
                        'date' => $dateIso,
                        'description' => $descRaw !== '' ? $descRaw : 'Pengeluaran kas',
                    ];
                }
            } else {
                $amtVal = $cols['amount'] !== null ? $this->parseLooseNumber((string) ($row[$cols['amount']] ?? '')) : null;
                if ($amtVal === null || $amtVal <= 0) {
                    continue;
                }

                $type = $defaultType;
                if ($cols['type'] !== null) {
                    $rawT = strtolower(trim((string) ($row[$cols['type']] ?? '')));
                    if (in_array($rawT, ['pemasukan', 'masuk', 'in', 'debit', 'income'], true)) {
                        $type = 'pemasukan';
                    } elseif (in_array($rawT, ['pengeluaran', 'keluar', 'out', 'kredit', 'expense', 'belanja'], true)) {
                        $type = 'pengeluaran';
                    }
                }

                $positiveAmounts[] = $amtVal;
                $rawEntries[] = [
                    'type' => $type,
                    'amount' => $amtVal,
                    'date' => $dateIso,
                    'description' => $descRaw !== '' ? $descRaw : ($type === 'pengeluaran' ? 'Pengeluaran kas' : 'Pemasukan kas'),
                ];
            }
        }

        // Auto-detect thousands shorthand on mini tables (e.g. 50, 563, 92.5 -> Rp 50.000, Rp 563.000, Rp 92.500).
        $scale = 1;
        $notes = [];
        if ($schema !== 'ledger_in_out' && !empty($positiveAmounts)) {
            $maxAmt = max($positiveAmounts);
            if ($maxAmt > 0 && $maxAmt < 1000) {
                $scale = 1000;
                $notes[] = 'Skala ribuan terdeteksi otomatis pada sub-tabel pengeluaran/transaksi (contoh: 50 dibaca sebagai Rp 50.000).';
            }
        }

        $finalRows = [];
        foreach ($rawEntries as $entry) {
            $entry['amount'] = (int) round($entry['amount'] * $scale);
            $finalRows[] = $entry;
        }

        return [
            'rows' => $finalRows,
            'skipped_recap' => $skippedRecap,
            'scale' => $scale,
            'notes' => $notes,
        ];
    }

    /**
     * Parse flexible date strings including YYYY-MM-DD, DD/MM/YYYY, DD/MM/YY,
     * date ranges like "23-26/11/26", Indonesian months ("18 Sep 2025"), and Excel serials.
     */
    public function parseFlexibleDate(string $raw, bool $strictHeader = false): ?array
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }

        // Excel serial date (43000..55000 covers 2017..2050).
        if (is_numeric($clean)) {
            $num = (float) $clean;
            if ($num >= 43000 && $num <= 55000) {
                $ts = gmmktime(0, 0, 0, 12, 30, 1899) + ((int) floor($num) * 86400);
                $iso = gmdate('Y-m-d', $ts);
                return $this->buildDateMeta($iso, $clean);
            }
            return null;
        }

        // YYYY-MM-DD or YYYY/MM/DD
        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $clean, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if (checkdate($mo, $d, $y)) {
                return $this->buildDateMeta(sprintf('%04d-%02d-%02d', $y, $mo, $d), $clean);
            }
            return null;
        }

        // Date range with slash/dash: "23-26/11/26", "23-26/11/2026", "1-7/10/25"
        if (preg_match('/^(\d{1,2})\s*[-–]\s*(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/u', $clean, $m)) {
            $dayEnd = (int) $m[2];
            $mo = (int) $m[3];
            $y = (int) $m[4];
            if ($y < 100) {
                $y += 2000;
            }
            if (checkdate($mo, $dayEnd, $y)) {
                return $this->buildDateMeta(sprintf('%04d-%02d-%02d', $y, $mo, $dayEnd), $clean);
            }
            return null;
        }

        // DD/MM/YYYY, DD-MM-YYYY, DD/MM/YY, DD-MM-YY
        if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{2,4})$/', $clean, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            if (checkdate($mo, $d, $y)) {
                return $this->buildDateMeta(sprintf('%04d-%02d-%02d', $y, $mo, $d), $clean);
            }
            return null;
        }

        // Indonesian / English short month names: "18 Sep 2025", "23-26 Nov 26", "2 Des 2026"
        $monthMap = [
            'jan' => 1, 'januari' => 1, 'january' => 1,
            'feb' => 2, 'februari' => 2, 'february' => 2,
            'mar' => 3, 'maret' => 3, 'march' => 3,
            'apr' => 4, 'april' => 4,
            'mei' => 5, 'may' => 5,
            'jun' => 6, 'juni' => 6, 'june' => 6,
            'jul' => 7, 'juli' => 7, 'july' => 7,
            'agu' => 8, 'agt' => 8, 'aug' => 8, 'agustus' => 8, 'august' => 8,
            'sep' => 9, 'sept' => 9, 'september' => 9,
            'okt' => 10, 'oct' => 10, 'oktober' => 10, 'october' => 10,
            'nov' => 11, 'november' => 11,
            'des' => 12, 'dec' => 12, 'desember' => 12, 'december' => 12,
        ];

        if (preg_match('/^(?:\d{1,2}\s*[-–]\s*)?(\d{1,2})\s+([a-zA-Z]+)\.?\s+(\d{2,4})$/u', $clean, $m)) {
            $d = (int) $m[1];
            $mKey = strtolower($m[2]);
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            if (isset($monthMap[$mKey]) && checkdate($monthMap[$mKey], $d, $y)) {
                return $this->buildDateMeta(sprintf('%04d-%02d-%02d', $y, $monthMap[$mKey], $d), $clean);
            }
            return null;
        }

        if ($strictHeader) {
            return null;
        }

        try {
            $dt = Carbon::parse($clean);
            if ($dt->year >= 2020 && $dt->year <= 2035) {
                return $this->buildDateMeta($dt->format('Y-m-d'), $clean);
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    private function buildDateMeta(string $isoDate, string $raw): array
    {
        $parts = explode('-', $isoDate);
        $year = (int) $parts[0];
        $month = (int) $parts[1];
        $day = (int) $parts[2];
        $week = min(4, max(1, (int) ceil($day / 7)));

        return [
            'date' => $isoDate,
            'year' => $year,
            'month' => $month,
            'day' => $day,
            'week' => $week,
            'raw' => $raw,
        ];
    }

    private function extractReportedBalance(array $rawGrid, int $startRow): ?float
    {
        $totalRows = count($rawGrid);
        for ($r = $startRow; $r < $totalRows; $r++) {
            $row = $rawGrid[$r] ?? [];
            foreach ($row as $c => $val) {
                if ($this->normalizeHeaderToken((string) $val) === 'saldo') {
                    $nextVal = $this->parseLooseNumber((string) ($row[$c + 1] ?? ''));
                    if ($nextVal !== null && $nextVal > 0) {
                        return $nextVal < 1000 ? ($nextVal * 1000) : $nextVal;
                    }
                }
            }
        }
        return null;
    }

    private function rowContainsSubTableHeader(array $row): bool
    {
        $hits = 0;
        foreach ($row as $cell) {
            $norm = $this->normalizeHeaderToken((string) $cell);
            if (in_array($norm, ['pengeluaran', 'pemasukan', 'tgl', 'tanggal', 'keterangan', 'ket', 'masuk', 'keluar', 'saldo', 'saldo_rp', 'jmlh', 'jumlah'], true)) {
                $hits++;
            }
        }
        return $hits >= 2;
    }

    private function isSummaryOrSectionLabel(string $norm): bool
    {
        return in_array($norm, [
            'total',
            'all',
            'jumlah',
            'subtotal',
            'grand_total',
            'total_all',
            'saldo',
            'pengeluaran',
            'pemasukan',
            'tgl',
            'tanggal',
            'keterangan',
            'ket',
        ], true);
    }

    private function extractFirstNumericInRow(array $row, int $startCol): ?float
    {
        foreach ($row as $c => $val) {
            if ((int) $c < $startCol) {
                continue;
            }
            $n = $this->parseLooseNumber((string) $val);
            if ($n !== null && $n > 0) {
                return $n;
            }
        }
        return null;
    }

    private function normalizeHeaderToken(string $val): string
    {
        $norm = strtolower((string) preg_replace('/[^a-z0-9]+/i', '_', trim($val)));
        return trim($norm, '_');
    }

    private function parseLooseNumber(string $raw): ?float
    {
        $str = strtolower(trim($raw));
        if ($str === '' || $str === '-') {
            return null;
        }

        if (preg_match('/^([\d.,]+)\s*(?:rb|ribu|k)$/', $str, $m)) {
            $num = (float) str_replace(',', '.', str_replace('.', '', $m[1]));
            return $num * 1000;
        }

        $clean = preg_replace('/[^0-9.,]/', '', $str);
        if ($clean === '' || !preg_match('/\d/', $clean)) {
            return null;
        }

        // Indonesian thousands separator: 50.000 or 50.000,00
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $clean)) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $clean)) {
            $clean = str_replace(',', '', $clean);
        } elseif (strpos($clean, ',') !== false && strpos($clean, '.') === false) {
            $clean = str_replace(',', '.', $clean);
        }

        return is_numeric($clean) ? (float) $clean : null;
    }
}
