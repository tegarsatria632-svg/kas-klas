<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DuesPayment;
use App\Models\KasTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ChatbotDocumentCrudService
{
    public const DRAFT_TTL_SECONDS = 900; // 15 menit
    public const MAX_BATCH_ITEMS = 150;

    /** @var ChatbotFileParserService */
    private $fileParser;

    /** @var SpreadsheetLedgerAnalyzerService */
    private $ledgerAnalyzer;

    public function __construct(
        ChatbotFileParserService $fileParser,
        ?SpreadsheetLedgerAnalyzerService $ledgerAnalyzer = null
    ) {
        $this->fileParser = $fileParser;
        $this->ledgerAnalyzer = $ledgerAnalyzer ?: new SpreadsheetLedgerAnalyzerService();
    }

    /**
     * Build a validated, editable draft from Gemini Vision output.
     */
    public function buildDraftFromVision(
        array $visionData,
        array $ingestedFile,
        User $user,
        string $source,
        string $aiModel = ''
    ): array {
        if (!$this->isRoleAllowed($user->role)) {
            $this->fileParser->deleteQuarantineFile($ingestedFile['temp_path'] ?? null);
            return ['success' => false, 'error' => 'Akses ditolak. Fitur unggah dan pindai dokumen tidak tersedia untuk role Mahasiswa.'];
        }

        $docType = $visionData['document_type'] ?? 'dokumen_tidak_relevan';
        $extracted = is_array($visionData['extracted_data'] ?? null) ? $visionData['extracted_data'] : [];
        $rows = is_array($visionData['rows'] ?? null) ? $visionData['rows'] : [];
        $visionTransactions = is_array($visionData['transactions'] ?? null) ? $visionData['transactions'] : [];

        $draftId = Str::uuid()->toString();
        $duplicateFileLog = $this->findPreviousFileHashMatch(
            $ingestedFile['file_hash'] ?? null,
            $ingestedFile['normalized_hash'] ?? null
        );

        $activeSemester = AcademicService::getActiveSemester();
        $duesRate = AcademicService::getDuesRatePerWeek();
        $currentBalance = $this->getSemesterBalance($activeSemester);

        $payload = null;
        if ($user->role === 'bendahara') {
            if ($docType === 'struk_pengeluaran' || $docType === 'bukti_pemasukan') {
                $payload = $this->prepareSingleTransactionPayload(
                    $docType === 'struk_pengeluaran' ? 'pengeluaran' : 'pemasukan',
                    $extracted,
                    $activeSemester,
                    $currentBalance
                );
            } elseif ($docType === 'bukti_transfer_iuran') {
                $payload = $this->prepareSingleDuesPayload($extracted, $activeSemester, $duesRate);
            } elseif ($docType === 'buku_kas_gabungan') {
                $visionLedger = $this->buildVisionLedgerAnalysis($rows, $visionTransactions, $duesRate);
                if ($visionLedger['has_pivot_dues'] && $visionLedger['has_transactions']) {
                    $payload = $this->prepareCombinedKasPayload($visionLedger, $activeSemester, $duesRate, $currentBalance);
                } elseif ($visionLedger['has_pivot_dues']) {
                    $payload = $this->preparePivotDuesPayload($visionLedger['dues_block'], $activeSemester, $duesRate);
                } elseif ($visionLedger['has_transactions']) {
                    $payload = $this->prepareBatchTransactionPayload($visionLedger['transactions'], $activeSemester, $currentBalance);
                }
                if ($payload !== null && !empty($visionLedger['notes'])) {
                    $payload['warnings'] = array_merge($payload['warnings'] ?? [], $visionLedger['notes']);
                }
            } elseif ($docType === 'daftar_iuran') {
                if ($this->visionRowsUseDateMatrix($rows)) {
                    $visionLedger = $this->buildVisionLedgerAnalysis($rows, [], $duesRate);
                    if ($visionLedger['has_pivot_dues']) {
                        $payload = $this->preparePivotDuesPayload($visionLedger['dues_block'], $activeSemester, $duesRate);
                        if (!empty($visionLedger['notes'])) {
                            $payload['warnings'] = array_merge($payload['warnings'] ?? [], $visionLedger['notes']);
                        }
                    }
                }
                if ($payload === null) {
                    $payload = $this->prepareBatchDuesPayload($rows, $extracted, $activeSemester, $duesRate);
                }
            } elseif ($docType === 'daftar_transaksi') {
                $txInput = !empty($visionTransactions) ? $visionTransactions : $rows;
                $payload = $this->prepareBatchTransactionPayload($txInput, $activeSemester, $currentBalance);
            }
        } elseif (in_array($user->role, ['admin', 'ketua'], true) && $docType === 'daftar_mahasiswa') {
            $payload = $this->prepareBatchUsersPayload($rows, $activeSemester);
        }

        if ($payload === null) {
            $this->fileParser->deleteQuarantineFile($ingestedFile['temp_path'] ?? null);
            return [
                'success' => false,
                'error' => 'Jenis dokumen yang terbaca tidak sesuai dengan wewenang role Anda.',
            ];
        }

        $warnings = is_array($visionData['warning_notes'] ?? null) ? $visionData['warning_notes'] : [];
        if ($duplicateFileLog) {
            array_unshift(
                $warnings,
                'Berkas atau foto yang identik pernah dikonfirmasi sebelumnya pada '
                . $duplicateFileLog->created_at->format('d/m/Y H:i')
                . '. Pastikan tidak mencatat transaksi ganda.'
            );
        }
        if (!empty($payload['warnings'])) {
            $warnings = array_merge($warnings, $payload['warnings']);
        }

        $confidence = $visionData['confidence'] ?? 'medium';
        if (!empty($payload['force_confidence_cap']) && $confidence === 'high') {
            $confidence = $payload['force_confidence_cap'];
        }

        $validationChecks = is_array($visionData['validation_checks'] ?? null)
            ? $visionData['validation_checks']
            : [];
        if (isset($payload['server_math_consistent']) && is_bool($payload['server_math_consistent'])) {
            $validationChecks['math_consistent'] = $payload['server_math_consistent'];
        }

        $draft = [
            'draft_id' => $draftId,
            'user_id' => $user->id,
            'user_role' => $user->role,
            'source' => $source,
            'ai_model' => $aiModel,
            'verification_passes' => (int) ($visionData['verification_passes'] ?? 1),
            'validation_checks' => $validationChecks,
            'kind' => $payload['kind'],
            'title' => $payload['title'],
            'document_type' => $docType,
            'confidence' => $confidence,
            'summary' => $visionData['summary'] ?: $payload['title'],
            'original_name' => $ingestedFile['original_name'] ?? 'dokumen',
            'temp_path' => $ingestedFile['temp_path'] ?? null,
            'mime' => $ingestedFile['mime'] ?? 'image/jpeg',
            'is_image' => !empty($ingestedFile['is_image']),
            'file_hash' => $ingestedFile['file_hash'] ?? null,
            'normalized_hash' => $ingestedFile['normalized_hash'] ?? null,
            'duplicate_file' => (bool) $duplicateFileLog,
            'warnings' => array_values(array_unique(array_filter($warnings))),
            'lens_highlights' => is_array($visionData['lens_highlights'] ?? null) ? $visionData['lens_highlights'] : [],
            'semester' => $activeSemester,
            'dues_rate' => $duesRate,
            'current_balance' => $currentBalance,
            'data' => $payload['data'],
            'rows' => $payload['rows'] ?? [],
            'dues_rows' => $payload['dues_rows'] ?? [],
            'tx_rows' => $payload['tx_rows'] ?? [],
            'stats' => $payload['stats'] ?? null,
            'students_options' => $payload['students_options'] ?? [],
            'created_at' => time(),
            'expires_at' => time() + self::DRAFT_TTL_SECONDS,
        ];

        $this->storeDraft($draft);

        return [
            'success' => true,
            'draft' => $this->formatClientDraft($draft),
        ];
    }

    /**
     * Build a validated batch draft from a parsed CSV/XLSX spreadsheet.
     */
    public function buildDraftFromSpreadsheet(
        array $ingestedFile,
        User $user,
        GeminiVisionService $gemini
    ): array {
        if (!$this->isRoleAllowed($user->role)) {
            return ['success' => false, 'error' => 'Akses ditolak. Role Mahasiswa tidak memiliki akses unggah berkas.'];
        }

        $headers = $ingestedFile['headers'] ?? [];
        $rawRows = $ingestedFile['rows'] ?? [];
        $rawGrid = !empty($ingestedFile['raw_grid']) && is_array($ingestedFile['raw_grid'])
            ? $ingestedFile['raw_grid']
            : array_merge([$headers], $rawRows);
        $activeSemester = AcademicService::getActiveSemester();
        $duesRate = AcademicService::getDuesRatePerWeek();
        $currentBalance = $this->getSemesterBalance($activeSemester);

        $warnings = [];
        if (!empty($ingestedFile['truncated'])) {
            $warnings[] = 'Berkas memiliki ' . (int) ($ingestedFile['total_rows'] ?? 0)
                . ' baris. Demi keamanan transaksi, hanya ' . self::MAX_BATCH_ITEMS . ' baris pertama yang diproses per unggahan.';
        }

        $duplicateFileLog = $this->findPreviousFileHashMatch($ingestedFile['file_hash'] ?? null, null);
        if ($duplicateFileLog) {
            $warnings[] = 'Berkas spreadsheet yang sama persis pernah diimpor pada '
                . $duplicateFileLog->created_at->format('d/m/Y H:i')
                . '. Periksa pratinjau baris agar tidak terjadi duplikasi.';
        }

        // First try structured multi-table / date-column pivot analyzer for real-world class spreadsheets.
        $ledgerAnalysis = $this->ledgerAnalyzer->analyze($rawGrid, $duesRate);
        $aiModel = 'deterministic-php';
        $payload = null;
        $docType = 'unknown';
        $summaryText = 'Berhasil membaca ' . count($rawRows) . ' baris dari ' . ($ingestedFile['original_name'] ?? 'spreadsheet') . '.';

        if ($user->role === 'bendahara') {
            if ($ledgerAnalysis['has_pivot_dues'] && $ledgerAnalysis['has_transactions']) {
                $payload = $this->prepareCombinedKasPayload($ledgerAnalysis, $activeSemester, $duesRate, $currentBalance);
                $docType = 'buku_kas_gabungan';
                $duesBlock = $ledgerAnalysis['dues_block'];
                $studentCount = count($duesBlock['students']);
                $dateColCount = count($duesBlock['date_columns']);
                $txCount = count($ledgerAnalysis['transactions']);
                $summaryText = "Berhasil membaca Buku Kas gabungan dari " . ($ingestedFile['original_name'] ?? 'spreadsheet')
                    . ": {$studentCount} mahasiswa ({$dateColCount} kolom tanggal iuran, total matriks Rp "
                    . number_format((int) ($duesBlock['matrix_total_amount'] ?? 0), 0, ',', '.')
                    . ") dan {$txCount} baris mutasi kas.";
            } elseif ($ledgerAnalysis['has_pivot_dues']) {
                $payload = $this->preparePivotDuesPayload($ledgerAnalysis['dues_block'], $activeSemester, $duesRate);
                $docType = 'daftar_iuran';
                $duesBlock = $ledgerAnalysis['dues_block'];
                $summaryText = 'Berhasil membaca matriks iuran ' . count($duesBlock['students'])
                    . ' mahasiswa (' . count($duesBlock['date_columns']) . ' kolom tanggal, total Rp '
                    . number_format((int) ($duesBlock['matrix_total_amount'] ?? 0), 0, ',', '.')
                    . ') dari ' . ($ingestedFile['original_name'] ?? 'spreadsheet') . '.';
            } elseif ($ledgerAnalysis['has_transactions']) {
                $payload = $this->prepareBatchTransactionPayload($ledgerAnalysis['transactions'], $activeSemester, $currentBalance);
                $docType = 'daftar_transaksi';
                $summaryText = 'Berhasil membaca ' . count($ledgerAnalysis['transactions'])
                    . ' baris mutasi kas dari ' . ($ingestedFile['original_name'] ?? 'spreadsheet') . '.';
            }

            if ($payload !== null && !empty($ledgerAnalysis['notes'])) {
                $warnings = array_merge($warnings, $ledgerAnalysis['notes']);
            }
        }

        if ($payload === null) {
            $map = $this->detectSpreadsheetColumnsDeterministic($headers, $user->role);

            if ($map['needs_ai']) {
                $aiMap = $gemini->inferSpreadsheetColumnMap($headers, array_slice($rawRows, 0, 3), $user->role);
                if (is_array($aiMap)) {
                    if (!empty($aiMap['prompt_injection_detected'])) {
                        AuditLog::record(
                            'chatbot_prompt_injection_blocked',
                            'Spreadsheet diblokir karena terdeteksi indikasi prompt injection saat pemetaan kolom.',
                            $user,
                            'chatbot_file',
                            ['original_name' => $ingestedFile['original_name'] ?? 'spreadsheet', 'file_hash' => $ingestedFile['file_hash'] ?? null]
                        );

                        return [
                            'success' => false,
                            'error' => 'Berkas ditolak oleh sistem keamanan karena mengandung pola instruksi tidak sah (indikasi prompt injection).',
                        ];
                    }

                    $map = $this->mergeAiColumnMap($map, $aiMap, $user->role);
                    $aiModel = 'column-mapper';
                }
            }

            $docType = $map['kind'];
            if ($user->role === 'bendahara') {
                if ($map['kind'] === 'daftar_iuran') {
                    $structuredRows = $this->mapSpreadsheetToDuesRows($rawRows, $map['columns']);
                    $payload = $this->prepareBatchDuesPayload($structuredRows, [], $activeSemester, $duesRate);
                } elseif ($map['kind'] === 'daftar_transaksi') {
                    $structuredRows = $this->mapSpreadsheetToTransactionRows($rawRows, $map['columns']);
                    $payload = $this->prepareBatchTransactionPayload($structuredRows, $activeSemester, $currentBalance);
                } else {
                    return [
                        'success' => false,
                        'error' => 'Kolom spreadsheet tidak dikenali sebagai daftar iuran (Nama/NPM + kolom tanggal/minggu/nominal) atau daftar transaksi kas (Tanggal, Keterangan, Masuk/Keluar atau Jenis/Nominal).',
                    ];
                }
            } else {
                if ($map['kind'] !== 'daftar_mahasiswa') {
                    if ($ledgerAnalysis['has_pivot_dues'] || $ledgerAnalysis['has_transactions']) {
                        return [
                            'success' => false,
                            'error' => 'Berkas ini terdeteksi sebagai Buku Kas / Matriks Iuran (memuat kolom Nama dan data kas tanpa kolom NPM). Silakan unggah melalui akun Bendahara untuk mencatat kas/iuran, atau tambahkan kolom NPM jika ingin mendaftarkan akun mahasiswa.',
                        ];
                    }
                    return [
                        'success' => false,
                        'error' => 'Kolom spreadsheet untuk Admin/Ketua harus memuat minimal kolom Nama dan NPM mahasiswa.',
                    ];
                }
                $structuredRows = $this->mapSpreadsheetToUserRows($rawRows, $map['columns'], $activeSemester);
                $payload = $this->prepareBatchUsersPayload($structuredRows, $activeSemester);
            }
        }

        if (!empty($payload['warnings'])) {
            $warnings = array_merge($warnings, $payload['warnings']);
        }

        $draftId = Str::uuid()->toString();
        $draft = [
            'draft_id' => $draftId,
            'user_id' => $user->id,
            'user_role' => $user->role,
            'source' => 'chatbot_file',
            'ai_model' => $aiModel,
            'kind' => $payload['kind'],
            'title' => $payload['title'] . ' (' . strtoupper((string) ($ingestedFile['format'] ?? 'CSV')) . ')',
            'document_type' => $docType,
            'confidence' => 'high',
            'summary' => $summaryText,
            'original_name' => $ingestedFile['original_name'] ?? 'spreadsheet',
            'temp_path' => null,
            'is_image' => false,
            'file_hash' => $ingestedFile['file_hash'] ?? null,
            'normalized_hash' => null,
            'duplicate_file' => (bool) $duplicateFileLog,
            'warnings' => array_values(array_unique(array_filter($warnings))),
            'lens_highlights' => [],
            'semester' => $activeSemester,
            'dues_rate' => $duesRate,
            'current_balance' => $currentBalance,
            'data' => $payload['data'],
            'rows' => $payload['rows'] ?? [],
            'dues_rows' => $payload['dues_rows'] ?? [],
            'tx_rows' => $payload['tx_rows'] ?? [],
            'stats' => $payload['stats'] ?? null,
            'students_options' => $payload['students_options'] ?? [],
            'created_at' => time(),
            'expires_at' => time() + self::DRAFT_TTL_SECONDS,
        ];

        $this->storeDraft($draft);

        return [
            'success' => true,
            'draft' => $this->formatClientDraft($draft),
        ];
    }

    /**
     * Retrieve a draft strictly scoped to its authenticated owner.
     */
    public function getOwnedDraft(string $draftId, User $user): ?array
    {
        if (!$this->isValidUuid($draftId)) {
            return null;
        }

        $draft = Cache::get($this->draftCacheKey($draftId));
        if (!is_array($draft)) {
            return null;
        }

        if ((int) ($draft['user_id'] ?? 0) !== (int) $user->id) {
            return null;
        }

        $liveRole = app(ChatbotSecurityGuardService::class)->resolveLiveRole($user);
        if (($draft['user_role'] ?? '') !== $liveRole) {
            return null;
        }

        return $draft;
    }

    /**
     * Confirm and atomically execute a previously validated draft (single-use idempotent).
     */
    public function confirmDraft(string $draftId, User $user, array $overrides = []): array
    {
        $liveRole = app(ChatbotSecurityGuardService::class)->resolveLiveRole($user);
        if (!$this->isRoleAllowed($liveRole) || !$this->isValidUuid($draftId)) {
            return ['success' => false, 'status' => 403, 'error' => 'Permintaan konfirmasi draft tidak valid atau tidak diizinkan.'];
        }

        $lock = Cache::lock('chatbot_doc_confirm_' . $draftId, 10);
        if (!$lock->get()) {
            return ['success' => false, 'status' => 409, 'error' => 'Draft sedang diproses. Mohon tunggu sebentar.'];
        }

        try {
            $draft = $this->getOwnedDraft($draftId, $user);
            if (!$draft) {
                return [
                    'success' => false,
                    'status' => 404,
                    'error' => 'Draft tidak ditemukan, sudah dieksekusi, atau telah kedaluwarsa (batas 15 menit). Silakan unggah ulang.',
                ];
            }

            $kind = (string) ($draft['kind'] ?? '');
            if (!$this->isKindAllowedForRole($kind, $liveRole)) {
                $this->forgetDraft($draft);
                return ['success' => false, 'status' => 403, 'error' => 'Aksi pada draft tidak sesuai wewenang role Anda.'];
            }

            switch ($kind) {
                case 'single_transaction':
                    $result = $this->executeSingleTransactionDraft($draft, $user, $overrides);
                    break;
                case 'single_dues':
                    $result = $this->executeSingleDuesDraft($draft, $user, $overrides);
                    break;
                case 'batch_dues':
                    $result = $this->executeBatchDuesDraft($draft, $user, $overrides);
                    break;
                case 'batch_transactions':
                    $result = $this->executeBatchTransactionsDraft($draft, $user, $overrides);
                    break;
                case 'batch_combined_kas':
                    $result = $this->executeBatchCombinedKasDraft($draft, $user, $overrides);
                    break;
                case 'batch_users':
                    $result = $this->executeBatchUsersDraft($draft, $user, $overrides);
                    break;
                default:
                    $result = ['success' => false, 'status' => 422, 'error' => 'Tipe draft tidak dikenali.'];
            }

            if (!empty($result['success'])) {
                Cache::forget($this->draftCacheKey($draftId));
                if (!empty($draft['temp_path']) && empty($result['promoted_image'])) {
                    $this->fileParser->deleteQuarantineFile($draft['temp_path']);
                }
            }

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * Cancel an active draft and remove its quarantined staging file.
     */
    public function cancelDraft(string $draftId, User $user): array
    {
        $draft = $this->getOwnedDraft($draftId, $user);
        if (!$draft) {
            return ['success' => true, 'reply' => 'Draft sudah dibatalkan atau kedaluwarsa. Tidak ada perubahan data.'];
        }

        $this->forgetDraft($draft);
        return ['success' => true, 'reply' => 'Draft berhasil dibatalkan dan berkas sementara telah dihapus. Tidak ada perubahan data.'];
    }

    private function executeSingleTransactionDraft(array $draft, User $user, array $overrides): array
    {
        $activeSemester = AcademicService::getActiveSemester();
        $data = $draft['data'] ?? [];

        $type = isset($overrides['type']) && in_array($overrides['type'], ['pemasukan', 'pengeluaran'], true)
            ? $overrides['type']
            : ($data['type'] ?? 'pengeluaran');

        $amount = isset($overrides['amount'])
            ? $this->parseAmount($overrides['amount'])
            : (float) ($data['amount'] ?? 0);

        $date = isset($overrides['date']) && trim((string) $overrides['date']) !== ''
            ? $this->parseDateString((string) $overrides['date'])
            : ($data['date'] ?? date('Y-m-d'));

        $description = isset($overrides['description'])
            ? trim((string) $overrides['description'])
            : trim((string) ($data['description'] ?? ''));

        if ($amount < 500 || $amount > 100000000) {
            return ['success' => false, 'status' => 422, 'error' => 'Nominal transaksi harus antara Rp 500 hingga Rp 100.000.000.'];
        }

        if (!$date || !$this->isDateWithinAllowedRange($date)) {
            return ['success' => false, 'status' => 422, 'error' => 'Tanggal transaksi tidak valid (harus rentang tahun 2024 sampai 2028).'];
        }

        if ($description === '' || mb_strlen($description) > 220) {
            return ['success' => false, 'status' => 422, 'error' => 'Keterangan transaksi wajib diisi (maksimal 220 karakter).'];
        }

        if ($type === 'pengeluaran') {
            $balance = $this->getSemesterBalance($activeSemester);
            if ($amount > $balance) {
                return [
                    'success' => false,
                    'status' => 422,
                    'error' => 'Pengeluaran Rp ' . number_format($amount, 0, ',', '.')
                        . ' melebihi saldo aktif ' . $activeSemester
                        . ' (Rp ' . number_format($balance, 0, ',', '.') . '). Saldo tidak boleh minus.',
                ];
            }
        }

        $prefix = $draft['source'] === 'chatbot_lens' ? '[Via Pemindai Kamera] ' : '[Via Unggah Dokumen] ';
        $finalDescription = substr($prefix . $description, 0, 255);

        $duplicate = KasTransaction::where('semester', $activeSemester)
            ->where('type', $type)
            ->where('amount', $amount)
            ->whereDate('date', $date)
            ->whereRaw('LOWER(TRIM(description)) = ?', [strtolower(trim($finalDescription))])
            ->first();

        if ($duplicate) {
            return [
                'success' => false,
                'status' => 422,
                'error' => "Transaksi serupa sudah tercatat pada {$date} sebesar Rp " . number_format($amount, 0, ',', '.') . " (ID #{$duplicate->id}). Ubah keterangan jika memang transaksi berbeda.",
            ];
        }

        $promotedPath = null;
        $transaction = null;

        DB::transaction(function () use (
            &$transaction,
            &$promotedPath,
            $user,
            $type,
            $amount,
            $date,
            $finalDescription,
            $activeSemester,
            $draft
        ) {
            if (!empty($draft['is_image']) && !empty($draft['temp_path'])) {
                $promotedPath = $this->fileParser->promoteImageToPublicNotes($draft['temp_path']);
            }

            $transaction = KasTransaction::create([
                'user_id' => $user->id,
                'type' => $type,
                'amount' => $amount,
                'date' => $date,
                'description' => $finalDescription,
                'semester' => $activeSemester,
                'tahun_ajaran' => AcademicService::getTahunAjaran($activeSemester),
                'proof_image' => $promotedPath,
            ]);
        });

        AuditLog::record(
            'catat_transaksi',
            "Mencatat {$type} sebesar Rp " . number_format($amount, 0, ',', '.') . " ({$finalDescription}) dari verifikasi dokumen",
            $user,
            $draft['source'],
            [
                'transaction_id' => $transaction->id,
                'type' => $type,
                'amount' => $amount,
                'date' => $date,
                'semester' => $activeSemester,
                'proof_image' => $promotedPath,
                'file_hash' => $draft['file_hash'],
                'normalized_hash' => $draft['normalized_hash'],
                'original_name' => $draft['original_name'],
                'ai_model' => $draft['ai_model'],
            ]
        );

        $newSaldo = $this->getSemesterBalance($activeSemester);
        $label = $type === 'pemasukan' ? 'Pemasukan' : 'Pengeluaran';
        $proofNote = $promotedPath ? "\n- Bukti Nota: Tersimpan resmi di arsip dan buku kas" : '';

        return [
            'success' => true,
            'action_executed' => true,
            'promoted_image' => (bool) $promotedPath,
            'created_count' => 1,
            'reply' => "Transaksi berhasil disimpan oleh Bendahara ({$user->name}).\n"
                . "- ID Transaksi: **#{$transaction->id}** ({$label})\n"
                . "- Nominal: **Rp " . number_format($amount, 0, ',', '.') . "**\n"
                . "- Tanggal: {$date}\n"
                . "- Keterangan: {$description}{$proofNote}\n"
                . "- Saldo Kas Aktif ({$activeSemester}): **Rp " . number_format($newSaldo, 0, ',', '.') . "**",
        ];
    }

    private function executeSingleDuesDraft(array $draft, User $user, array $overrides): array
    {
        $activeSemester = AcademicService::getActiveSemester();
        $data = $draft['data'] ?? [];
        $rate = AcademicService::getDuesRatePerWeek();

        $studentId = isset($overrides['student_id']) ? (int) $overrides['student_id'] : (int) ($data['student_id'] ?? 0);
        $student = $studentId > 0 ? User::find($studentId) : null;
        if (!$student) {
            return ['success' => false, 'status' => 422, 'error' => 'Pilih mahasiswa yang sah terlebih dahulu sebelum menyimpan iuran.'];
        }

        $month = isset($overrides['month']) ? (int) $overrides['month'] : (int) ($data['month'] ?? now()->month);
        $year = isset($overrides['year']) ? (int) $overrides['year'] : (int) ($data['year'] ?? now()->year);
        if ($month < 1 || $month > 12 || $year < AcademicService::TAHUN_AWAL || $year > AcademicService::TAHUN_AKHIR) {
            return ['success' => false, 'status' => 422, 'error' => 'Bulan atau tahun periode iuran tidak valid.'];
        }

        $rawWeeks = isset($overrides['weeks']) ? $overrides['weeks'] : ($data['weeks'] ?? []);
        $requestedWeeks = $this->normalizeWeeksInput($rawWeeks);
        if (empty($requestedWeeks)) {
            return ['success' => false, 'status' => 422, 'error' => 'Pilih minimal 1 minggu iuran (Minggu 1 sampai 4).'];
        }

        $alreadyPaid = $this->getPaidWeeksForStudent($student->id, $activeSemester, $month, $year);
        $weeksToPay = array_values(array_diff($requestedWeeks, $alreadyPaid));
        sort($weeksToPay);

        if (empty($weeksToPay)) {
            return [
                'success' => false,
                'status' => 422,
                'error' => "Minggu yang dipilih untuk {$student->name} sudah berstatus Lunas pada bulan ini.",
            ];
        }

        $amount = count($weeksToPay) * $rate;
        $date = isset($overrides['date']) && trim((string) $overrides['date']) !== ''
            ? $this->parseDateString((string) $overrides['date'])
            : ($data['date'] ?? date('Y-m-d'));
        if (!$date || !$this->isDateWithinAllowedRange($date)) {
            $date = date('Y-m-d');
        }

        $weeksLabel = implode(', ', array_map(function ($w) {
            return 'Mg ' . $w;
        }, $weeksToPay));
        $prefix = $draft['source'] === 'chatbot_lens' ? '[Via Pemindai Kamera] ' : '[Via Unggah Dokumen] ';
        $description = substr("{$prefix}Iuran Kas: {$student->name} ({$weeksLabel} Bln {$month}/{$year} - {$activeSemester})", 0, 255);

        $promotedPath = null;
        $tx = null;

        DB::transaction(function () use (
            &$tx,
            &$promotedPath,
            $student,
            $amount,
            $date,
            $description,
            $activeSemester,
            $weeksToPay,
            $month,
            $year,
            $draft
        ) {
            if (!empty($draft['is_image']) && !empty($draft['temp_path'])) {
                $promotedPath = $this->fileParser->promoteImageToPublicNotes($draft['temp_path']);
            }

            $tx = KasTransaction::create([
                'user_id' => $student->id,
                'type' => 'pemasukan',
                'amount' => $amount,
                'date' => $date,
                'description' => $description,
                'semester' => $activeSemester,
                'tahun_ajaran' => AcademicService::getTahunAjaran($activeSemester),
                'proof_image' => $promotedPath,
            ]);

            foreach ($weeksToPay as $wk) {
                DuesPayment::updateOrCreate(
                    [
                        'user_id' => $student->id,
                        'week_number' => $wk,
                        'month' => $month,
                        'year' => $year,
                        'semester' => $activeSemester,
                    ],
                    [
                        'kas_transaction_id' => $tx->id,
                        'status' => 'lunas',
                    ]
                );
            }
        });

        $namaBulan = AcademicService::getNamaBulan($month);
        AuditLog::record(
            'bayar_iuran',
            "Mencatat iuran {$student->name} (NPM: {$student->npm}) {$weeksLabel} {$namaBulan} {$year} sebesar Rp " . number_format($amount, 0, ',', '.') . " via verifikasi bukti dokumen",
            $user,
            $draft['source'],
            [
                'transaction_id' => $tx->id,
                'student_id' => $student->id,
                'weeks' => $weeksToPay,
                'amount' => $amount,
                'semester' => $activeSemester,
                'proof_image' => $promotedPath,
                'file_hash' => $draft['file_hash'],
                'normalized_hash' => $draft['normalized_hash'],
                'original_name' => $draft['original_name'],
                'ai_model' => $draft['ai_model'],
            ]
        );

        $newSaldo = $this->getSemesterBalance($activeSemester);
        $proofNote = $promotedPath ? "\n- Bukti Transfer: Tersimpan resmi di arsip dan buku kas" : '';

        return [
            'success' => true,
            'action_executed' => true,
            'promoted_image' => (bool) $promotedPath,
            'created_count' => 1,
            'reply' => "Pembayaran iuran berhasil dicatat oleh Bendahara ({$user->name}).\n"
                . "- ID Transaksi: **#{$tx->id}** | Nominal: **Rp " . number_format($amount, 0, ',', '.') . "**\n"
                . "- Mahasiswa: **{$student->name}** (NPM: {$student->npm})\n"
                . "- Status Lunas: **Minggu ke-" . implode(', ', $weeksToPay) . "** ({$namaBulan} {$year}, {$activeSemester}){$proofNote}\n"
                . "- Saldo Kas Aktif: **Rp " . number_format($newSaldo, 0, ',', '.') . "**",
        ];
    }

    private function executeBatchDuesDraft(array $draft, User $user, array $overrides): array
    {
        $activeSemester = AcademicService::getActiveSemester();
        $rate = AcademicService::getDuesRatePerWeek();
        $rows = is_array($draft['rows'] ?? null) ? $draft['rows'] : [];
        $selectedIndices = $this->resolveSelectedRowIndices($rows, $overrides);
        $studentOverrides = is_array($overrides['student_overrides'] ?? null) ? $overrides['student_overrides'] : [];

        $plans = $this->buildDuesExecutionPlans($rows, $selectedIndices, $studentOverrides, $activeSemester, $rate);

        if (empty($plans)) {
            return ['success' => false, 'status' => 422, 'error' => 'Tidak ada baris iuran valid yang dipilih atau semua minggu sudah lunas.'];
        }

        $promotedPath = null;
        $recorded = [];

        DB::transaction(function () use (&$recorded, &$promotedPath, $plans, $activeSemester, $draft) {
            if (!empty($draft['is_image']) && !empty($draft['temp_path'])) {
                $promotedPath = $this->fileParser->promoteImageToPublicNotes($draft['temp_path']);
            }

            $prefix = $draft['source'] === 'chatbot_lens' ? '[Via Pemindai Kamera] ' : '[Via Unggah Dokumen] ';
            foreach ($plans as $plan) {
                $st = $plan['student'];
                $targetSem = !empty($plan['semester']) && in_array($plan['semester'], AcademicService::SEMESTERS, true)
                    ? $plan['semester']
                    : $activeSemester;
                $weeksLabel = implode(', ', array_map(function ($w) {
                    return 'Mg ' . $w;
                }, $plan['weeks']));
                $desc = substr("{$prefix}Iuran Kas: {$st->name} ({$weeksLabel} Bln {$plan['month']}/{$plan['year']} - {$targetSem})", 0, 255);
                $txDate = !empty($plan['date']) && $this->isDateWithinAllowedRange($plan['date'])
                    ? $plan['date']
                    : Carbon::today()->format('Y-m-d');

                $tx = KasTransaction::create([
                    'user_id' => $st->id,
                    'type' => 'pemasukan',
                    'amount' => $plan['amount'],
                    'date' => $txDate,
                    'description' => $desc,
                    'semester' => $targetSem,
                    'tahun_ajaran' => AcademicService::getTahunAjaran($targetSem),
                    'proof_image' => $promotedPath,
                ]);

                foreach ($plan['weeks'] as $wk) {
                    DuesPayment::updateOrCreate(
                        [
                            'user_id' => $st->id,
                            'week_number' => $wk,
                            'month' => $plan['month'],
                            'year' => $plan['year'],
                            'semester' => $targetSem,
                        ],
                        [
                            'kas_transaction_id' => $tx->id,
                            'status' => 'lunas',
                        ]
                    );
                }

                $recorded[] = [
                    'tx_id' => $tx->id,
                    'student_id' => $st->id,
                    'name' => $st->name,
                    'npm' => $st->npm,
                    'weeks' => $plan['weeks'],
                    'month' => $plan['month'],
                    'year' => $plan['year'],
                    'amount' => $plan['amount'],
                ];
            }
        });

        $totalAmount = 0;
        $uniqueStudents = [];
        $lines = [];
        foreach ($recorded as $rec) {
            $totalAmount += $rec['amount'];
            $uniqueStudents[$rec['student_id']] = true;
            $lines[] = "- **#{$rec['tx_id']}** {$rec['name']} ({$rec['npm']}): Bln {$rec['month']}/{$rec['year']} Minggu "
                . implode(', ', $rec['weeks']) . ' (Rp ' . number_format($rec['amount'], 0, ',', '.') . ')';
        }

        AuditLog::record(
            'bayar_iuran',
            'Impor massal iuran ' . count($uniqueStudents) . ' mahasiswa (' . count($recorded) . ' entri periode) total Rp ' . number_format($totalAmount, 0, ',', '.') . ' dari ' . $draft['original_name'],
            $user,
            $draft['source'],
            [
                'student_count' => count($uniqueStudents),
                'count' => count($recorded),
                'total_amount' => $totalAmount,
                'transaction_ids' => array_column($recorded, 'tx_id'),
                'file_hash' => $draft['file_hash'],
                'normalized_hash' => $draft['normalized_hash'],
                'original_name' => $draft['original_name'],
                'ai_model' => $draft['ai_model'],
            ]
        );

        $newSaldo = $this->getSemesterBalance($activeSemester);
        $previewLines = array_slice($lines, 0, 12);
        if (count($lines) > 12) {
            $previewLines[] = '- ...dan ' . (count($lines) - 12) . ' entri periode lainnya.';
        }

        return [
            'success' => true,
            'action_executed' => true,
            'promoted_image' => (bool) $promotedPath,
            'created_count' => count($recorded),
            'reply' => 'Impor iuran berhasil untuk **' . count($uniqueStudents) . ' mahasiswa** (' . count($recorded) . " catatan periode) oleh Bendahara ({$user->name}).\n"
                . implode("\n", $previewLines) . "\n"
                . '- Total Pemasukan: **Rp ' . number_format($totalAmount, 0, ',', '.') . "**\n"
                . '- Saldo Kas Aktif (' . $activeSemester . '): **Rp ' . number_format($newSaldo, 0, ',', '.') . '**',
        ];
    }

    private function executeBatchCombinedKasDraft(array $draft, User $user, array $overrides): array
    {
        $activeSemester = AcademicService::getActiveSemester();
        $rate = AcademicService::getDuesRatePerWeek();
        $duesRows = is_array($draft['dues_rows'] ?? null) ? $draft['dues_rows'] : [];
        $txRows = is_array($draft['tx_rows'] ?? null) ? $draft['tx_rows'] : [];
        $studentOverrides = is_array($overrides['student_overrides'] ?? null) ? $overrides['student_overrides'] : [];

        $selectedDuesIndices = isset($overrides['selected_dues_indices']) && is_array($overrides['selected_dues_indices'])
            ? $this->resolveSelectedRowIndices($duesRows, ['selected_indices' => $overrides['selected_dues_indices']])
            : array_keys(array_filter($duesRows, function ($r) {
                return ($r['status'] ?? '') === 'ready';
            }));

        $selectedTxIndices = isset($overrides['selected_tx_indices']) && is_array($overrides['selected_tx_indices'])
            ? $this->resolveSelectedRowIndices($txRows, ['selected_indices' => $overrides['selected_tx_indices']])
            : array_keys(array_filter($txRows, function ($r) {
                return ($r['status'] ?? '') === 'ready' && !empty($r['default_checked']);
            }));

        $duesPlans = $this->buildDuesExecutionPlans($duesRows, $selectedDuesIndices, $studentOverrides, $activeSemester, $rate);

        $inflowTxs = [];
        $outflowTxs = [];
        $prefix = $draft['source'] === 'chatbot_lens' ? '[Via Pemindai Kamera] ' : '[Via Unggah Dokumen] ';

        foreach ($selectedTxIndices as $idx) {
            $row = $txRows[$idx] ?? null;
            if (!$row || ($row['status'] ?? '') !== 'ready') {
                continue;
            }
            $type = ($row['type'] ?? '') === 'pemasukan' ? 'pemasukan' : 'pengeluaran';
            $amount = (float) ($row['amount'] ?? 0);
            $date = (string) ($row['date'] ?? date('Y-m-d'));
            if ($amount < 500 || !$this->isDateWithinAllowedRange($date)) {
                continue;
            }
            $itemSem = !empty($row['semester']) && in_array($row['semester'], AcademicService::SEMESTERS, true)
                ? $row['semester']
                : $activeSemester;
            $item = [
                'type' => $type,
                'amount' => $amount,
                'date' => $date,
                'semester' => $itemSem,
                'description' => substr($prefix . trim((string) ($row['description'] ?? 'Transaksi kas')), 0, 255),
                'raw_desc' => (string) ($row['description'] ?? ''),
            ];
            if ($type === 'pemasukan') {
                $inflowTxs[] = $item;
            } else {
                $outflowTxs[] = $item;
            }
        }

        if (empty($duesPlans) && empty($inflowTxs) && empty($outflowTxs)) {
            return [
                'success' => false,
                'status' => 422,
                'error' => 'Tidak ada baris iuran atau transaksi kas valid yang dipilih untuk disimpan.',
            ];
        }

        // Simulate ending balance across class funds applying dues + pemasukan inflows before pengeluaran outflows.
        $simulatedBalance = max(0.0, $this->getAllSemestersBalance());
        foreach ($duesPlans as $p) {
            $simulatedBalance += $p['amount'];
        }
        foreach ($inflowTxs as $inItem) {
            $simulatedBalance += $inItem['amount'];
        }
        foreach ($outflowTxs as $outItem) {
            if ($outItem['amount'] > $simulatedBalance) {
                return [
                    'success' => false,
                    'status' => 422,
                    'error' => "Pengeluaran '{$outItem['raw_desc']}' (Rp " . number_format($outItem['amount'], 0, ',', '.')
                        . ') menyebabkan saldo kas defisit (sisa tersedia Rp ' . number_format($simulatedBalance, 0, ',', '.')
                        . '). Pastikan baris iuran/pemasukan ikut dicentang atau batalkan pengeluaran tersebut.',
                ];
            }
            $simulatedBalance -= $outItem['amount'];
        }

        $promotedPath = null;
        $duesRecorded = [];
        $txCreatedIds = [];
        $totalDuesAmount = 0;
        $totalInTxAmount = 0;
        $totalOutTxAmount = 0;

        DB::transaction(function () use (
            &$promotedPath,
            &$duesRecorded,
            &$txCreatedIds,
            &$totalDuesAmount,
            &$totalInTxAmount,
            &$totalOutTxAmount,
            $duesPlans,
            $inflowTxs,
            $outflowTxs,
            $user,
            $activeSemester,
            $prefix,
            $draft
        ) {
            if (!empty($draft['is_image']) && !empty($draft['temp_path'])) {
                $promotedPath = $this->fileParser->promoteImageToPublicNotes($draft['temp_path']);
            }

            // 1. Record dues payments first so balance reflects all student contributions.
            foreach ($duesPlans as $plan) {
                $st = $plan['student'];
                $targetSem = !empty($plan['semester']) && in_array($plan['semester'], AcademicService::SEMESTERS, true)
                    ? $plan['semester']
                    : $activeSemester;
                $weeksLabel = implode(', ', array_map(function ($w) {
                    return 'Mg ' . $w;
                }, $plan['weeks']));
                $desc = substr("{$prefix}Iuran Kas: {$st->name} ({$weeksLabel} Bln {$plan['month']}/{$plan['year']} - {$targetSem})", 0, 255);
                $txDate = !empty($plan['date']) && $this->isDateWithinAllowedRange($plan['date'])
                    ? $plan['date']
                    : Carbon::today()->format('Y-m-d');

                $tx = KasTransaction::create([
                    'user_id' => $st->id,
                    'type' => 'pemasukan',
                    'amount' => $plan['amount'],
                    'date' => $txDate,
                    'description' => $desc,
                    'semester' => $targetSem,
                    'tahun_ajaran' => AcademicService::getTahunAjaran($targetSem),
                    'proof_image' => $promotedPath,
                ]);

                foreach ($plan['weeks'] as $wk) {
                    DuesPayment::updateOrCreate(
                        [
                            'user_id' => $st->id,
                            'week_number' => $wk,
                            'month' => $plan['month'],
                            'year' => $plan['year'],
                            'semester' => $targetSem,
                        ],
                        [
                            'kas_transaction_id' => $tx->id,
                            'status' => 'lunas',
                        ]
                    );
                }

                $totalDuesAmount += $plan['amount'];
                $duesRecorded[] = [
                    'tx_id' => $tx->id,
                    'student_id' => $st->id,
                    'name' => $st->name,
                    'weeks_count' => count($plan['weeks']),
                    'amount' => $plan['amount'],
                ];
            }

            // 2. Record non-dues pemasukan then pengeluaran.
            foreach (array_merge($inflowTxs, $outflowTxs) as $item) {
                $targetSem = !empty($item['semester']) && in_array($item['semester'], AcademicService::SEMESTERS, true)
                    ? $item['semester']
                    : $activeSemester;
                $tx = KasTransaction::create([
                    'user_id' => $user->id,
                    'type' => $item['type'],
                    'amount' => $item['amount'],
                    'date' => $item['date'],
                    'description' => $item['description'],
                    'semester' => $targetSem,
                    'tahun_ajaran' => AcademicService::getTahunAjaran($targetSem),
                    'proof_image' => $promotedPath,
                ]);
                $txCreatedIds[] = $tx->id;
                if ($item['type'] === 'pemasukan') {
                    $totalInTxAmount += $item['amount'];
                } else {
                    $totalOutTxAmount += $item['amount'];
                }
            }
        });

        $uniqueStudents = [];
        foreach ($duesRecorded as $rec) {
            $uniqueStudents[$rec['student_id']] = true;
        }

        if (!empty($duesRecorded)) {
            AuditLog::record(
                'bayar_iuran',
                'Impor massal iuran ' . count($uniqueStudents) . ' mahasiswa (' . count($duesRecorded) . ' catatan periode) total Rp '
                    . number_format($totalDuesAmount, 0, ',', '.') . ' dari ' . $draft['original_name'],
                $user,
                $draft['source'],
                [
                    'student_count' => count($uniqueStudents),
                    'count' => count($duesRecorded),
                    'total_amount' => $totalDuesAmount,
                    'file_hash' => $draft['file_hash'],
                    'original_name' => $draft['original_name'],
                ]
            );
        }

        if (!empty($txCreatedIds)) {
            AuditLog::record(
                'catat_transaksi',
                'Impor ' . count($txCreatedIds) . ' transaksi mutasi kas (masuk Rp ' . number_format($totalInTxAmount, 0, ',', '.')
                    . ', keluar Rp ' . number_format($totalOutTxAmount, 0, ',', '.') . ') dari ' . $draft['original_name'],
                $user,
                $draft['source'],
                [
                    'count' => count($txCreatedIds),
                    'transaction_ids' => $txCreatedIds,
                    'total_in' => $totalInTxAmount,
                    'total_out' => $totalOutTxAmount,
                    'file_hash' => $draft['file_hash'],
                    'original_name' => $draft['original_name'],
                ]
            );
        }

        $newSaldoAll = $this->getAllSemestersBalance();
        $summaryLines = [];
        if (!empty($duesRecorded)) {
            $summaryLines[] = '- Iuran Mahasiswa: **' . count($uniqueStudents) . ' mahasiswa** (' . count($duesRecorded)
                . ' catatan periode, total **Rp ' . number_format($totalDuesAmount, 0, ',', '.') . '**)';
        }
        if ($totalInTxAmount > 0) {
            $summaryLines[] = '- Pemasukan Lainnya: **' . count($inflowTxs) . ' transaksi** (**Rp ' . number_format($totalInTxAmount, 0, ',', '.') . '**)';
        }
        if ($totalOutTxAmount > 0) {
            $summaryLines[] = '- Pengeluaran Kas: **' . count($outflowTxs) . ' transaksi** (**Rp ' . number_format($totalOutTxAmount, 0, ',', '.') . '**)';
        }
        $summaryLines[] = '- Saldo Total Kas Kelas: **Rp ' . number_format($newSaldoAll, 0, ',', '.') . '**';

        return [
            'success' => true,
            'action_executed' => true,
            'promoted_image' => (bool) $promotedPath,
            'created_count' => count($duesRecorded) + count($txCreatedIds),
            'reply' => "Impor Buku Kas dari **{$draft['original_name']}** berhasil disimpan oleh Bendahara ({$user->name}).\n"
                . implode("\n", $summaryLines),
        ];
    }

    /**
     * Expand selected single-period or multi-period dues rows into atomic per-student-month execution plans.
     */
    private function buildDuesExecutionPlans(
        array $rows,
        array $selectedIndices,
        array $studentOverrides,
        string $activeSemester,
        int $rate
    ): array {
        $plans = [];
        foreach ($selectedIndices as $idx) {
            $row = $rows[$idx] ?? null;
            if (!$row) {
                continue;
            }

            $overrideSid = isset($studentOverrides[$idx]) ? (int) $studentOverrides[$idx] : 0;
            $studentId = $overrideSid > 0 ? $overrideSid : (int) ($row['student_id'] ?? 0);
            if ($studentId <= 0) {
                continue;
            }

            // Allow error rows only when Bendahara explicitly mapped a student via dropdown.
            $status = (string) ($row['status'] ?? '');
            if ($status !== 'ready' && !($status === 'error' && $overrideSid > 0)) {
                continue;
            }

            $student = User::find($studentId);
            if (!$student) {
                continue;
            }

            // Multi-period pivot row format.
            if (!empty($row['periods']) && is_array($row['periods'])) {
                foreach ($row['periods'] as $period) {
                    $month = (int) ($period['month'] ?? now()->month);
                    $year = (int) ($period['year'] ?? now()->year);
                    $periodSem = !empty($period['semester']) && in_array($period['semester'], AcademicService::SEMESTERS, true)
                        ? $period['semester']
                        : $activeSemester;
                    $rawWeeks = $this->normalizeWeeksInput($period['weeks'] ?? []);
                    if (empty($rawWeeks)) {
                        continue;
                    }
                    $alreadyPaid = $this->getPaidWeeksForStudent($student->id, $periodSem, $month, $year);
                    $weeksToPay = array_values(array_diff($rawWeeks, $alreadyPaid));
                    sort($weeksToPay);
                    if (empty($weeksToPay)) {
                        continue;
                    }
                    $periodDate = !empty($period['date']) ? (string) $period['date'] : null;
                    $plans[] = [
                        'student' => $student,
                        'weeks' => $weeksToPay,
                        'month' => $month,
                        'year' => $year,
                        'semester' => $periodSem,
                        'date' => $periodDate,
                        'amount' => count($weeksToPay) * $rate,
                    ];
                }
                continue;
            }

            // Legacy single-period row format.
            $month = (int) ($row['month'] ?? now()->month);
            $year = (int) ($row['year'] ?? now()->year);
            $alreadyPaid = $this->getPaidWeeksForStudent($student->id, $activeSemester, $month, $year);
            $weeksToPay = array_values(array_diff($this->normalizeWeeksInput($row['weeks'] ?? []), $alreadyPaid));
            sort($weeksToPay);
            if (empty($weeksToPay)) {
                continue;
            }
            $plans[] = [
                'student' => $student,
                'weeks' => $weeksToPay,
                'month' => $month,
                'year' => $year,
                'semester' => $activeSemester,
                'date' => null,
                'amount' => count($weeksToPay) * $rate,
            ];
        }

        return $plans;
    }

    private function executeBatchTransactionsDraft(array $draft, User $user, array $overrides): array
    {
        $activeSemester = AcademicService::getActiveSemester();
        $rows = is_array($draft['rows'] ?? null) ? $draft['rows'] : [];
        $selectedIndices = $this->resolveSelectedRowIndices($rows, $overrides);

        $toInsert = [];
        $simulatedBalance = $this->getSemesterBalance($activeSemester);
        $prefix = $draft['source'] === 'chatbot_lens' ? '[Via Pemindai Kamera] ' : '[Via Unggah Dokumen] ';

        foreach ($selectedIndices as $idx) {
            $row = $rows[$idx] ?? null;
            if (!$row || ($row['status'] ?? '') !== 'ready') {
                continue;
            }
            $type = $row['type'] === 'pemasukan' ? 'pemasukan' : 'pengeluaran';
            $amount = (float) ($row['amount'] ?? 0);
            $date = (string) ($row['date'] ?? date('Y-m-d'));
            $desc = substr($prefix . trim((string) ($row['description'] ?? 'Transaksi kas')), 0, 255);

            if ($amount < 500 || !$this->isDateWithinAllowedRange($date)) {
                continue;
            }

            if ($type === 'pengeluaran' && $amount > $simulatedBalance) {
                return [
                    'success' => false,
                    'status' => 422,
                    'error' => "Baris #" . ($idx + 1) . " ({$row['description']}) menyebabkan saldo kas defisit. Batalkan baris tersebut atau pastikan pemasukan dicatat terlebih dahulu.",
                ];
            }

            $simulatedBalance += ($type === 'pemasukan' ? $amount : -$amount);
            $toInsert[] = [
                'type' => $type,
                'amount' => $amount,
                'date' => $date,
                'description' => $desc,
            ];
        }

        if (empty($toInsert)) {
            return ['success' => false, 'status' => 422, 'error' => 'Tidak ada baris transaksi valid yang dipilih untuk disimpan.'];
        }

        $promotedPath = null;
        $createdIds = [];

        DB::transaction(function () use (&$createdIds, &$promotedPath, $toInsert, $user, $activeSemester, $draft) {
            if (!empty($draft['is_image']) && !empty($draft['temp_path'])) {
                $promotedPath = $this->fileParser->promoteImageToPublicNotes($draft['temp_path']);
            }

            foreach ($toInsert as $item) {
                $tx = KasTransaction::create([
                    'user_id' => $user->id,
                    'type' => $item['type'],
                    'amount' => $item['amount'],
                    'date' => $item['date'],
                    'description' => $item['description'],
                    'semester' => $activeSemester,
                    'tahun_ajaran' => AcademicService::getTahunAjaran($activeSemester),
                    'proof_image' => $promotedPath,
                ]);
                $createdIds[] = $tx->id;
            }
        });

        AuditLog::record(
            'catat_transaksi',
            'Impor massal ' . count($createdIds) . ' transaksi kas dari ' . $draft['original_name'],
            $user,
            $draft['source'],
            [
                'count' => count($createdIds),
                'transaction_ids' => $createdIds,
                'semester' => $activeSemester,
                'file_hash' => $draft['file_hash'],
                'normalized_hash' => $draft['normalized_hash'],
                'original_name' => $draft['original_name'],
                'ai_model' => $draft['ai_model'],
            ]
        );

        $newSaldo = $this->getSemesterBalance($activeSemester);
        return [
            'success' => true,
            'action_executed' => true,
            'promoted_image' => (bool) $promotedPath,
            'created_count' => count($createdIds),
            'reply' => 'Berhasil menyimpan **' . count($createdIds) . " transaksi kas** dari {$draft['original_name']}.\n"
                . '- Saldo Kas Aktif (' . $activeSemester . '): **Rp ' . number_format($newSaldo, 0, ',', '.') . '**',
        ];
    }

    private function executeBatchUsersDraft(array $draft, User $user, array $overrides): array
    {
        $rows = is_array($draft['rows'] ?? null) ? $draft['rows'] : [];
        $selectedIndices = $this->resolveSelectedRowIndices($rows, $overrides);
        $editedRows = is_array($overrides['edited_rows'] ?? null) ? $overrides['edited_rows'] : [];
        $activeSemester = AcademicService::getActiveSemester();

        $toCreate = [];
        $seenNpms = [];
        $seenNames = [];

        foreach ($selectedIndices as $idx) {
            $row = $rows[$idx] ?? null;
            if (!$row) {
                continue;
            }

            $edited = isset($editedRows[$idx]) && is_array($editedRows[$idx])
                ? $editedRows[$idx]
                : (isset($editedRows[(string) $idx]) && is_array($editedRows[(string) $idx]) ? $editedRows[(string) $idx] : null);

            // Allow previously error rows to succeed only when the officer explicitly corrected them inline.
            if (($row['status'] ?? '') !== 'ready' && $edited === null) {
                continue;
            }

            $rawName = $edited !== null && isset($edited['name']) ? (string) $edited['name'] : (string) ($row['name'] ?? '');
            $rawNpm = $edited !== null && isset($edited['npm']) ? (string) $edited['npm'] : (string) ($row['npm'] ?? '');

            $name = trim(preg_replace('/\s+/', ' ', $rawName));
            $npm = preg_replace('/\s+/', '', trim($rawNpm));
            $role = in_array($row['role'] ?? 'mahasiswa', ['mahasiswa', 'bendahara', 'ketua'], true)
                ? $row['role']
                : 'mahasiswa';
            $semester = in_array($row['semester'] ?? '', AcademicService::SEMESTERS, true)
                ? $row['semester']
                : $activeSemester;
            $rawPw = trim((string) ($row['password'] ?? ''));
            $finalPw = strlen($rawPw) >= 6 ? $rawPw : $npm;

            if ($name === '' || mb_strlen($name) > 100 || strlen($npm) < 3 || strlen($npm) > 30 || preg_match('/\s/', $npm)) {
                continue;
            }

            $lowerName = strtolower($name);
            if (isset($seenNpms[strtolower($npm)]) || isset($seenNames[$lowerName])) {
                continue;
            }

            if (User::where('npm', $npm)->exists()) {
                continue;
            }

            if (User::whereRaw('LOWER(TRIM(name)) = ?', [$lowerName])->exists()) {
                continue;
            }

            $seenNpms[strtolower($npm)] = true;
            $seenNames[$lowerName] = true;

            $toCreate[] = [
                'name' => $name,
                'npm' => $npm,
                'role' => $role,
                'semester' => $semester,
                'password' => $finalPw,
            ];
        }

        if (empty($toCreate)) {
            return [
                'success' => false,
                'status' => 422,
                'error' => 'Tidak ada akun mahasiswa baru yang valid untuk ditambahkan (semua sudah terdaftar atau tidak dipilih).',
            ];
        }

        $createdUsers = [];
        DB::transaction(function () use (&$createdUsers, $toCreate) {
            foreach ($toCreate as $item) {
                $newUser = User::create([
                    'name' => $item['name'],
                    'npm' => $item['npm'],
                    'email' => $item['npm'] . '@mail.upstegal.ac.id',
                    'password' => Hash::make($item['password']),
                    'role' => $item['role'],
                    'semester' => $item['semester'],
                    'status_akademik' => 'Aktif',
                    'tahun_ajaran' => AcademicService::getTahunAjaran($item['semester']),
                ]);
                $createdUsers[] = $newUser;
            }
        });

        $actorLabel = $user->role === 'admin' ? 'Super Admin' : 'Ketua Kelas';
        AuditLog::record(
            'tambah_akun',
            'Mendaftarkan massal ' . count($createdUsers) . ' akun mahasiswa dari ' . $draft['original_name'],
            $user,
            $draft['source'],
            [
                'count' => count($createdUsers),
                'user_ids' => array_map(function ($u) {
                    return $u->id;
                }, $createdUsers),
                'npms' => array_map(function ($u) {
                    return $u->npm;
                }, $createdUsers),
                'file_hash' => $draft['file_hash'],
                'normalized_hash' => $draft['normalized_hash'],
                'original_name' => $draft['original_name'],
                'ai_model' => $draft['ai_model'],
            ]
        );

        $lines = [];
        foreach (array_slice($createdUsers, 0, 12) as $u) {
            $lines[] = "- **{$u->name}** (NPM: `{$u->npm}`, {$u->semester})";
        }
        if (count($createdUsers) > 12) {
            $lines[] = '- ...dan ' . (count($createdUsers) - 12) . ' akun lainnya.';
        }

        return [
            'success' => true,
            'action_executed' => true,
            'promoted_image' => false,
            'created_count' => count($createdUsers),
            'reply' => 'Berhasil mendaftarkan **' . count($createdUsers) . " akun baru** oleh {$actorLabel} ({$user->name}).\n"
                . implode("\n", $lines) . "\n"
                . '- Kata sandi awal default mengikuti NPM (kecuali diisi khusus pada berkas).',
        ];
    }

    private function prepareSingleTransactionPayload(
        string $defaultType,
        array $extracted,
        string $activeSemester,
        float $currentBalance
    ): array {
        $type = in_array($extracted['type'] ?? '', ['pemasukan', 'pengeluaran'], true)
            ? $extracted['type']
            : $defaultType;
        $amount = $this->parseAmount($extracted['amount'] ?? 0);
        $date = $this->parseDateString((string) ($extracted['date'] ?? '')) ?: date('Y-m-d');
        if (!$this->isDateWithinAllowedRange($date)) {
            $date = date('Y-m-d');
        }

        $desc = trim((string) ($extracted['description'] ?? ''));
        $merchant = trim((string) ($extracted['merchant'] ?? ''));
        if ($desc === '' && $merchant !== '') {
            $desc = ($type === 'pengeluaran' ? 'Belanja di ' : 'Pemasukan dari ') . $merchant;
        }
        if ($desc === '') {
            $desc = $type === 'pengeluaran' ? 'Pengeluaran kas sesuai nota' : 'Pemasukan kas sesuai bukti';
        }
        $desc = substr($desc, 0, 200);

        $warnings = [];
        $forceConfidenceCap = null;
        $serverMathConsistent = null;

        $items = [];
        $itemsSum = 0;
        if (!empty($extracted['items']) && is_array($extracted['items'])) {
            foreach ($extracted['items'] as $it) {
                if (!is_array($it) || empty($it['name'])) {
                    continue;
                }
                $price = max(0, (int) round((float) ($it['price'] ?? 0)));
                $qty = max(1, (int) ($it['qty'] ?? 1));
                $items[] = [
                    'name' => substr(trim((string) $it['name']), 0, 80),
                    'qty' => $qty,
                    'price' => $price,
                ];
                $itemsSum += $price;
            }
        }

        if ($itemsSum > 0 && $amount >= 500) {
            $diffRatio = abs($itemsSum - $amount) / max($amount, 1);
            if ($diffRatio <= 0.12) {
                $serverMathConsistent = true;
            } else {
                $serverMathConsistent = false;
                $forceConfidenceCap = 'medium';
                $warnings[] = 'Jumlah rincian item terbaca Rp ' . number_format($itemsSum, 0, ',', '.')
                    . ', berbeda dengan total akhir Rp ' . number_format($amount, 0, ',', '.')
                    . '. Pastikan angka diskon, pajak, atau total sudah sesuai nota asli.';
            }
        }

        if ($amount < 500) {
            $forceConfidenceCap = 'low';
            $warnings[] = 'Nominal belum terbaca jelas (di bawah Rp 500). Silakan isi nominal yang benar sebelum konfirmasi.';
        }
        if ($type === 'pengeluaran' && $amount > $currentBalance) {
            $warnings[] = 'Nominal pengeluaran (Rp ' . number_format($amount, 0, ',', '.')
                . ') melebihi saldo kas aktif (Rp ' . number_format($currentBalance, 0, ',', '.') . ').';
        }

        return [
            'kind' => 'single_transaction',
            'title' => $type === 'pengeluaran' ? 'Draft Pengeluaran Kas dari Nota' : 'Draft Pemasukan Kas dari Bukti',
            'data' => [
                'type' => $type,
                'amount' => (int) round($amount),
                'date' => $date,
                'description' => $desc,
                'merchant' => $merchant,
                'items' => $items,
                'items_sum' => $itemsSum,
                'semester' => $activeSemester,
            ],
            'warnings' => $warnings,
            'force_confidence_cap' => $forceConfidenceCap,
            'server_math_consistent' => $serverMathConsistent,
        ];
    }

    private function prepareSingleDuesPayload(array $extracted, string $activeSemester, int $duesRate): array
    {
        $studentQuery = trim((string) ($extracted['student_query'] ?? ''));
        $matchedStudent = $studentQuery !== '' ? $this->findStudentByQuery($studentQuery) : null;

        $month = (int) ($extracted['month'] ?? now()->month);
        if ($month < 1 || $month > 12) {
            $month = (int) now()->month;
        }
        $year = (int) ($extracted['year'] ?? now()->year);
        if ($year < AcademicService::TAHUN_AWAL || $year > AcademicService::TAHUN_AKHIR) {
            $year = (int) now()->year;
        }

        $date = $this->parseDateString((string) ($extracted['date'] ?? '')) ?: date('Y-m-d');
        if (!$this->isDateWithinAllowedRange($date)) {
            $date = date('Y-m-d');
        }

        $amount = $this->parseAmount($extracted['amount'] ?? 0);
        $alreadyPaid = $matchedStudent
            ? $this->getPaidWeeksForStudent($matchedStudent->id, $activeSemester, $month, $year)
            : [];
        $unpaidWeeks = array_values(array_diff([1, 2, 3, 4], $alreadyPaid));

        $weeks = $this->normalizeWeeksInput($extracted['weeks'] ?? []);
        if (empty($weeks) && $amount >= $duesRate && $duesRate > 0) {
            $count = max(1, min(4, (int) round($amount / $duesRate)));
            $weeks = !empty($unpaidWeeks) ? array_slice($unpaidWeeks, 0, $count) : range(1, $count);
        } elseif (empty($weeks)) {
            $weeks = !empty($unpaidWeeks) ? [$unpaidWeeks[0]] : [AcademicService::getRealActiveWeek()];
        } else {
            $filtered = array_values(array_diff($weeks, $alreadyPaid));
            if (!empty($filtered)) {
                $weeks = $filtered;
            }
        }

        $warnings = [];
        if (!$matchedStudent) {
            $warnings[] = $studentQuery !== ''
                ? "Nama/NPM '{$studentQuery}' belum cocok otomatis. Pilih mahasiswa pada daftar di bawah."
                : 'Nama mahasiswa tidak terbaca jelas pada bukti transfer. Pilih mahasiswa secara manual.';
        }
        if ($matchedStudent && empty(array_diff($weeks, $alreadyPaid))) {
            $warnings[] = "Semua minggu terpilih untuk {$matchedStudent->name} sudah berstatus Lunas pada bulan ini.";
        }

        $studentsOptions = User::orderBy('name')->get(['id', 'name', 'npm'])->map(function ($u) {
            return [
                'id' => $u->id,
                'name' => $u->name,
                'npm' => $u->npm,
            ];
        })->toArray();

        return [
            'kind' => 'single_dues',
            'title' => 'Draft Pembayaran Iuran Kas',
            'data' => [
                'student_id' => $matchedStudent ? $matchedStudent->id : null,
                'student_name' => $matchedStudent ? $matchedStudent->name : $studentQuery,
                'student_npm' => $matchedStudent ? $matchedStudent->npm : '',
                'weeks' => $weeks,
                'already_paid_weeks' => $alreadyPaid,
                'month' => $month,
                'year' => $year,
                'date' => $date,
                'detected_amount' => (int) round($amount),
                'calculated_amount' => count($weeks) * $duesRate,
            ],
            'students_options' => $studentsOptions,
            'warnings' => $warnings,
        ];
    }

    private function prepareBatchDuesPayload(array $rawRows, array $meta, string $activeSemester, int $duesRate): array
    {
        $defaultMonth = (int) ($meta['month'] ?? now()->month);
        if ($defaultMonth < 1 || $defaultMonth > 12) {
            $defaultMonth = (int) now()->month;
        }
        $defaultYear = (int) ($meta['year'] ?? now()->year);
        if ($defaultYear < AcademicService::TAHUN_AWAL || $defaultYear > AcademicService::TAHUN_AKHIR) {
            $defaultYear = (int) now()->year;
        }

        $validatedRows = [];
        $readyCount = 0;
        $skipCount = 0;
        $errorCount = 0;
        $totalAmount = 0;

        foreach (array_slice($rawRows, 0, self::MAX_BATCH_ITEMS) as $idx => $row) {
            $npm = trim((string) ($row['npm'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $student = null;
            if ($npm !== '') {
                $student = User::where('npm', $npm)->first();
            }
            if (!$student && $name !== '') {
                $student = $this->findStudentByQuery($name);
            }

            $month = (int) ($row['month'] ?? $defaultMonth);
            if ($month < 1 || $month > 12) {
                $month = $defaultMonth;
            }
            $year = (int) ($row['year'] ?? $defaultYear);
            if ($year < AcademicService::TAHUN_AWAL || $year > AcademicService::TAHUN_AKHIR) {
                $year = $defaultYear;
            }

            $rawWeeks = $this->normalizeWeeksInput($row['weeks'] ?? []);
            $rowAmount = $this->parseAmount($row['amount'] ?? 0);

            if (!$student) {
                $errorCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Mahasiswa tidak ditemukan di database',
                    'student_id' => null,
                    'name' => $name !== '' ? $name : '(Tanpa nama)',
                    'npm' => $npm,
                    'weeks' => $rawWeeks,
                    'month' => $month,
                    'year' => $year,
                    'amount' => 0,
                ];
                continue;
            }

            $alreadyPaid = $this->getPaidWeeksForStudent($student->id, $activeSemester, $month, $year);
            $unpaid = array_values(array_diff([1, 2, 3, 4], $alreadyPaid));

            if (empty($rawWeeks) && $rowAmount >= $duesRate && $duesRate > 0) {
                $count = max(1, min(4, (int) round($rowAmount / $duesRate)));
                $rawWeeks = array_slice($unpaid, 0, $count);
            }

            if (empty($rawWeeks)) {
                $errorCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Minggu iuran atau nominal belum terbaca',
                    'student_id' => $student->id,
                    'name' => $student->name,
                    'npm' => $student->npm,
                    'weeks' => [],
                    'month' => $month,
                    'year' => $year,
                    'amount' => 0,
                ];
                continue;
            }

            $weeksToPay = array_values(array_diff($rawWeeks, $alreadyPaid));
            sort($weeksToPay);

            if (empty($weeksToPay)) {
                $skipCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'skip',
                    'reason' => 'Minggu ' . implode(',', $rawWeeks) . ' sudah lunas',
                    'student_id' => $student->id,
                    'name' => $student->name,
                    'npm' => $student->npm,
                    'weeks' => $rawWeeks,
                    'month' => $month,
                    'year' => $year,
                    'amount' => 0,
                ];
                continue;
            }

            $calcAmount = count($weeksToPay) * $duesRate;
            $readyCount++;
            $totalAmount += $calcAmount;

            $validatedRows[] = [
                'index' => $idx,
                'status' => 'ready',
                'reason' => 'Siap dicatat (' . count($weeksToPay) . ' minggu)',
                'student_id' => $student->id,
                'name' => $student->name,
                'npm' => $student->npm,
                'weeks' => $weeksToPay,
                'month' => $month,
                'year' => $year,
                'amount' => $calcAmount,
            ];
        }

        return [
            'kind' => 'batch_dues',
            'title' => 'Draft Impor Iuran Kas Massal',
            'data' => [
                'month' => $defaultMonth,
                'year' => $defaultYear,
                'total_amount' => $totalAmount,
            ],
            'rows' => $validatedRows,
            'stats' => [
                'total' => count($validatedRows),
                'ready' => $readyCount,
                'skip' => $skipCount,
                'error' => $errorCount,
                'total_amount' => $totalAmount,
            ],
            'warnings' => $readyCount === 0 ? ['Tidak ada baris iuran baru yang siap disimpan.'] : [],
        ];
    }

    /**
     * Prepare a multi-period batch dues payload from a date-column pivot matrix (1 row per student).
     */
    private function preparePivotDuesPayload(array $duesBlock, string $activeSemester, int $duesRate): array
    {
        $allUsers = User::orderBy('name')->get();
        $studentsOptions = $allUsers->map(function ($u) {
            return [
                'id' => $u->id,
                'name' => $u->name,
                'npm' => $u->npm,
            ];
        })->values()->toArray();

        $shortMonths = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $validatedRows = [];
        $readyCount = 0;
        $skipCount = 0;
        $errorCount = 0;
        $totalAmount = 0;
        $unmatchedCount = 0;

        foreach (array_slice($duesBlock['students'] ?? [], 0, self::MAX_BATCH_ITEMS) as $idx => $entry) {
            $rawName = trim((string) ($entry['name'] ?? ''));
            $rawNpm = trim((string) ($entry['npm'] ?? ''));
            $payments = is_array($entry['payments'] ?? null) ? $entry['payments'] : [];

            $student = null;
            if ($rawNpm !== '') {
                $student = $allUsers->first(function ($u) use ($rawNpm) {
                    return strcasecmp((string) $u->npm, $rawNpm) === 0;
                });
            }
            if (!$student && $rawName !== '') {
                $student = $this->findStudentByQuery($rawName, $allUsers);
            }

            // Group column payments by (year, month) and map each date to its appropriate semester.
            $groupedPeriods = [];
            foreach ($payments as $p) {
                $mo = (int) ($p['month'] ?? 0);
                $yr = (int) ($p['year'] ?? 0);
                $wk = (int) ($p['week'] ?? 0);
                if ($mo < 1 || $mo > 12 || $yr < AcademicService::TAHUN_AWAL || $yr > AcademicService::TAHUN_AKHIR || $wk < 1 || $wk > 4) {
                    continue;
                }
                $pDate = (string) ($p['date'] ?? sprintf('%04d-%02d-%02d', $yr, $mo, min(28, ($wk * 7) - 3)));
                $pSemester = $this->resolveSemesterForDate($pDate, $activeSemester);
                $key = $pSemester . '|' . sprintf('%04d-%02d', $yr, $mo);
                if (!isset($groupedPeriods[$key])) {
                    $groupedPeriods[$key] = [
                        'semester' => $pSemester,
                        'month' => $mo,
                        'year' => $yr,
                        'weeks' => [],
                        'date' => $pDate,
                    ];
                }
                if (!in_array($wk, $groupedPeriods[$key]['weeks'], true)) {
                    $groupedPeriods[$key]['weeks'][] = $wk;
                }
            }
            ksort($groupedPeriods);

            $periodList = [];
            $summaryParts = [];
            $totalNewWeeks = 0;
            $totalRawWeeks = 0;

            foreach ($groupedPeriods as $gp) {
                sort($gp['weeks']);
                $totalRawWeeks += count($gp['weeks']);
                $alreadyPaid = $student
                    ? $this->getPaidWeeksForStudent($student->id, $gp['semester'], $gp['month'], $gp['year'])
                    : [];
                $newWeeks = array_values(array_diff($gp['weeks'], $alreadyPaid));
                sort($newWeeks);
                $totalNewWeeks += count($newWeeks);

                $mLabel = ($shortMonths[$gp['month']] ?? ('Bln ' . $gp['month'])) . ' ' . substr((string) $gp['year'], 2);
                $semTag = $gp['semester'] !== $activeSemester ? (' [' . str_replace('Semester ', 'S', $gp['semester']) . ']') : '';
                $weeksDisplay = !empty($newWeeks) ? $newWeeks : $gp['weeks'];
                $summaryParts[] = $mLabel . $semTag . ' (Mg ' . implode(',', $weeksDisplay) . ')';

                $periodList[] = [
                    'semester' => $gp['semester'],
                    'month' => $gp['month'],
                    'year' => $gp['year'],
                    'weeks' => $gp['weeks'],
                    'new_weeks' => $newWeeks,
                    'date' => $gp['date'],
                ];
            }

            $periodSummary = implode(', ', $summaryParts);
            if ($periodSummary === '') {
                $periodSummary = 'Tidak ada kolom terisi';
            }

            if ($totalRawWeeks === 0) {
                $skipCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'skip',
                    'reason' => 'Belum ada pembayaran iuran terisi pada baris ini',
                    'student_id' => $student ? $student->id : null,
                    'name' => $student ? $student->name : $rawName,
                    'source_name' => $rawName,
                    'npm' => $student ? $student->npm : $rawNpm,
                    'periods' => [],
                    'period_summary' => $periodSummary,
                    'weeks_count' => 0,
                    'amount' => 0,
                ];
                continue;
            }

            if (!$student) {
                $errorCount++;
                $unmatchedCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Nama belum cocok otomatis, pilih mahasiswa di daftar atau daftarkan akun dahulu',
                    'student_id' => null,
                    'name' => $rawName !== '' ? $rawName : '(Tanpa nama)',
                    'source_name' => $rawName,
                    'npm' => $rawNpm,
                    'periods' => $periodList,
                    'period_summary' => $periodSummary,
                    'weeks_count' => $totalRawWeeks,
                    'amount' => $totalRawWeeks * $duesRate,
                ];
                continue;
            }

            if ($totalNewWeeks === 0) {
                $skipCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'skip',
                    'reason' => 'Semua periode (' . $totalRawWeeks . ' minggu) sudah berstatus Lunas',
                    'student_id' => $student->id,
                    'name' => $student->name,
                    'source_name' => $rawName,
                    'npm' => $student->npm,
                    'periods' => $periodList,
                    'period_summary' => $periodSummary,
                    'weeks_count' => $totalRawWeeks,
                    'amount' => 0,
                ];
                continue;
            }

            $calcAmount = $totalNewWeeks * $duesRate;
            $readyCount++;
            $totalAmount += $calcAmount;

            $nameMatchHint = strcasecmp($rawName, $student->name) !== 0
                ? 'Cocok: ' . $rawName . ' -> ' . $student->name . ' (' . $totalNewWeeks . ' mgg)'
                : 'Siap dicatat (' . $totalNewWeeks . ' minggu)';

            $validatedRows[] = [
                'index' => $idx,
                'status' => 'ready',
                'reason' => $nameMatchHint,
                'student_id' => $student->id,
                'name' => $student->name,
                'source_name' => $rawName,
                'npm' => $student->npm,
                'periods' => $periodList,
                'period_summary' => $periodSummary,
                'weeks_count' => $totalNewWeeks,
                'amount' => $calcAmount,
            ];
        }

        $warnings = [];
        if ($unmatchedCount > 0) {
            $warnings[] = "{$unmatchedCount} nama mahasiswa pada berkas belum cocok otomatis dengan akun terdaftar. Anda dapat memilih akun yang sesuai langsung pada baris atau membiarkannya dilewati.";
        }
        if ($readyCount === 0 && $unmatchedCount === 0) {
            $warnings[] = 'Tidak ada baris iuran baru yang siap disimpan (semua periode sudah lunas).';
        }

        return [
            'kind' => 'batch_dues',
            'title' => 'Draft Matriks Iuran Kas Multi-Periode',
            'data' => [
                'semester' => $activeSemester,
                'date_columns_count' => count($duesBlock['date_columns'] ?? []),
                'matrix_total_amount' => (int) ($duesBlock['matrix_total_amount'] ?? $totalAmount),
                'total_amount' => $totalAmount,
            ],
            'rows' => $validatedRows,
            'students_options' => $studentsOptions,
            'stats' => [
                'total' => count($validatedRows),
                'ready' => $readyCount,
                'skip' => $skipCount,
                'error' => $errorCount,
                'total_amount' => $totalAmount,
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * Prepare a combined draft containing BOTH a multi-period dues matrix and bottom cash ledger rows.
     */
    private function prepareCombinedKasPayload(
        array $ledgerAnalysis,
        string $activeSemester,
        int $duesRate,
        float $currentBalance
    ): array {
        $duesPayload = $this->preparePivotDuesPayload($ledgerAnalysis['dues_block'], $activeSemester, $duesRate);
        $duesReadyAmount = (int) ($duesPayload['stats']['total_amount'] ?? 0);

        // Evaluate cash transactions using total available balance + selected dues inflows so historical multi-semester sheets work cleanly.
        $projectedBalance = max(0.0, $this->getAllSemestersBalance()) + $duesReadyAmount;
        $txRawRows = $ledgerAnalysis['transactions'] ?? [];
        $txRows = [];
        $txReady = 0;
        $txDefaultChecked = 0;
        $txError = 0;
        $txSkip = 0;
        $semestersTouched = [];

        foreach ($duesPayload['rows'] ?? [] as $dr) {
            foreach ($dr['periods'] ?? [] as $per) {
                if (!empty($per['semester'])) {
                    $semestersTouched[$per['semester']] = true;
                }
            }
        }

        // Apply pemasukan first to simulated balance check before validating pengeluaran.
        foreach ($txRawRows as $tx) {
            if (($tx['type'] ?? '') === 'pemasukan' && !empty($tx['default_checked'])) {
                $projectedBalance += (float) ($tx['amount'] ?? 0);
            }
        }

        foreach (array_slice($txRawRows, 0, self::MAX_BATCH_ITEMS) as $idx => $row) {
            $type = ($row['type'] ?? '') === 'pemasukan' ? 'pemasukan' : 'pengeluaran';
            $amount = $this->parseAmount($row['amount'] ?? 0);
            $date = $this->parseDateString((string) ($row['date'] ?? '')) ?: date('Y-m-d');
            $rowSemester = $this->resolveSemesterForDate($date, $activeSemester);
            $semestersTouched[$rowSemester] = true;
            $desc = substr(trim((string) ($row['description'] ?? '')), 0, 200);
            $defaultChecked = array_key_exists('default_checked', $row) ? (bool) $row['default_checked'] : true;
            $optionalReason = $row['optional_reason'] ?? null;

            if ($amount < 500 || $desc === '') {
                $txError++;
                $txRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => $amount < 500 ? 'Nominal minimal Rp 500' : 'Keterangan kosong',
                    'type' => $type,
                    'amount' => (int) round($amount),
                    'date' => $date,
                    'semester' => $rowSemester,
                    'description' => $desc !== '' ? $desc : '(Tanpa keterangan)',
                    'default_checked' => false,
                ];
                continue;
            }

            if (!$this->isDateWithinAllowedRange($date)) {
                $txError++;
                $txRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Tanggal di luar rentang 2024-2028',
                    'type' => $type,
                    'amount' => (int) round($amount),
                    'date' => $date,
                    'semester' => $rowSemester,
                    'description' => $desc,
                    'default_checked' => false,
                ];
                continue;
            }

            if ($type === 'pengeluaran' && $amount > $projectedBalance) {
                $txError++;
                $txRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Melebihi estimasi saldo (Rp ' . number_format($projectedBalance, 0, ',', '.') . ')',
                    'type' => $type,
                    'amount' => (int) round($amount),
                    'date' => $date,
                    'semester' => $rowSemester,
                    'description' => $desc,
                    'default_checked' => false,
                ];
                continue;
            }

            if ($type === 'pengeluaran') {
                $projectedBalance -= $amount;
            }

            $txReady++;
            if ($defaultChecked) {
                $txDefaultChecked++;
            }

            $txRows[] = [
                'index' => $idx,
                'status' => 'ready',
                'reason' => $optionalReason ?: 'Siap disimpan',
                'type' => $type,
                'amount' => (int) round($amount),
                'date' => $date,
                'semester' => $rowSemester,
                'description' => $desc,
                'default_checked' => $defaultChecked,
            ];
        }

        // Also record skipped saldo/recap rows for transparency.
        foreach ($ledgerAnalysis['skipped_recap_rows'] ?? [] as $recap) {
            $txSkip++;
            $txRows[] = [
                'index' => count($txRows),
                'status' => 'skip',
                'reason' => 'Baris rekap saldo (bukan transaksi masuk/keluar)',
                'type' => 'saldo',
                'amount' => (int) round((float) ($recap['saldo'] ?? 0)),
                'date' => (string) ($recap['date'] ?? ''),
                'semester' => $activeSemester,
                'description' => (string) ($recap['description'] ?? 'Saldo rekap'),
                'default_checked' => false,
            ];
        }

        $duesStats = $duesPayload['stats'];
        $combinedReady = (int) ($duesStats['ready'] ?? 0) + $txDefaultChecked;
        $warnings = $duesPayload['warnings'] ?? [];
        if (count($semestersTouched) > 1) {
            $semList = array_keys($semestersTouched);
            sort($semList);
            $warnings[] = 'Terdeteksi data lintas semester (' . implode(' & ', $semList)
                . '). Periode sebelum Juni 2026 dipetakan otomatis ke semester sebelumnya agar arsip tidak tercampur.';
        }

        return [
            'kind' => 'batch_combined_kas',
            'title' => 'Draft Buku Kas Gabungan (Iuran & Mutasi)',
            'data' => [
                'semester' => $activeSemester,
                'date_columns_count' => (int) ($duesPayload['data']['date_columns_count'] ?? 0),
                'matrix_total_amount' => (int) ($duesPayload['data']['matrix_total_amount'] ?? 0),
                'reported_balance' => $ledgerAnalysis['reported_balance'],
            ],
            'rows' => [],
            'dues_rows' => $duesPayload['rows'],
            'tx_rows' => $txRows,
            'students_options' => $duesPayload['students_options'],
            'stats' => [
                'total' => (int) ($duesStats['total'] ?? 0) + count($txRows),
                'ready' => $combinedReady,
                'dues_ready' => (int) ($duesStats['ready'] ?? 0),
                'tx_ready' => $txReady,
                'tx_checked' => $txDefaultChecked,
                'skip' => (int) ($duesStats['skip'] ?? 0) + $txSkip,
                'error' => (int) ($duesStats['error'] ?? 0) + $txError,
                'total_amount' => $duesReadyAmount,
            ],
            'warnings' => $warnings,
        ];
    }

    private function prepareBatchTransactionPayload(array $rawRows, string $activeSemester, float $currentBalance): array
    {
        $validatedRows = [];
        $readyCount = 0;
        $skipCount = 0;
        $errorCount = 0;
        $runningBalance = $currentBalance;

        foreach (array_slice($rawRows, 0, self::MAX_BATCH_ITEMS) as $idx => $row) {
            $rawType = strtolower(trim((string) ($row['type'] ?? '')));
            $type = 'pengeluaran';
            if (in_array($rawType, ['pemasukan', 'masuk', 'in', 'debit', 'income', 'credit'], true)) {
                $type = 'pemasukan';
            } elseif (in_array($rawType, ['pengeluaran', 'keluar', 'out', 'expense', 'belanja'], true)) {
                $type = 'pengeluaran';
            }

            $amount = $this->parseAmount($row['amount'] ?? 0);
            $date = $this->parseDateString((string) ($row['date'] ?? '')) ?: date('Y-m-d');
            $desc = substr(trim((string) ($row['description'] ?? '')), 0, 200);

            if ($amount < 500 || $desc === '') {
                $errorCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => $amount < 500 ? 'Nominal minimal Rp 500' : 'Keterangan kosong',
                    'type' => $type,
                    'amount' => (int) round($amount),
                    'date' => $date,
                    'description' => $desc !== '' ? $desc : '(Tanpa keterangan)',
                ];
                continue;
            }

            if (!$this->isDateWithinAllowedRange($date)) {
                $errorCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Tanggal di luar rentang 2024-2028',
                    'type' => $type,
                    'amount' => (int) round($amount),
                    'date' => $date,
                    'description' => $desc,
                ];
                continue;
            }

            if ($type === 'pengeluaran' && $amount > $runningBalance) {
                $errorCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Melebihi sisa saldo (Rp ' . number_format($runningBalance, 0, ',', '.') . ')',
                    'type' => $type,
                    'amount' => (int) round($amount),
                    'date' => $date,
                    'description' => $desc,
                ];
                continue;
            }

            $runningBalance += ($type === 'pemasukan' ? $amount : -$amount);
            $readyCount++;
            $validatedRows[] = [
                'index' => $idx,
                'status' => 'ready',
                'reason' => 'Siap disimpan',
                'type' => $type,
                'amount' => (int) round($amount),
                'date' => $date,
                'description' => $desc,
            ];
        }

        return [
            'kind' => 'batch_transactions',
            'title' => 'Draft Impor Transaksi Kas Massal',
            'data' => [
                'semester' => $activeSemester,
            ],
            'rows' => $validatedRows,
            'stats' => [
                'total' => count($validatedRows),
                'ready' => $readyCount,
                'skip' => $skipCount,
                'error' => $errorCount,
            ],
            'warnings' => $readyCount === 0 ? ['Tidak ada baris transaksi valid yang siap disimpan.'] : [],
        ];
    }

    private function prepareBatchUsersPayload(array $rawRows, string $activeSemester): array
    {
        $existingNpms = User::pluck('npm')->map(function ($v) {
            return strtolower(trim((string) $v));
        })->flip()->toArray();

        $existingNames = User::pluck('name')->map(function ($v) {
            return strtolower(trim((string) $v));
        })->flip()->toArray();

        $seenBatchNpm = [];
        $seenBatchName = [];
        $validatedRows = [];
        $readyCount = 0;
        $skipCount = 0;
        $errorCount = 0;

        $dominantNpmLen = $this->detectDominantClassNpmLength();
        $rowWarningsFound = 0;

        foreach (array_slice($rawRows, 0, self::MAX_BATCH_ITEMS) as $idx => $row) {
            $name = trim(preg_replace('/\s+/', ' ', (string) ($row['name'] ?? '')));
            $npm = preg_replace('/\s+/', '', trim((string) ($row['npm'] ?? '')));
            $rawRole = strtolower(trim((string) ($row['role'] ?? 'mahasiswa')));
            // Never permit privilege escalation to admin from untrusted uploaded files.
            $role = in_array($rawRole, ['mahasiswa', 'bendahara', 'ketua'], true) ? $rawRole : 'mahasiswa';

            $rawSem = trim((string) ($row['semester'] ?? ''));
            $semester = $this->normalizeSemester($rawSem) ?: $activeSemester;
            $password = trim((string) ($row['password'] ?? ''));

            if ($name === '' || $npm === '') {
                $errorCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Nama atau NPM kosong (bisa dilengkapi langsung)',
                    'name' => $name,
                    'npm' => $npm,
                    'role' => $role,
                    'semester' => $semester,
                    'password' => '',
                ];
                continue;
            }

            if (strlen($npm) < 3 || strlen($npm) > 30 || mb_strlen($name) > 100) {
                $errorCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'error',
                    'reason' => 'Format panjang Nama atau NPM tidak valid',
                    'name' => $name,
                    'npm' => $npm,
                    'role' => $role,
                    'semester' => $semester,
                    'password' => '',
                ];
                continue;
            }

            $npmLower = strtolower($npm);
            $nameLower = strtolower($name);

            if (isset($existingNpms[$npmLower]) || isset($seenBatchNpm[$npmLower])) {
                $skipCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'skip',
                    'reason' => 'NPM sudah terdaftar / duplikat',
                    'name' => ucwords(strtolower($name)),
                    'npm' => $npm,
                    'role' => $role,
                    'semester' => $semester,
                    'password' => '',
                ];
                continue;
            }

            if (isset($existingNames[$nameLower]) || isset($seenBatchName[$nameLower])) {
                $skipCount++;
                $validatedRows[] = [
                    'index' => $idx,
                    'status' => 'skip',
                    'reason' => 'Nama sudah terdaftar / duplikat',
                    'name' => ucwords(strtolower($name)),
                    'npm' => $npm,
                    'role' => $role,
                    'semester' => $semester,
                    'password' => '',
                ];
                continue;
            }

            $rowHints = [];
            if ($dominantNpmLen > 0 && ctype_digit($npm) && strlen($npm) !== $dominantNpmLen) {
                $rowHints[] = 'Panjang NPM ' . strlen($npm) . ' digit (standar kelas ' . $dominantNpmLen . ' digit)';
            }
            if (!ctype_digit($npm) && preg_match('/\d/', $npm) && preg_match('/[OoIl]/', $npm)) {
                $rowHints[] = 'NPM memuat huruf O/I/l di antara angka, periksa akurasi OCR';
            }
            if (preg_match('/\d/', $name) || preg_match('/\s[A-Za-z]$/', $name)) {
                $rowHints[] = 'Periksa kelengkapan nama agar tidak terpotong';
            }
            if (!empty($rowHints)) {
                $rowWarningsFound++;
            }

            $seenBatchNpm[$npmLower] = true;
            $seenBatchName[$nameLower] = true;
            $readyCount++;

            $validatedRows[] = [
                'index' => $idx,
                'status' => 'ready',
                'reason' => !empty($rowHints) ? implode('; ', $rowHints) : 'Siap didaftarkan',
                'has_warning' => !empty($rowHints),
                'name' => ucwords(strtolower($name)),
                'npm' => $npm,
                'role' => $role,
                'semester' => $semester,
                'password' => strlen($password) >= 6 ? $password : '',
            ];
        }

        $batchWarnings = [];
        if ($readyCount === 0) {
            $batchWarnings[] = 'Tidak ada akun mahasiswa baru yang siap didaftarkan.';
        }
        if ($rowWarningsFound > 0) {
            $batchWarnings[] = $rowWarningsFound . ' baris memiliki catatan verifikasi Nama/NPM. Anda dapat mengedit langsung di tabel sebelum menyimpan.';
        }

        return [
            'kind' => 'batch_users',
            'title' => 'Draft Pendaftaran Akun Mahasiswa',
            'data' => [
                'semester' => $activeSemester,
            ],
            'rows' => $validatedRows,
            'stats' => [
                'total' => count($validatedRows),
                'ready' => $readyCount,
                'skip' => $skipCount,
                'error' => $errorCount,
            ],
            'warnings' => $batchWarnings,
            'force_confidence_cap' => $rowWarningsFound > 0 ? 'medium' : null,
        ];
    }

    private function detectSpreadsheetColumnsDeterministic(array $headers, string $userRole): array
    {
        $cols = [
            'name' => null,
            'npm' => null,
            'weeks' => null,
            'week_1' => null,
            'week_2' => null,
            'week_3' => null,
            'week_4' => null,
            'amount' => null,
            'type' => null,
            'date' => null,
            'description' => null,
            'month' => null,
            'year' => null,
            'role' => null,
            'semester' => null,
            'password' => null,
        ];

        foreach ($headers as $idx => $h) {
            $norm = strtolower(preg_replace('/[^a-z0-9]+/i', '_', trim((string) $h)));
            $norm = trim((string) $norm, '_');

            if ($cols['npm'] === null && preg_match('/^(?:npm|nim|no_mahasiswa|nomor_pokok)$/', $norm)) {
                $cols['npm'] = $idx;
            } elseif ($cols['name'] === null && preg_match('/^(?:nama|nama_lengkap|nama_mahasiswa|mahasiswa|name|student)$/', $norm)) {
                $cols['name'] = $idx;
            } elseif ($cols['week_1'] === null && preg_match('/^(?:m1|mg1|mg_1|minggu1|minggu_1|w1|week_1)$/', $norm)) {
                $cols['week_1'] = $idx;
            } elseif ($cols['week_2'] === null && preg_match('/^(?:m2|mg2|mg_2|minggu2|minggu_2|w2|week_2)$/', $norm)) {
                $cols['week_2'] = $idx;
            } elseif ($cols['week_3'] === null && preg_match('/^(?:m3|mg3|mg_3|minggu3|minggu_3|w3|week_3)$/', $norm)) {
                $cols['week_3'] = $idx;
            } elseif ($cols['week_4'] === null && preg_match('/^(?:m4|mg4|mg_4|minggu4|minggu_4|w4|week_4)$/', $norm)) {
                $cols['week_4'] = $idx;
            } elseif ($cols['weeks'] === null && preg_match('/^(?:minggu|weeks|week|pekan|minggu_ke|jumlah_minggu)$/', $norm)) {
                $cols['weeks'] = $idx;
            } elseif ($cols['amount'] === null && preg_match('/^(?:nominal|jumlah|total|amount|bayar|harga|uang|rp|rupiah)$/', $norm)) {
                $cols['amount'] = $idx;
            } elseif ($cols['type'] === null && preg_match('/^(?:jenis|tipe|type|kategori|arus|mutasi)$/', $norm)) {
                $cols['type'] = $idx;
            } elseif ($cols['date'] === null && preg_match('/^(?:tanggal|tgl|date|waktu)$/', $norm)) {
                $cols['date'] = $idx;
            } elseif ($cols['description'] === null && preg_match('/^(?:keterangan|deskripsi|uraian|catatan|description|keperluan)$/', $norm)) {
                $cols['description'] = $idx;
            } elseif ($cols['month'] === null && preg_match('/^(?:bulan|bln|month)$/', $norm)) {
                $cols['month'] = $idx;
            } elseif ($cols['year'] === null && preg_match('/^(?:tahun|thn|year)$/', $norm)) {
                $cols['year'] = $idx;
            } elseif ($cols['role'] === null && preg_match('/^(?:role|peran|jabatan)$/', $norm)) {
                $cols['role'] = $idx;
            } elseif ($cols['semester'] === null && preg_match('/^(?:semester|smt)$/', $norm)) {
                $cols['semester'] = $idx;
            } elseif ($cols['password'] === null && preg_match('/^(?:password|sandi|kata_sandi)$/', $norm)) {
                $cols['password'] = $idx;
            }
        }

        if ($userRole === 'bendahara') {
            $hasStudentCol = ($cols['name'] !== null || $cols['npm'] !== null);
            $hasWeeksCol = ($cols['weeks'] !== null || $cols['week_1'] !== null || $cols['week_2'] !== null || $cols['week_3'] !== null || $cols['week_4'] !== null);

            if ($hasStudentCol && ($hasWeeksCol || $cols['amount'] !== null) && $cols['type'] === null) {
                return ['kind' => 'daftar_iuran', 'columns' => $cols, 'needs_ai' => false];
            }
            if ($cols['amount'] !== null && ($cols['description'] !== null || $cols['type'] !== null)) {
                return ['kind' => 'daftar_transaksi', 'columns' => $cols, 'needs_ai' => false];
            }
            return ['kind' => 'unknown', 'columns' => $cols, 'needs_ai' => true];
        }

        if ($cols['name'] !== null && $cols['npm'] !== null) {
            return ['kind' => 'daftar_mahasiswa', 'columns' => $cols, 'needs_ai' => false];
        }

        return ['kind' => 'unknown', 'columns' => $cols, 'needs_ai' => true];
    }

    private function mergeAiColumnMap(array $detMap, array $aiMap, string $userRole): array
    {
        $cols = $detMap['columns'];
        if (!empty($aiMap['columns']) && is_array($aiMap['columns'])) {
            foreach ($cols as $key => $existingIdx) {
                if ($existingIdx === null && isset($aiMap['columns'][$key]) && is_numeric($aiMap['columns'][$key])) {
                    $idx = (int) $aiMap['columns'][$key];
                    if ($idx >= 0) {
                        $cols[$key] = $idx;
                    }
                }
            }
        }

        $aiKind = (string) ($aiMap['detected_kind'] ?? 'unknown');
        $allowedKinds = $userRole === 'bendahara'
            ? ['daftar_iuran', 'daftar_transaksi']
            : ['daftar_mahasiswa'];

        $kind = in_array($aiKind, $allowedKinds, true) ? $aiKind : $detMap['kind'];
        if ($kind === 'unknown') {
            if ($userRole !== 'bendahara' && $cols['name'] !== null && $cols['npm'] !== null) {
                $kind = 'daftar_mahasiswa';
            } elseif ($userRole === 'bendahara' && ($cols['name'] !== null || $cols['npm'] !== null)) {
                $kind = 'daftar_iuran';
            } elseif ($userRole === 'bendahara' && $cols['amount'] !== null) {
                $kind = 'daftar_transaksi';
            }
        }

        return ['kind' => $kind, 'columns' => $cols, 'needs_ai' => false];
    }

    private function mapSpreadsheetToDuesRows(array $rows, array $cols): array
    {
        $mapped = [];
        foreach ($rows as $row) {
            $weeks = [];
            for ($w = 1; $w <= 4; $w++) {
                $colIdx = $cols['week_' . $w] ?? null;
                if ($colIdx !== null && isset($row[$colIdx])) {
                    $cell = strtolower(trim((string) $row[$colIdx]));
                    if (in_array($cell, ['1', 'ya', 'yes', 'v', 'x', 'lunas', 'paid', 'true', 'ok', 'sudah'], true) || (is_numeric($cell) && (float) $cell >= 500)) {
                        $weeks[] = $w;
                    }
                }
            }

            if (empty($weeks) && $cols['weeks'] !== null && isset($row[$cols['weeks']])) {
                $weeks = $this->normalizeWeeksInput($row[$cols['weeks']]);
            }

            $mapped[] = [
                'name' => $cols['name'] !== null ? ($row[$cols['name']] ?? '') : '',
                'npm' => $cols['npm'] !== null ? ($row[$cols['npm']] ?? '') : '',
                'weeks' => $weeks,
                'amount' => $cols['amount'] !== null ? ($row[$cols['amount']] ?? 0) : 0,
                'month' => $cols['month'] !== null ? $this->parseMonthValue($row[$cols['month']] ?? null) : null,
                'year' => $cols['year'] !== null ? (int) ($row[$cols['year']] ?? 0) : null,
            ];
        }

        return $mapped;
    }

    private function mapSpreadsheetToTransactionRows(array $rows, array $cols): array
    {
        $mapped = [];
        foreach ($rows as $row) {
            $mapped[] = [
                'type' => $cols['type'] !== null ? ($row[$cols['type']] ?? 'pengeluaran') : 'pengeluaran',
                'amount' => $cols['amount'] !== null ? ($row[$cols['amount']] ?? 0) : 0,
                'date' => $cols['date'] !== null ? ($row[$cols['date']] ?? '') : '',
                'description' => $cols['description'] !== null ? ($row[$cols['description']] ?? '') : '',
            ];
        }

        return $mapped;
    }

    private function mapSpreadsheetToUserRows(array $rows, array $cols, string $activeSemester): array
    {
        $mapped = [];
        foreach ($rows as $row) {
            $mapped[] = [
                'name' => $cols['name'] !== null ? ($row[$cols['name']] ?? '') : '',
                'npm' => $cols['npm'] !== null ? ($row[$cols['npm']] ?? '') : '',
                'role' => $cols['role'] !== null ? ($row[$cols['role']] ?? 'mahasiswa') : 'mahasiswa',
                'semester' => $cols['semester'] !== null ? ($row[$cols['semester']] ?? $activeSemester) : $activeSemester,
                'password' => $cols['password'] !== null ? ($row[$cols['password']] ?? '') : '',
            ];
        }

        return $mapped;
    }

    private function resolveSelectedRowIndices(array $rows, array $overrides): array
    {
        if (isset($overrides['selected_indices']) && is_array($overrides['selected_indices'])) {
            $indices = [];
            foreach ($overrides['selected_indices'] as $val) {
                $i = (int) $val;
                if (isset($rows[$i])) {
                    $indices[] = $i;
                }
            }
            return array_values(array_unique($indices));
        }

        return array_keys($rows);
    }

    private function formatClientDraft(array $draft): array
    {
        $clientRows = [];
        foreach ($draft['rows'] as $row) {
            // Never expose raw passwords back to client JSON.
            $copy = $row;
            if (isset($copy['password'])) {
                $copy['has_custom_password'] = $copy['password'] !== '';
                unset($copy['password']);
            }
            $clientRows[] = $copy;
        }

        return [
            'draft_id' => $draft['draft_id'],
            'kind' => $draft['kind'],
            'title' => $draft['title'],
            'document_type' => $draft['document_type'],
            'confidence' => $draft['confidence'],
            'summary' => $draft['summary'],
            'source' => $draft['source'],
            'verification_passes' => (int) ($draft['verification_passes'] ?? 1),
            'validation_checks' => is_array($draft['validation_checks'] ?? null) ? $draft['validation_checks'] : [],
            'original_name' => $draft['original_name'],
            'is_image' => $draft['is_image'],
            'preview_url' => $draft['is_image'] && !empty($draft['temp_path'])
                ? route('chatbot.draft.preview', ['draftId' => $draft['draft_id']])
                : null,
            'duplicate_file' => $draft['duplicate_file'],
            'warnings' => $draft['warnings'],
            'lens_highlights' => $draft['lens_highlights'],
            'semester' => $draft['semester'],
            'dues_rate' => $draft['dues_rate'],
            'current_balance' => $draft['current_balance'],
            'data' => $draft['data'],
            'rows' => $clientRows,
            'dues_rows' => is_array($draft['dues_rows'] ?? null) ? $draft['dues_rows'] : [],
            'tx_rows' => is_array($draft['tx_rows'] ?? null) ? $draft['tx_rows'] : [],
            'stats' => $draft['stats'],
            'students_options' => $draft['students_options'],
            'expires_in_seconds' => max(0, (int) $draft['expires_at'] - time()),
        ];
    }

    private function findPreviousFileHashMatch(?string $fileHash, ?string $normalizedHash): ?AuditLog
    {
        if (!$fileHash && !$normalizedHash) {
            return null;
        }

        $recentLogs = AuditLog::whereIn('source', ['chatbot_file', 'chatbot_lens'])
            ->latest('id')
            ->limit(200)
            ->get();

        foreach ($recentLogs as $log) {
            $details = is_array($log->details) ? $log->details : [];
            $loggedHash = $details['file_hash'] ?? null;
            $loggedNorm = $details['normalized_hash'] ?? null;

            if (($fileHash && $loggedHash === $fileHash) || ($normalizedHash && $loggedNorm === $normalizedHash)) {
                return $log;
            }
        }

        return null;
    }

    private function findStudentByQuery(string $query, $cachedUsers = null): ?User
    {
        $clean = strtolower(trim($query));
        if ($clean === '') {
            return null;
        }

        $all = $cachedUsers !== null ? $cachedUsers : User::all();
        $normQuery = $this->normalizePersonName($clean);

        // 1. Exact name, normalized name, or exact NPM match.
        foreach ($all as $u) {
            if (
                strtolower($u->name) === $clean
                || $this->normalizePersonName($u->name) === $normQuery
                || ($u->npm && strtolower((string) $u->npm) === $clean)
            ) {
                return $u;
            }
        }

        // 2. Direct substring match (only if unique and length >= 4).
        if (strlen($normQuery) >= 4) {
            $subMatches = [];
            foreach ($all as $u) {
                $uNorm = $this->normalizePersonName($u->name);
                if (
                    strpos($uNorm, $normQuery) !== false
                    || ($u->npm && stripos((string) $u->npm, $clean) !== false)
                ) {
                    $subMatches[] = $u;
                }
            }
            if (count($subMatches) === 1) {
                return $subMatches[0];
            }
        }

        // 3. Smart abbreviated / initial name matching (e.g. "M. Alwan S", "Nur M Arya N", "Octoryo Qof. S.").
        $qTokens = array_values(array_filter(explode(' ', $normQuery), function ($t) {
            return $t !== '';
        }));
        if (empty($qTokens)) {
            return null;
        }

        $genericTokens = ['m', 'moh', 'muh', 'moch', 'muhammad', 'muhamad', 'mohammad', 'nur', 'dwi', 'tri', 'adi', 'putra', 'putri', 'sri'];
        $bestUser = null;
        $bestScore = 0.0;
        $secondScore = 0.0;

        foreach ($all as $u) {
            $uNorm = $this->normalizePersonName($u->name);
            $uTokens = array_values(array_filter(explode(' ', $uNorm), function ($t) {
                return $t !== '';
            }));
            if (empty($uTokens)) {
                continue;
            }

            $matchedCount = 0;
            $distinctiveMatches = 0;
            $longUnmatched = 0;
            $usedIdx = [];

            foreach ($qTokens as $qt) {
                $matchedIdx = null;
                foreach ($uTokens as $ui => $ut) {
                    if (isset($usedIdx[$ui])) {
                        continue;
                    }
                    if ($this->nameTokensMatch($qt, $ut)) {
                        $matchedIdx = $ui;
                        break;
                    }
                }

                if ($matchedIdx !== null) {
                    $usedIdx[$matchedIdx] = true;
                    $matchedCount++;
                    if (strlen($qt) >= 3 && !in_array($qt, $genericTokens, true)) {
                        $distinctiveMatches++;
                    }
                } elseif (strlen($qt) >= 3) {
                    $longUnmatched++;
                }
            }

            // Require at least 1 distinctive full token match and zero unmatched long tokens (when 2+ tokens).
            if ($distinctiveMatches === 0 || ($longUnmatched > 0 && count($qTokens) >= 2)) {
                continue;
            }

            $ratio = $matchedCount / max(1, count($qTokens));
            if ($ratio < 0.75) {
                continue;
            }

            $score = ($distinctiveMatches * 3.0) + ($ratio * 2.0) - (abs(count($uTokens) - count($qTokens)) * 0.15);
            if ($score > $bestScore) {
                $secondScore = $bestScore;
                $bestScore = $score;
                $bestUser = $u;
            } elseif ($score > $secondScore) {
                $secondScore = $score;
            }
        }

        if ($bestUser !== null && $bestScore >= 4.0 && ($bestScore - $secondScore) >= 0.4) {
            return $bestUser;
        }

        return null;
    }

    private function normalizePersonName(string $name): string
    {
        $s = strtolower(trim($name));
        $s = str_replace(["'", '`', '’', '‘'], '', $s);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        return trim((string) preg_replace('/\s+/', ' ', (string) $s));
    }

    private function nameTokensMatch(string $queryTok, string $userTok): bool
    {
        if ($queryTok === $userTok) {
            return true;
        }

        // Common Indonesian Muhammad/Mohamad abbreviations: "m", "moh", "muh", "moch".
        if (in_array($queryTok, ['m', 'moh', 'muh', 'moch'], true) && strpos($userTok, 'm') === 0) {
            return true;
        }

        // Single-letter initial matches any token starting with that letter.
        if (strlen($queryTok) === 1 && strpos($userTok, $queryTok) === 0) {
            return true;
        }

        // Shortened token prefix (e.g. "qof" matches "qofar" or "qofiq").
        if (strlen($queryTok) >= 2 && strpos($userTok, $queryTok) === 0) {
            return true;
        }

        // Small spelling variants (e.g. "akhmad" vs "ahmad", "alvian" vs "alfian", "syafii" vs "syafii").
        if (strlen($queryTok) >= 4 && strlen($userTok) >= 4 && levenshtein($queryTok, $userTok) <= 1) {
            return true;
        }

        return false;
    }

    private function getPaidWeeksForStudent(int $studentId, string $semester, int $month, int $year): array
    {
        return DuesPayment::where('user_id', $studentId)
            ->where('semester', $semester)
            ->where('month', $month)
            ->where('year', $year)
            ->where('status', 'lunas')
            ->pluck('week_number')
            ->map(function ($w) {
                return (int) $w;
            })
            ->toArray();
    }

    private function detectDominantClassNpmLength(): int
    {
        $lengths = [];
        foreach (User::whereNotNull('npm')->pluck('npm') as $npm) {
            $clean = trim((string) $npm);
            if (ctype_digit($clean) && strlen($clean) >= 5) {
                $len = strlen($clean);
                $lengths[$len] = ($lengths[$len] ?? 0) + 1;
            }
        }
        if (empty($lengths)) {
            return 0;
        }
        arsort($lengths);
        return (int) array_key_first($lengths);
    }

    private function getSemesterBalance(string $semester): float
    {
        $in = (float) KasTransaction::where('semester', $semester)->where('type', 'pemasukan')->sum('amount');
        $out = (float) KasTransaction::where('semester', $semester)->where('type', 'pengeluaran')->sum('amount');
        return $in - $out;
    }

    private function getAllSemestersBalance(): float
    {
        $in = (float) KasTransaction::where('type', 'pemasukan')->sum('amount');
        $out = (float) KasTransaction::where('type', 'pengeluaran')->sum('amount');
        return $in - $out;
    }

    /**
     * Map historical dates to the matching academic semester so 2025 records do not mix into Semester 5 (June 2026+).
     */
    private function resolveSemesterForDate(?string $isoDate, string $activeSemester): string
    {
        if (!$isoDate || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $isoDate)) {
            return $activeSemester;
        }

        $activeNum = AcademicService::parseSemesterNumber($activeSemester);
        if ($activeNum === 5) {
            if ($isoDate >= '2026-06-01') {
                return 'Semester 5';
            }
            if ($isoDate >= '2025-09-01') {
                return 'Semester 4';
            }
            if ($isoDate >= '2025-02-01') {
                return 'Semester 2';
            }
            return 'Semester 1';
        }

        $year = (int) substr($isoDate, 0, 4);
        $currentYear = (int) date('Y');
        if ($activeNum >= 2 && $year < $currentYear) {
            return 'Semester ' . ($activeNum - 1);
        }

        return $activeSemester;
    }

    private function visionRowsUseDateMatrix(array $rows): bool
    {
        foreach ($rows as $r) {
            if (is_array($r) && !empty($r['dates']) && is_array($r['dates'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalize Vision JSON output for buku_kas_gabungan or date-column daftar_iuran into the unified ledger format.
     */
    private function buildVisionLedgerAnalysis(array $rows, array $visionTransactions, int $duesRate): array
    {
        $footerNames = ['total', 'all', 'jumlah', 'subtotal', 'grand_total', 'saldo', 'pengeluaran', 'pemasukan'];
        $students = [];
        $allDateCols = [];
        $matrixTotal = 0;

        foreach (array_slice($rows, 0, self::MAX_BATCH_ITEMS) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $normName = trim((string) preg_replace('/[^a-z0-9]+/i', '_', strtolower($name)), '_');
            if ($name === '' || in_array($normName, $footerNames, true)) {
                continue;
            }

            $npm = trim((string) ($row['npm'] ?? ''));
            $payments = [];
            $rawDates = is_array($row['dates'] ?? null) ? $row['dates'] : [];

            foreach ($rawDates as $dStr) {
                $parsed = $this->ledgerAnalyzer->parseFlexibleDate((string) $dStr, false);
                if ($parsed === null) {
                    continue;
                }
                $allDateCols[$parsed['date']] = $parsed;
                $payments[] = [
                    'date' => $parsed['date'],
                    'month' => (int) $parsed['month'],
                    'year' => (int) $parsed['year'],
                    'week' => (int) $parsed['week'],
                    'amount' => $duesRate,
                    'raw_header' => (string) $dStr,
                ];
            }

            // Fallback if Vision emitted weeks + month/year instead of dates array.
            if (empty($payments) && !empty($row['weeks'])) {
                $weeks = $this->normalizeWeeksInput($row['weeks']);
                $mo = (int) ($row['month'] ?? now()->month);
                $yr = (int) ($row['year'] ?? now()->year);
                foreach ($weeks as $wk) {
                    $day = min(28, max(1, ($wk * 7) - 3));
                    $iso = sprintf('%04d-%02d-%02d', $yr, $mo, $day);
                    $allDateCols[$iso] = ['date' => $iso, 'year' => $yr, 'month' => $mo, 'week' => $wk, 'raw' => $iso];
                    $payments[] = [
                        'date' => $iso,
                        'month' => $mo,
                        'year' => $yr,
                        'week' => $wk,
                        'amount' => $duesRate,
                        'raw_header' => $iso,
                    ];
                }
            }

            $studentTotal = count($payments) * $duesRate;
            $matrixTotal += $studentTotal;
            $students[] = [
                'name' => $name,
                'npm' => $npm,
                'payments' => $payments,
                'total_amount' => $studentTotal,
            ];
        }

        $hasPivotDues = !empty($students);
        $mergedTx = [];
        $dedupCount = 0;
        $notes = [];

        foreach (array_slice($visionTransactions, 0, self::MAX_BATCH_ITEMS) as $tx) {
            if (!is_array($tx)) {
                continue;
            }
            $rawType = strtolower(trim((string) ($tx['type'] ?? 'pengeluaran')));
            $type = in_array($rawType, ['pemasukan', 'masuk', 'in', 'debit', 'income'], true) ? 'pemasukan' : 'pengeluaran';
            $amt = $this->parseAmount($tx['amount'] ?? 0);
            if ($amt > 0 && $amt < 1000) {
                // Defensive thousands shorthand normalization if Vision omitted the x1000 scale on a mini-table.
                $amt *= 1000;
            }
            if ($amt < 500) {
                continue;
            }

            $parsedDate = $this->ledgerAnalyzer->parseFlexibleDate((string) ($tx['date'] ?? ''), false);
            $dateIso = $parsedDate ? $parsedDate['date'] : date('Y-m-d');
            $desc = substr(trim((string) ($tx['description'] ?? '')), 0, 200);
            if ($desc === '') {
                $desc = $type === 'pengeluaran' ? 'Pengeluaran kas' : 'Pemasukan kas';
            }

            $matchedIdx = null;
            foreach ($mergedTx as $idx => $existing) {
                if (
                    $existing['date'] === $dateIso
                    && $existing['type'] === $type
                    && (int) round($existing['amount']) === (int) round($amt)
                ) {
                    $matchedIdx = $idx;
                    break;
                }
            }

            if ($matchedIdx !== null) {
                $dedupCount++;
                if (stripos($mergedTx[$matchedIdx]['description'], $desc) === false && stripos($desc, $mergedTx[$matchedIdx]['description']) === false) {
                    $mergedTx[$matchedIdx]['description'] = substr($mergedTx[$matchedIdx]['description'] . ' / ' . $desc, 0, 180);
                }
                continue;
            }

            $normDesc = trim((string) preg_replace('/[^a-z0-9]+/i', '_', strtolower($desc)), '_');
            $isGenericDuesInflow = $hasPivotDues
                && $type === 'pemasukan'
                && (!empty($tx['is_dues_summary']) || in_array($normDesc, ['kas', 'uang_kas', 'iuran', 'iuran_kas', 'kas_kelas', 'all'], true));

            $mergedTx[] = [
                'type' => $type,
                'amount' => (int) round($amt),
                'date' => $dateIso,
                'description' => $desc,
                'default_checked' => !$isGenericDuesInflow,
                'optional_reason' => $isGenericDuesInflow
                    ? 'Opsional: kemungkinan sudah tercakup di matriks iuran atas (centang jika pemasukan terpisah)'
                    : null,
            ];
        }

        if ($dedupCount > 0) {
            $notes[] = "{$dedupCount} transaksi identik antar sub-tabel otomatis digabung agar tidak tercatat ganda.";
        }

        return [
            'has_pivot_dues' => $hasPivotDues,
            'has_transactions' => !empty($mergedTx),
            'dues_block' => $hasPivotDues ? [
                'date_columns' => array_values($allDateCols),
                'students' => $students,
                'matrix_total_amount' => $matrixTotal,
            ] : null,
            'transactions' => $mergedTx,
            'skipped_recap_rows' => [],
            'reported_balance' => null,
            'notes' => $notes,
        ];
    }

    private function parseAmount($raw): float
    {
        if (is_int($raw) || is_float($raw)) {
            return max(0.0, (float) $raw);
        }

        $str = strtolower(trim((string) $raw));
        if ($str === '') {
            return 0.0;
        }

        if (preg_match('/^([\d.,]+)\s*(?:rb|ribu|k)$/', $str, $m)) {
            $num = (float) str_replace(',', '.', str_replace('.', '', $m[1]));
            return $num * 1000;
        }

        $str = preg_replace('/[^0-9.,]/', '', $str);
        if ($str === '') {
            return 0.0;
        }

        // Indonesian format: 50.000 or 50.000,00.
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $str)) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $str)) {
            $str = str_replace(',', '', $str);
        } elseif (strpos($str, ',') !== false && strpos($str, '.') === false) {
            $str = str_replace(',', '.', $str);
        }

        return max(0.0, (float) $str);
    }

    private function parseDateString(string $raw): ?string
    {
        $parsed = $this->ledgerAnalyzer->parseFlexibleDate($raw, false);
        return $parsed ? $parsed['date'] : null;
    }

    private function isDateWithinAllowedRange(string $date): bool
    {
        return $date >= '2024-01-01' && $date <= '2028-12-31';
    }

    private function parseMonthValue($raw): ?int
    {
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }
        if (is_numeric($raw)) {
            $m = (int) $raw;
            return ($m >= 1 && $m <= 12) ? $m : null;
        }
        $map = [
            'januari' => 1, 'jan' => 1, 'februari' => 2, 'feb' => 2,
            'maret' => 3, 'mar' => 3, 'april' => 4, 'apr' => 4,
            'mei' => 5, 'juni' => 6, 'jun' => 6, 'juli' => 7, 'jul' => 7,
            'agustus' => 8, 'agu' => 8, 'agt' => 8, 'september' => 9, 'sep' => 9,
            'oktober' => 10, 'okt' => 10, 'november' => 11, 'nov' => 11,
            'desember' => 12, 'des' => 12,
        ];
        $lower = strtolower(trim((string) $raw));
        return $map[$lower] ?? null;
    }

    private function normalizeWeeksInput($raw): array
    {
        $weeks = [];
        if (is_array($raw)) {
            foreach ($raw as $item) {
                $w = (int) $item;
                if ($w >= 1 && $w <= 4) {
                    $weeks[] = $w;
                }
            }
        } elseif (is_string($raw) || is_numeric($raw)) {
            $str = strtolower(trim((string) $raw));
            if (in_array($str, ['lunas', 'semua', 'full', '4 minggu', 'sebulan'], true)) {
                return [1, 2, 3, 4];
            }
            if (preg_match('/^([1-4])\s*(?:-|s\/d|sampai)\s*([1-4])$/', $str, $m)) {
                $weeks = range(min((int) $m[1], (int) $m[2]), max((int) $m[1], (int) $m[2]));
            } elseif (preg_match_all('/[1-4]/', $str, $m)) {
                foreach ($m[0] as $d) {
                    $weeks[] = (int) $d;
                }
            }
        }

        $weeks = array_values(array_unique($weeks));
        sort($weeks);
        return $weeks;
    }

    private function normalizeSemester(string $raw): ?string
    {
        if (in_array($raw, AcademicService::SEMESTERS, true)) {
            return $raw;
        }
        if (preg_match('/([1-8])/', $raw, $m)) {
            $candidate = 'Semester ' . $m[1];
            if (in_array($candidate, AcademicService::SEMESTERS, true)) {
                return $candidate;
            }
        }
        return null;
    }

    private function isRoleAllowed(string $role): bool
    {
        return in_array($role, ['admin', 'ketua', 'bendahara'], true);
    }

    private function isKindAllowedForRole(string $kind, string $role): bool
    {
        if ($role === 'bendahara') {
            return in_array($kind, ['single_transaction', 'single_dues', 'batch_dues', 'batch_transactions', 'batch_combined_kas'], true);
        }
        if (in_array($role, ['admin', 'ketua'], true)) {
            return $kind === 'batch_users';
        }
        return false;
    }

    private function storeDraft(array $draft): void
    {
        Cache::put($this->draftCacheKey($draft['draft_id']), $draft, self::DRAFT_TTL_SECONDS);
    }

    private function forgetDraft(array $draft): void
    {
        Cache::forget($this->draftCacheKey($draft['draft_id']));
        $this->fileParser->deleteQuarantineFile($draft['temp_path'] ?? null);
    }

    private function draftCacheKey(string $draftId): string
    {
        return 'chatbot_doc_draft_' . $draftId;
    }

    private function isValidUuid(string $value): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value);
    }
}
