<?php

namespace App\Services;

use Illuminate\Support\Collection;
use ZipArchive;

class KasExcelExportService
{
    private const S_DEFAULT = 0;
    private const S_TITLE = 1;
    private const S_SUBTITLE = 2;
    private const S_SECTION = 3;
    private const S_SECTION_RED = 4;
    private const S_TH = 5;
    private const S_CELL_LEFT = 6;
    private const S_CELL_CENTER = 7;
    private const S_CELL_ZEBRA_LEFT = 8;
    private const S_CELL_ZEBRA_CENTER = 9;
    private const S_RP = 10;
    private const S_RP_ZEBRA = 11;
    private const S_RP_PAID = 12;
    private const S_CELL_UNPAID = 13;
    private const S_CELL_UNPAID_ZEBRA = 14;
    private const S_TOTAL_LABEL = 15;
    private const S_TOTAL_CENTER = 16;
    private const S_TOTAL_RP = 17;
    private const S_GRAND_LABEL = 18;
    private const S_GRAND_RP = 19;
    private const S_CARD_LABEL = 20;
    private const S_CARD_IN = 21;
    private const S_CARD_OUT = 22;
    private const S_CARD_DUES = 23;
    private const S_CARD_SALDO = 24;
    private const S_TYPE_IN = 25;
    private const S_TYPE_OUT = 26;
    private const S_RP_IN = 27;
    private const S_RP_OUT = 28;
    private const S_RP_IN_ZEBRA = 29;
    private const S_RP_OUT_ZEBRA = 30;
    private const S_NOTE = 31;

    private const MONTH_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agt',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /** @var array<string, int> */
    private $sharedStringMap = [];

    /** @var array<int, string> */
    private $sharedStrings = [];

    /**
     * Generate a clean, multi-sheet .xlsx workbook styled after the class kas ledger format
     * and return the temporary file path (caller must delete after sending).
     *
     * @param Collection $transactions
     * @param Collection $students
     * @param string $periodLabel e.g. "Semester 5" or "Semua Semester"
     * @param string $kelasLabel
     * @param string $tahunAjaran
     * @param float $duesRate
     * @return string Absolute path to generated .xlsx file
     */
    public function buildWorkbookFile(
        Collection $transactions,
        Collection $students,
        string $periodLabel,
        string $kelasLabel,
        string $tahunAjaran,
        float $duesRate
    ): string {
        $this->sharedStringMap = [];
        $this->sharedStrings = [];

        $exportedAt = date('d/m/Y H:i') . ' WIB';
        $periods = $this->collectSortedDuesPeriods($students);

        $totalIn = 0.0;
        $totalOut = 0.0;
        $expenses = [];
        foreach ($transactions as $tx) {
            $amt = (float) $tx->amount;
            if ($tx->type === 'pemasukan') {
                $totalIn += $amt;
            } elseif ($tx->type === 'pengeluaran') {
                $totalOut += $amt;
                $expenses[] = $tx;
            }
        }
        $saldoAkhir = $totalIn - $totalOut;

        $totalDuesNominal = 0.0;
        foreach ($students as $st) {
            $totalDuesNominal += $st->duesPayments->count() * $duesRate;
        }

        $sheet1Xml = $this->buildOverviewMatrixSheet(
            $students,
            $periods,
            $expenses,
            $periodLabel,
            $kelasLabel,
            $tahunAjaran,
            $duesRate,
            $exportedAt,
            $totalIn,
            $totalOut,
            $totalDuesNominal,
            $saldoAkhir
        );

        $sheet2Xml = $this->buildDetailedLedgerSheet(
            $transactions,
            $periodLabel,
            $kelasLabel,
            $tahunAjaran,
            $exportedAt
        );

        $sheet3Xml = $this->buildStudentDuesSummarySheet(
            $students,
            $periodLabel,
            $kelasLabel,
            $tahunAjaran,
            $duesRate,
            $exportedAt
        );

        $tmpFile = tempnam(sys_get_temp_dir(), 'kas_xlsx_');
        if ($tmpFile === false) {
            throw new \RuntimeException('Gagal membuat berkas sementara ekspor Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new \RuntimeException('Gagal membuat arsip workbook Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('docProps/core.xml', $this->buildCorePropsXml($periodLabel));
        $zip->addFromString('docProps/app.xml', $this->buildAppPropsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());
        $zip->addFromString('xl/sharedStrings.xml', $this->buildSharedStringsXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
        $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
        $zip->addFromString('xl/worksheets/sheet3.xml', $sheet3Xml);
        $zip->close();

        return $tmpFile;
    }

    /**
     * Collect unique (year, month, week) periods from paid dues, ordered chronologically.
     * Falls back to M1-M4 of the current month when no payments exist yet.
     *
     * @return array<int, array{key:string, year:int, month:int, week:int, label:string}>
     */
    private function collectSortedDuesPeriods(Collection $students): array
    {
        $map = [];
        foreach ($students as $st) {
            foreach ($st->duesPayments as $dp) {
                $y = (int) $dp->year;
                $m = (int) $dp->month;
                $w = (int) ($dp->week_number ?? $dp->week ?? 0);
                if ($y <= 0 || $m < 1 || $m > 12 || $w < 1 || $w > 4) {
                    continue;
                }
                $key = sprintf('%04d-%02d-%d', $y, $m, $w);
                if (!isset($map[$key])) {
                    $mShort = self::MONTH_SHORT[$m] ?? (string) $m;
                    $yShort = substr((string) $y, -2);
                    $map[$key] = [
                        'key' => $key,
                        'year' => $y,
                        'month' => $m,
                        'week' => $w,
                        'label' => "{$mShort} {$yShort} M{$w}",
                    ];
                }
            }
        }

        if (empty($map)) {
            $y = AcademicService::getRealCurrentYear();
            $m = AcademicService::getRealCurrentMonth();
            $mShort = self::MONTH_SHORT[$m] ?? (string) $m;
            $yShort = substr((string) $y, -2);
            for ($w = 1; $w <= 4; $w++) {
                $key = sprintf('%04d-%02d-%d', $y, $m, $w);
                $map[$key] = [
                    'key' => $key,
                    'year' => $y,
                    'month' => $m,
                    'week' => $w,
                    'label' => "{$mShort} {$yShort} M{$w}",
                ];
            }
        }

        ksort($map);
        return array_values($map);
    }

    /**
     * Sheet 1: Rekap Kas (Matrix of Student Dues per Period + Expenses + Cash Balance Summary)
     * Mirrors the familiar layout of KAS_KELAS.xlsx with clean borders, colors, and live SUM formulas.
     */
    private function buildOverviewMatrixSheet(
        Collection $students,
        array $periods,
        array $expenses,
        string $periodLabel,
        string $kelasLabel,
        string $tahunAjaran,
        float $duesRate,
        string $exportedAt,
        float $totalIn,
        float $totalOut,
        float $totalDuesNominal,
        float $saldoAkhir
    ): string {
        $periodCount = count($periods);
        // Columns: A=No, B=NPM, C=Nama Mahasiswa, D..(3+P)=Periods, (4+P)=Jml Mgg, (5+P)=Total Setor (Rp)
        $colWeekCount = 4 + $periodCount;
        $colTotalSetor = 5 + $periodCount;
        $totalCols = max(8, $colTotalSetor);
        $lastColLetter = $this->colLetter($totalCols);

        $rows = [];
        $merges = [];

        // Row 1: Title Banner
        $rows[] = $this->makeMergedBannerRow(1, $totalCols, 'REKAPITULASI KAS KELAS - S1 INFORMATIKA UPS TEGAL', self::S_TITLE, 30);
        $merges[] = "A1:{$lastColLetter}1";

        // Row 2: Subtitle Info
        $rateFormatted = number_format($duesRate, 0, ',', '.');
        $subtitle = "Periode: {$periodLabel} (Kelas {$kelasLabel}, TA {$tahunAjaran}) | Tarif Iuran: Rp {$rateFormatted}/minggu | Diekspor: {$exportedAt}";
        $rows[] = $this->makeMergedBannerRow(2, $totalCols, $subtitle, self::S_SUBTITLE, 22);
        $merges[] = "A2:{$lastColLetter}2";

        // Row 3: Blank spacer
        $rows[] = ['r' => 3, 'ht' => 8, 'cells' => []];

        // Rows 4-5: Executive Summary Cards (4 clean side-by-side blocks across columns A..H)
        $cardCols = [
            ['start' => 1, 'end' => 2, 'label' => 'TOTAL PEMASUKAN', 'value' => $totalIn, 'style' => self::S_CARD_IN],
            ['start' => 3, 'end' => 4, 'label' => 'TOTAL PENGELUARAN', 'value' => $totalOut, 'style' => self::S_CARD_OUT],
            ['start' => 5, 'end' => 6, 'label' => 'TOTAL IURAN MAHASISWA', 'value' => $totalDuesNominal, 'style' => self::S_CARD_DUES],
            ['start' => 7, 'end' => 8, 'label' => 'SALDO AKHIR KAS', 'value' => $saldoAkhir, 'style' => self::S_CARD_SALDO],
        ];
        $row4Cells = [];
        $row5Cells = [];
        foreach ($cardCols as $card) {
            $cStart = $this->colLetter($card['start']);
            $cEnd = $this->colLetter($card['end']);
            $merges[] = "{$cStart}4:{$cEnd}4";
            $merges[] = "{$cStart}5:{$cEnd}5";
            for ($c = $card['start']; $c <= $card['end']; $c++) {
                $row4Cells[] = $c === $card['start']
                    ? $this->strCell($c, 4, $card['label'], self::S_CARD_LABEL)
                    : $this->emptyCell($c, 4, self::S_CARD_LABEL);
                $row5Cells[] = $c === $card['start']
                    ? $this->numCell($c, 5, $card['value'], $card['style'])
                    : $this->emptyCell($c, 5, $card['style']);
            }
        }
        $rows[] = ['r' => 4, 'ht' => 19, 'cells' => $row4Cells];
        $rows[] = ['r' => 5, 'ht' => 26, 'cells' => $row5Cells];

        // Row 6: Blank spacer
        $rows[] = ['r' => 6, 'ht' => 10, 'cells' => []];

        // Row 7: Section 1 Title
        $matrixEndLetter = $this->colLetter($colTotalSetor);
        $rows[] = $this->makeMergedBannerRow(
            7,
            $colTotalSetor,
            'BAGIAN 1: MATRIKS IURAN MAHASISWA PER PERIODE (' . strtoupper($periodLabel) . ')',
            self::S_SECTION,
            23
        );
        $merges[] = "A7:{$matrixEndLetter}7";

        // Row 8: Table Header
        $headerCells = [
            $this->strCell(1, 8, 'No', self::S_TH),
            $this->strCell(2, 8, 'NPM', self::S_TH),
            $this->strCell(3, 8, 'Nama Mahasiswa', self::S_TH),
        ];
        foreach ($periods as $idx => $p) {
            $headerCells[] = $this->strCell(4 + $idx, 8, $p['label'], self::S_TH);
        }
        $headerCells[] = $this->strCell($colWeekCount, 8, 'Jml Mgg', self::S_TH);
        $headerCells[] = $this->strCell($colTotalSetor, 8, 'Total Setor (Rp)', self::S_TH);
        $rows[] = ['r' => 8, 'ht' => 28, 'cells' => $headerCells];

        // Student Matrix Rows
        $firstStudentRow = 9;
        $r = $firstStudentRow;
        $periodTotals = array_fill(0, $periodCount, 0.0);
        $grandWeeks = 0;
        $grandDues = 0.0;

        $no = 1;
        foreach ($students as $st) {
            $isZebra = ($no % 2) === 0;
            $paidSet = [];
            foreach ($st->duesPayments as $dp) {
                $w = (int) ($dp->week_number ?? $dp->week ?? 0);
                $k = sprintf('%04d-%02d-%d', (int) $dp->year, (int) $dp->month, $w);
                $paidSet[$k] = true;
            }

            $cells = [
                $this->numCell(1, $r, $no, $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                $this->strCell(2, $r, (string) ($st->npm ?: '-'), $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                $this->strCell(3, $r, (string) $st->name, $isZebra ? self::S_CELL_ZEBRA_LEFT : self::S_CELL_LEFT),
            ];

            $studentWeeks = 0;
            $studentTotal = 0.0;
            foreach ($periods as $idx => $p) {
                $colIdx = 4 + $idx;
                if (isset($paidSet[$p['key']])) {
                    $cells[] = $this->numCell($colIdx, $r, $duesRate, self::S_RP_PAID);
                    $periodTotals[$idx] += $duesRate;
                    $studentWeeks++;
                    $studentTotal += $duesRate;
                } else {
                    $cells[] = $this->strCell($colIdx, $r, '-', $isZebra ? self::S_CELL_UNPAID_ZEBRA : self::S_CELL_UNPAID);
                }
            }

            $firstPeriodCol = $this->colLetter(4);
            $lastPeriodCol = $this->colLetter(3 + $periodCount);
            $cells[] = $this->formulaCell(
                $colWeekCount,
                $r,
                "COUNT({$firstPeriodCol}{$r}:{$lastPeriodCol}{$r})",
                $studentWeeks,
                $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER
            );
            $cells[] = $this->formulaCell(
                $colTotalSetor,
                $r,
                "SUM({$firstPeriodCol}{$r}:{$lastPeriodCol}{$r})",
                $studentTotal,
                $isZebra ? self::S_RP_ZEBRA : self::S_RP
            );

            $grandWeeks += $studentWeeks;
            $grandDues += $studentTotal;

            $rows[] = ['r' => $r, 'ht' => 20, 'cells' => $cells];
            $no++;
            $r++;
        }

        if ($students->isEmpty()) {
            $merges[] = "A{$r}:{$matrixEndLetter}{$r}";
            $emptyRowCells = [$this->strCell(1, $r, 'Belum ada data mahasiswa terdaftar.', self::S_CELL_CENTER)];
            for ($c = 2; $c <= $colTotalSetor; $c++) {
                $emptyRowCells[] = $this->emptyCell($c, $r, self::S_CELL_CENTER);
            }
            $rows[] = ['r' => $r, 'ht' => 20, 'cells' => $emptyRowCells];
            $r++;
        }

        $lastStudentRow = max($firstStudentRow, $r - 1);

        // TOTAL per-period row
        $totalRow = $r;
        $merges[] = "A{$totalRow}:C{$totalRow}";
        $totalCells = [
            $this->strCell(1, $totalRow, 'TOTAL PER PERIODE', self::S_TOTAL_LABEL),
            $this->emptyCell(2, $totalRow, self::S_TOTAL_LABEL),
            $this->emptyCell(3, $totalRow, self::S_TOTAL_LABEL),
        ];
        foreach ($periods as $idx => $p) {
            $colIdx = 4 + $idx;
            $colL = $this->colLetter($colIdx);
            $formula = $students->isEmpty() ? '0' : "SUM({$colL}{$firstStudentRow}:{$colL}{$lastStudentRow})";
            $totalCells[] = $this->formulaCell($colIdx, $totalRow, $formula, $periodTotals[$idx], self::S_TOTAL_RP);
        }
        $wColL = $this->colLetter($colWeekCount);
        $sColL = $this->colLetter($colTotalSetor);
        $totalCells[] = $this->formulaCell(
            $colWeekCount,
            $totalRow,
            $students->isEmpty() ? '0' : "SUM({$wColL}{$firstStudentRow}:{$wColL}{$lastStudentRow})",
            $grandWeeks,
            self::S_TOTAL_CENTER
        );
        $totalCells[] = $this->formulaCell(
            $colTotalSetor,
            $totalRow,
            $students->isEmpty() ? '0' : "SUM({$sColL}{$firstStudentRow}:{$sColL}{$lastStudentRow})",
            $grandDues,
            self::S_TOTAL_RP
        );
        $rows[] = ['r' => $totalRow, 'ht' => 23, 'cells' => $totalCells];
        $r++;

        // ALL Grand Total Dues Row (mirrors KAS_KELAS.xlsx "ALL" row)
        $allRow = $r;
        $merges[] = "A{$allRow}:C{$allRow}";
        $allCells = [
            $this->strCell(1, $allRow, 'ALL - TOTAL IURAN TERHIMPUN', self::S_GRAND_LABEL),
            $this->emptyCell(2, $allRow, self::S_GRAND_LABEL),
            $this->emptyCell(3, $allRow, self::S_GRAND_LABEL),
        ];
        $merges[] = "D{$allRow}:{$sColL}{$allRow}";
        for ($c = 4; $c <= $colTotalSetor; $c++) {
            if ($c === 4) {
                $allCells[] = $this->formulaCell($c, $allRow, "{$sColL}{$totalRow}", $grandDues, self::S_GRAND_RP);
            } else {
                $allCells[] = $this->emptyCell($c, $allRow, self::S_GRAND_RP);
            }
        }
        $rows[] = ['r' => $allRow, 'ht' => 24, 'cells' => $allCells];
        $r++;

        // Blank spacer
        $rows[] = ['r' => $r, 'ht' => 14, 'cells' => []];
        $r++;

        // Section 2: Pengeluaran & Ringkasan Saldo (clean structured version of bottom table in KAS_KELAS.xlsx)
        $expCols = max(6, min(6, $totalCols));
        $expEndLetter = $this->colLetter($expCols);
        $rows[] = $this->makeMergedBannerRow(
            $r,
            $expCols,
            'BAGIAN 2: RINCIAN PENGELUARAN & RINGKASAN SALDO (' . strtoupper($periodLabel) . ')',
            self::S_SECTION_RED,
            23
        );
        $merges[] = "A{$r}:{$expEndLetter}{$r}";
        $r++;

        // Expense table header: A=No, B=Tanggal, C..E=Keterangan Pengeluaran, F=Nominal (Rp)
        $merges[] = "C{$r}:E{$r}";
        $rows[] = [
            'r' => $r,
            'ht' => 24,
            'cells' => [
                $this->strCell(1, $r, 'No', self::S_TH),
                $this->strCell(2, $r, 'Tanggal', self::S_TH),
                $this->strCell(3, $r, 'Keterangan Pengeluaran', self::S_TH),
                $this->emptyCell(4, $r, self::S_TH),
                $this->emptyCell(5, $r, self::S_TH),
                $this->strCell(6, $r, 'Nominal (Rp)', self::S_TH),
            ],
        ];
        $r++;

        $expStartRow = $r;
        if (empty($expenses)) {
            $merges[] = "A{$r}:F{$r}";
            $emptyRowCells = [$this->strCell(1, $r, 'Belum ada transaksi pengeluaran pada periode ini.', self::S_CELL_CENTER)];
            for ($c = 2; $c <= 6; $c++) {
                $emptyRowCells[] = $this->emptyCell($c, $r, self::S_CELL_CENTER);
            }
            $rows[] = ['r' => $r, 'ht' => 20, 'cells' => $emptyRowCells];
            $r++;
        } else {
            $expNo = 1;
            foreach ($expenses as $exp) {
                $isZebra = ($expNo % 2) === 0;
                $merges[] = "C{$r}:E{$r}";
                $descStyle = $isZebra ? self::S_CELL_ZEBRA_LEFT : self::S_CELL_LEFT;
                $rows[] = [
                    'r' => $r,
                    'ht' => 20,
                    'cells' => [
                        $this->numCell(1, $r, $expNo, $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                        $this->strCell(2, $r, $exp->date ? $exp->date->format('d/m/Y') : '-', $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                        $this->strCell(3, $r, (string) $exp->description, $descStyle),
                        $this->emptyCell(4, $r, $descStyle),
                        $this->emptyCell(5, $r, $descStyle),
                        $this->numCell(6, $r, (float) $exp->amount, $isZebra ? self::S_RP_OUT_ZEBRA : self::S_RP_OUT),
                    ],
                ];
                $expNo++;
                $r++;
            }
        }
        $expEndRow = $r - 1;

        // Total Pengeluaran row
        $expTotalRow = $r;
        $merges[] = "A{$expTotalRow}:E{$expTotalRow}";
        $expFormula = empty($expenses) ? '0' : "SUM(F{$expStartRow}:F{$expEndRow})";
        $expTotalCells = [$this->strCell(1, $expTotalRow, 'TOTAL PENGELUARAN', self::S_TOTAL_LABEL)];
        for ($c = 2; $c <= 5; $c++) {
            $expTotalCells[] = $this->emptyCell($c, $expTotalRow, self::S_TOTAL_LABEL);
        }
        $expTotalCells[] = $this->formulaCell(6, $expTotalRow, $expFormula, $totalOut, self::S_TOTAL_RP);
        $rows[] = ['r' => $expTotalRow, 'ht' => 22, 'cells' => $expTotalCells];
        $r++;

        // Total Pemasukan row
        $inRow = $r;
        $merges[] = "A{$inRow}:E{$inRow}";
        $inCells = [$this->strCell(1, $inRow, 'TOTAL PEMASUKAN (IURAN & PEMASUKAN LAINNYA)', self::S_CELL_LEFT)];
        for ($c = 2; $c <= 5; $c++) {
            $inCells[] = $this->emptyCell($c, $inRow, self::S_CELL_LEFT);
        }
        $inCells[] = $this->numCell(6, $inRow, $totalIn, self::S_RP_IN);
        $rows[] = ['r' => $inRow, 'ht' => 22, 'cells' => $inCells];
        $r++;

        // Final Balance Row (formula: Pemasukan - Pengeluaran)
        $saldoRow = $r;
        $merges[] = "A{$saldoRow}:E{$saldoRow}";
        $saldoCells = [$this->strCell(1, $saldoRow, 'SALDO AKHIR KAS KELAS', self::S_GRAND_LABEL)];
        for ($c = 2; $c <= 5; $c++) {
            $saldoCells[] = $this->emptyCell($c, $saldoRow, self::S_GRAND_LABEL);
        }
        $saldoCells[] = $this->formulaCell(6, $saldoRow, "F{$inRow}-F{$expTotalRow}", $saldoAkhir, self::S_GRAND_RP);
        $rows[] = ['r' => $saldoRow, 'ht' => 25, 'cells' => $saldoCells];
        $r += 2;

        // Footer Note
        $merges[] = "A{$r}:{$lastColLetter}{$r}";
        $rows[] = [
            'r' => $r,
            'ht' => 18,
            'cells' => [
                $this->strCell(1, $r, 'Catatan: Rincian setiap mutasi masuk/keluar tersedia pada lembar kerja "Buku Kas Rinci", dan ringkasan iuran per mahasiswa pada lembar kerja "Rekap Iuran".', self::S_NOTE),
            ],
        ];

        // Column widths
        $colWidths = [
            1 => 6,   // No
            2 => 15,  // NPM
            3 => 28,  // Nama Mahasiswa
        ];
        for ($i = 0; $i < $periodCount; $i++) {
            $colWidths[4 + $i] = 13;
        }
        $colWidths[$colWeekCount] = 10;
        $colWidths[$colTotalSetor] = 17;
        for ($c = $colTotalSetor + 1; $c <= $totalCols; $c++) {
            $colWidths[$c] = 14;
        }

        return $this->renderWorksheetXml($rows, $colWidths, $merges, 8, null);
    }

    /**
     * Sheet 2: Buku Kas Rinci (Detailed Chronological Ledger with Freeze Panes & AutoFilter)
     */
    private function buildDetailedLedgerSheet(
        Collection $transactions,
        string $periodLabel,
        string $kelasLabel,
        string $tahunAjaran,
        string $exportedAt
    ): string {
        $totalCols = 10;
        $lastCol = $this->colLetter($totalCols);
        $rows = [];
        $merges = [];

        $rows[] = $this->makeMergedBannerRow(1, $totalCols, 'BUKU KAS MUTASI RINCI - S1 INFORMATIKA UPS TEGAL', self::S_TITLE, 28);
        $merges[] = "A1:{$lastCol}1";

        $rows[] = $this->makeMergedBannerRow(2, $totalCols, "Periode: {$periodLabel} (Kelas {$kelasLabel}, TA {$tahunAjaran}) | Diekspor: {$exportedAt}", self::S_SUBTITLE, 21);
        $merges[] = "A2:{$lastCol}2";

        $rows[] = ['r' => 3, 'ht' => 8, 'cells' => []];

        $headers = [
            'No',
            'Tanggal',
            'Semester',
            'Tipe',
            'Keterangan Transaksi',
            'Nama Mahasiswa',
            'NPM',
            'Masuk (Rp)',
            'Keluar (Rp)',
            'Saldo (Rp)',
        ];
        $hCells = [];
        foreach ($headers as $idx => $label) {
            $hCells[] = $this->strCell($idx + 1, 4, $label, self::S_TH);
        }
        $rows[] = ['r' => 4, 'ht' => 26, 'cells' => $hCells];

        $startRow = 5;
        $r = $startRow;
        $no = 1;
        $runningBalance = 0.0;
        $totalIn = 0.0;
        $totalOut = 0.0;

        foreach ($transactions as $tx) {
            $isZebra = ($no % 2) === 0;
            $in = $tx->type === 'pemasukan' ? (float) $tx->amount : 0.0;
            $out = $tx->type === 'pengeluaran' ? (float) $tx->amount : 0.0;
            $totalIn += $in;
            $totalOut += $out;
            $runningBalance += ($in - $out);

            $mhsName = $tx->user ? (string) $tx->user->name : 'Kas Umum';
            $mhsNpm = $tx->user ? (string) ($tx->user->npm ?: '-') : '-';
            $isIn = $tx->type === 'pemasukan';

            $saldoFormula = $r === $startRow
                ? "H{$r}-I{$r}"
                : "J" . ($r - 1) . "+H{$r}-I{$r}";

            $rows[] = [
                'r' => $r,
                'ht' => 20,
                'cells' => [
                    $this->numCell(1, $r, $no, $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->strCell(2, $r, $tx->date ? $tx->date->format('d/m/Y') : '-', $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->strCell(3, $r, (string) $tx->semester, $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->strCell(4, $r, $isIn ? 'PEMASUKAN' : 'PENGELUARAN', $isIn ? self::S_TYPE_IN : self::S_TYPE_OUT),
                    $this->strCell(5, $r, (string) $tx->description, $isZebra ? self::S_CELL_ZEBRA_LEFT : self::S_CELL_LEFT),
                    $this->strCell(6, $r, $mhsName, $isZebra ? self::S_CELL_ZEBRA_LEFT : self::S_CELL_LEFT),
                    $this->strCell(7, $r, $mhsNpm, $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->numCell(8, $r, $in, $in > 0 ? ($isZebra ? self::S_RP_IN_ZEBRA : self::S_RP_IN) : ($isZebra ? self::S_RP_ZEBRA : self::S_RP)),
                    $this->numCell(9, $r, $out, $out > 0 ? ($isZebra ? self::S_RP_OUT_ZEBRA : self::S_RP_OUT) : ($isZebra ? self::S_RP_ZEBRA : self::S_RP)),
                    $this->formulaCell(10, $r, $saldoFormula, $runningBalance, $isZebra ? self::S_RP_ZEBRA : self::S_RP),
                ],
            ];
            $no++;
            $r++;
        }

        if ($transactions->isEmpty()) {
            $merges[] = "A{$r}:J{$r}";
            $emptyCells = [$this->strCell(1, $r, 'Belum ada catatan transaksi kas pada periode ini.', self::S_CELL_CENTER)];
            for ($c = 2; $c <= 10; $c++) {
                $emptyCells[] = $this->emptyCell($c, $r, self::S_CELL_CENTER);
            }
            $rows[] = ['r' => $r, 'ht' => 22, 'cells' => $emptyCells];
            $r++;
        }

        $lastDataRow = $r - 1;
        $totalRow = $r;
        $merges[] = "A{$totalRow}:G{$totalRow}";
        $tCells = [$this->strCell(1, $totalRow, 'TOTAL MUTASI & SALDO AKHIR', self::S_GRAND_LABEL)];
        for ($c = 2; $c <= 7; $c++) {
            $tCells[] = $this->emptyCell($c, $totalRow, self::S_GRAND_LABEL);
        }
        $tCells[] = $this->formulaCell(8, $totalRow, $transactions->isEmpty() ? '0' : "SUM(H{$startRow}:H{$lastDataRow})", $totalIn, self::S_GRAND_RP);
        $tCells[] = $this->formulaCell(9, $totalRow, $transactions->isEmpty() ? '0' : "SUM(I{$startRow}:I{$lastDataRow})", $totalOut, self::S_GRAND_RP);
        $tCells[] = $this->formulaCell(10, $totalRow, "H{$totalRow}-I{$totalRow}", $runningBalance, self::S_GRAND_RP);
        $rows[] = ['r' => $totalRow, 'ht' => 24, 'cells' => $tCells];

        $colWidths = [
            1 => 6,
            2 => 13,
            3 => 13,
            4 => 15,
            5 => 36,
            6 => 25,
            7 => 15,
            8 => 16,
            9 => 16,
            10 => 17,
        ];

        $autoFilter = $transactions->isEmpty() ? null : "A4:J{$lastDataRow}";
        return $this->renderWorksheetXml($rows, $colWidths, $merges, 4, $autoFilter);
    }

    /**
     * Sheet 3: Rekap Iuran Mahasiswa (Per-Student Totals & Paid Period Detail)
     */
    private function buildStudentDuesSummarySheet(
        Collection $students,
        string $periodLabel,
        string $kelasLabel,
        string $tahunAjaran,
        float $duesRate,
        string $exportedAt
    ): string {
        $totalCols = 9;
        $lastCol = $this->colLetter($totalCols);
        $rows = [];
        $merges = [];

        $rows[] = $this->makeMergedBannerRow(1, $totalCols, 'REKAPITULASI SETORAN IURAN MAHASISWA - S1 INFORMATIKA UPS TEGAL', self::S_TITLE, 28);
        $merges[] = "A1:{$lastCol}1";

        $rateFormatted = number_format($duesRate, 0, ',', '.');
        $rows[] = $this->makeMergedBannerRow(2, $totalCols, "Periode: {$periodLabel} (Kelas {$kelasLabel}, TA {$tahunAjaran}) | Tarif: Rp {$rateFormatted}/minggu | Diekspor: {$exportedAt}", self::S_SUBTITLE, 21);
        $merges[] = "A2:{$lastCol}2";

        $rows[] = ['r' => 3, 'ht' => 8, 'cells' => []];

        $headers = [
            'No',
            'NPM',
            'Nama Mahasiswa',
            'Peran',
            'Status',
            'Minggu Lunas',
            'Rincian Periode Lunas',
            'Total Setoran (Rp)',
            'Tarif/Mgg (Rp)',
        ];
        $hCells = [];
        foreach ($headers as $idx => $label) {
            $hCells[] = $this->strCell($idx + 1, 4, $label, self::S_TH);
        }
        $rows[] = ['r' => 4, 'ht' => 26, 'cells' => $hCells];

        $startRow = 5;
        $r = $startRow;
        $no = 1;
        $totalWeeks = 0;
        $totalNominal = 0.0;

        foreach ($students as $st) {
            $isZebra = ($no % 2) === 0;
            $sortedDues = $st->duesPayments->sortBy(function ($dp) {
                $w = (int) ($dp->week_number ?? $dp->week ?? 0);
                return sprintf('%04d-%02d-%d', (int) $dp->year, (int) $dp->month, $w);
            });

            $periodLabels = [];
            foreach ($sortedDues as $dp) {
                $mShort = self::MONTH_SHORT[(int) $dp->month] ?? (string) $dp->month;
                $yShort = substr((string) $dp->year, -2);
                $w = (int) ($dp->week_number ?? $dp->week ?? 0);
                $periodLabels[] = "{$mShort} {$yShort} M{$w}";
            }

            $weeksCount = count($periodLabels);
            $nominal = $weeksCount * $duesRate;
            $totalWeeks += $weeksCount;
            $totalNominal += $nominal;

            $rows[] = [
                'r' => $r,
                'ht' => 21,
                'cells' => [
                    $this->numCell(1, $r, $no, $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->strCell(2, $r, (string) ($st->npm ?: '-'), $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->strCell(3, $r, (string) $st->name, $isZebra ? self::S_CELL_ZEBRA_LEFT : self::S_CELL_LEFT),
                    $this->strCell(4, $r, strtoupper((string) $st->role), $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->strCell(5, $r, (string) ($st->status_akademik ?: 'Aktif'), $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->numCell(6, $r, $weeksCount, $isZebra ? self::S_CELL_ZEBRA_CENTER : self::S_CELL_CENTER),
                    $this->strCell(7, $r, empty($periodLabels) ? 'Belum ada setoran' : implode(', ', $periodLabels), $isZebra ? self::S_CELL_ZEBRA_LEFT : self::S_CELL_LEFT),
                    $this->formulaCell(8, $r, "F{$r}*I{$r}", $nominal, $nominal > 0 ? ($isZebra ? self::S_RP_IN_ZEBRA : self::S_RP_IN) : ($isZebra ? self::S_RP_ZEBRA : self::S_RP)),
                    $this->numCell(9, $r, $duesRate, $isZebra ? self::S_RP_ZEBRA : self::S_RP),
                ],
            ];
            $no++;
            $r++;
        }

        if ($students->isEmpty()) {
            $merges[] = "A{$r}:I{$r}";
            $emptyCells = [$this->strCell(1, $r, 'Belum ada data mahasiswa terdaftar.', self::S_CELL_CENTER)];
            for ($c = 2; $c <= 9; $c++) {
                $emptyCells[] = $this->emptyCell($c, $r, self::S_CELL_CENTER);
            }
            $rows[] = ['r' => $r, 'ht' => 21, 'cells' => $emptyCells];
            $r++;
        }

        $lastDataRow = max($startRow, $r - 1);
        $totalRow = $r;
        $merges[] = "A{$totalRow}:E{$totalRow}";
        $tCells = [$this->strCell(1, $totalRow, 'TOTAL KESELURUHAN IURAN MAHASISWA', self::S_GRAND_LABEL)];
        for ($c = 2; $c <= 5; $c++) {
            $tCells[] = $this->emptyCell($c, $totalRow, self::S_GRAND_LABEL);
        }
        $tCells[] = $this->formulaCell(6, $totalRow, $students->isEmpty() ? '0' : "SUM(F{$startRow}:F{$lastDataRow})", $totalWeeks, self::S_TOTAL_CENTER);
        $tCells[] = $this->strCell(7, $totalRow, $students->count() . ' Mahasiswa', self::S_GRAND_LABEL);
        $tCells[] = $this->formulaCell(8, $totalRow, $students->isEmpty() ? '0' : "SUM(H{$startRow}:H{$lastDataRow})", $totalNominal, self::S_GRAND_RP);
        $tCells[] = $this->numCell(9, $totalRow, $duesRate, self::S_TOTAL_RP);
        $rows[] = ['r' => $totalRow, 'ht' => 24, 'cells' => $tCells];

        $colWidths = [
            1 => 6,
            2 => 15,
            3 => 28,
            4 => 13,
            5 => 12,
            6 => 13,
            7 => 44,
            8 => 18,
            9 => 15,
        ];

        $autoFilter = $students->isEmpty() ? null : "A4:I{$lastDataRow}";
        return $this->renderWorksheetXml($rows, $colWidths, $merges, 4, $autoFilter);
    }

    private function makeMergedBannerRow(int $rowNum, int $colCount, string $text, int $style, int $height): array
    {
        $cells = [$this->strCell(1, $rowNum, $text, $style)];
        for ($c = 2; $c <= $colCount; $c++) {
            $cells[] = $this->emptyCell($c, $rowNum, $style);
        }
        return ['r' => $rowNum, 'ht' => $height, 'cells' => $cells];
    }

    private function strCell(int $col, int $row, string $value, int $style): array
    {
        return [
            'ref' => $this->colLetter($col) . $row,
            'type' => 's',
            'val' => $this->internSharedString($value),
            'style' => $style,
        ];
    }

    private function numCell(int $col, int $row, $value, int $style): array
    {
        return [
            'ref' => $this->colLetter($col) . $row,
            'type' => 'n',
            'val' => is_int($value) ? (string) $value : (string) round((float) $value, 2),
            'style' => $style,
        ];
    }

    private function formulaCell(int $col, int $row, string $formula, $cachedValue, int $style): array
    {
        return [
            'ref' => $this->colLetter($col) . $row,
            'type' => 'f',
            'formula' => $formula,
            'val' => is_int($cachedValue) ? (string) $cachedValue : (string) round((float) $cachedValue, 2),
            'style' => $style,
        ];
    }

    private function emptyCell(int $col, int $row, int $style): array
    {
        return [
            'ref' => $this->colLetter($col) . $row,
            'type' => 'e',
            'style' => $style,
        ];
    }

    private function internSharedString(string $text): int
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
        $clean = (string) $clean;
        if (!isset($this->sharedStringMap[$clean])) {
            $this->sharedStringMap[$clean] = count($this->sharedStrings);
            $this->sharedStrings[] = $clean;
        }
        return $this->sharedStringMap[$clean];
    }

    private function colLetter(int $colIndex): string
    {
        $letter = '';
        while ($colIndex > 0) {
            $rem = ($colIndex - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $colIndex = (int) floor(($colIndex - 1) / 26);
        }
        return $letter;
    }

    private function escapeXml(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value);
        return htmlspecialchars((string) $clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function renderWorksheetXml(
        array $rows,
        array $colWidths,
        array $merges,
        int $freezeRows = 0,
        ?string $autoFilterRef = null
    ): string {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>';

        $xml .= '<sheetViews><sheetView workbookViewId="0">';
        if ($freezeRows > 0) {
            $topLeft = 'A' . ($freezeRows + 1);
            $xml .= '<pane ySplit="' . $freezeRows . '" topLeftCell="' . $topLeft . '" activePane="bottomLeft" state="frozen"/>';
        }
        $xml .= '</sheetView></sheetViews>';

        $xml .= '<sheetFormatPr defaultRowHeight="20"/>';

        if (!empty($colWidths)) {
            ksort($colWidths);
            $xml .= '<cols>';
            foreach ($colWidths as $colIdx => $width) {
                $xml .= '<col min="' . $colIdx . '" max="' . $colIdx . '" width="' . $width . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach ($rows as $row) {
            $rNum = (int) $row['r'];
            $ht = isset($row['ht']) ? (float) $row['ht'] : 20;
            $xml .= '<row r="' . $rNum . '" ht="' . $ht . '" customHeight="1">';
            foreach ($row['cells'] as $cell) {
                $ref = $cell['ref'];
                $s = (int) $cell['style'];
                if ($cell['type'] === 's') {
                    $xml .= '<c r="' . $ref . '" s="' . $s . '" t="s"><v>' . $cell['val'] . '</v></c>';
                } elseif ($cell['type'] === 'n') {
                    $xml .= '<c r="' . $ref . '" s="' . $s . '"><v>' . $cell['val'] . '</v></c>';
                } elseif ($cell['type'] === 'f') {
                    $xml .= '<c r="' . $ref . '" s="' . $s . '"><f>' . $this->escapeXml($cell['formula']) . '</f><v>' . $cell['val'] . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '" s="' . $s . '"/>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        if ($autoFilterRef !== null) {
            $xml .= '<autoFilter ref="' . $autoFilterRef . '"/>';
        }

        if (!empty($merges)) {
            $xml .= '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $ref) {
                $xml .= '<mergeCell ref="' . $ref . '"/>';
            }
            $xml .= '</mergeCells>';
        }

        $xml .= '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>';
        $xml .= '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>';
        $xml .= '</worksheet>';

        return $xml;
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1">'
            . '<numFmt numFmtId="164" formatCode="&quot;Rp &quot;#,##0;-&quot;Rp &quot;#,##0;&quot;-&quot;"/>'
            . '</numFmts>'
            // Fonts: 0=default, 1=title14W, 2=sub10B, 3=sec10.5B, 4=secRed, 5=th10W, 6=paidGreen, 7=muted, 8=boldDark, 9=grandBlue, 10=cardLbl, 11=cardIn, 12=cardOut, 13=cardDues, 14=cardSaldo, 15=typeIn, 16=typeOut, 17=noteItalic
            . '<fonts count="19">'
            . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF334155"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10.5"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10.5"/><color rgb="FF9F1239"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF166534"/><name val="Calibri"/></font>'
            . '<font><sz val="10"/><color rgb="FF94A3B8"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10.5"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="9"/><color rgb="FF475569"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="12"/><color rgb="FF166534"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="12"/><color rgb="FF9F1239"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="12"/><color rgb="FF1D4ED8"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="12"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="9.5"/><color rgb="FF166534"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="9.5"/><color rgb="FF9F1239"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="9"/><color rgb="FF64748B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF9F1239"/><name val="Calibri"/></font>'
            . '</fonts>'
            // Fills: 0=none, 1=gray125 (REQUIRED BY OOXML), 2=navy0F172A, 3=slateF1F5F9, 4=skyDBEAFE, 5=roseFFE4E6, 6=navy1E293B, 7=white, 8=zebraF8FAFC, 9=greenDCFCE7, 10=totalE2E8F0, 11=cardInECFDF5, 12=cardOutFFF1F2, 13=cardDuesEFF6FF
            . '<fills count="14">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFE4E6"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFECFDF5"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF1F2"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill>'
            . '</fills>'
            // Borders: 0=none, 1=thin all #CBD5E1, 2=total (top thin #64748B, bottom medium #0F172A, sides thin #CBD5E1), 3=subtitle bottom thin
            . '<borders count="4">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FF64748B"/></top>'
            . '<bottom style="medium"><color rgb="FF0F172A"/></bottom>'
            . '<diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            // cellXfs MUST match constants S_DEFAULT (0) .. S_NOTE (31)
            . '<cellXfs count="32">'
            // 0: S_DEFAULT
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>'
            // 1: S_TITLE
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 2: S_SUBTITLE
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="3" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 3: S_SECTION
            . '<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 4: S_SECTION_RED
            . '<xf numFmtId="0" fontId="4" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 5: S_TH
            . '<xf numFmtId="0" fontId="5" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // 6: S_CELL_LEFT
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 7: S_CELL_CENTER
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 8: S_CELL_ZEBRA_LEFT
            . '<xf numFmtId="0" fontId="0" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 9: S_CELL_ZEBRA_CENTER
            . '<xf numFmtId="0" fontId="0" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 10: S_RP
            . '<xf numFmtId="164" fontId="0" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 11: S_RP_ZEBRA
            . '<xf numFmtId="164" fontId="0" fillId="8" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 12: S_RP_PAID
            . '<xf numFmtId="164" fontId="6" fillId="9" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 13: S_CELL_UNPAID
            . '<xf numFmtId="0" fontId="7" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 14: S_CELL_UNPAID_ZEBRA
            . '<xf numFmtId="0" fontId="7" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 15: S_TOTAL_LABEL
            . '<xf numFmtId="0" fontId="8" fillId="10" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 16: S_TOTAL_CENTER
            . '<xf numFmtId="0" fontId="8" fillId="10" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 17: S_TOTAL_RP
            . '<xf numFmtId="164" fontId="8" fillId="10" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 18: S_GRAND_LABEL
            . '<xf numFmtId="0" fontId="9" fillId="4" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 19: S_GRAND_RP
            . '<xf numFmtId="164" fontId="9" fillId="4" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 20: S_CARD_LABEL
            . '<xf numFmtId="0" fontId="10" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 21: S_CARD_IN
            . '<xf numFmtId="164" fontId="11" fillId="11" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 22: S_CARD_OUT
            . '<xf numFmtId="164" fontId="12" fillId="12" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 23: S_CARD_DUES
            . '<xf numFmtId="164" fontId="13" fillId="13" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 24: S_CARD_SALDO
            . '<xf numFmtId="164" fontId="14" fillId="10" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 25: S_TYPE_IN
            . '<xf numFmtId="0" fontId="15" fillId="9" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 26: S_TYPE_OUT
            . '<xf numFmtId="0" fontId="16" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 27: S_RP_IN
            . '<xf numFmtId="164" fontId="6" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 28: S_RP_OUT
            . '<xf numFmtId="164" fontId="18" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 29: S_RP_IN_ZEBRA
            . '<xf numFmtId="164" fontId="6" fillId="8" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 30: S_RP_OUT_ZEBRA
            . '<xf numFmtId="164" fontId="18" fillId="8" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 31: S_NOTE
            . '<xf numFmtId="0" fontId="17" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function buildSharedStringsXml(): string
    {
        $count = count($this->sharedStrings);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . $count . '" uniqueCount="' . $count . '">';
        foreach ($this->sharedStrings as $str) {
            $xml .= '<si><t xml:space="preserve">' . $this->escapeXml($str) . '</t></si>';
        }
        $xml .= '</sst>';
        return $xml;
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function buildWorkbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="Rekap Kas" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Buku Kas Rinci" sheetId="2" r:id="rId2"/>'
            . '<sheet name="Rekap Iuran" sheetId="3" r:id="rId3"/>'
            . '</sheets>'
            . '</workbook>';
    }

    private function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/>'
            . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId5" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            . '</Relationships>';
    }

    private function buildCorePropsXml(string $periodLabel): string
    {
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $title = $this->escapeXml('Rekapitulasi Kas Kelas - ' . $periodLabel);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/" '
            . 'xmlns:dcterms="http://purl.org/dc/terms/" '
            . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . $title . '</dc:title>'
            . '<dc:creator>Sistem Kas S1 Informatika UPS Tegal</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $nowIso . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $nowIso . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    private function buildAppPropsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
            . '<Application>Sistem Kas S1 Informatika UPS Tegal</Application>'
            . '</Properties>';
    }
}
