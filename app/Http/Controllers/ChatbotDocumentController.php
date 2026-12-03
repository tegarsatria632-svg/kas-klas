<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AcademicService;
use App\Services\ChatbotDocumentCrudService;
use App\Services\ChatbotFileParserService;
use App\Services\ChatbotSecurityGuardService;
use App\Services\DataSyncService;
use App\Services\GeminiVisionService;
use App\Services\InputSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ChatbotDocumentController extends Controller
{
    /** @var ChatbotFileParserService */
    private $fileParser;

    /** @var GeminiVisionService */
    private $geminiVision;

    /** @var ChatbotDocumentCrudService */
    private $crudService;

    public function __construct(
        ChatbotFileParserService $fileParser,
        GeminiVisionService $geminiVision,
        ChatbotDocumentCrudService $crudService
    ) {
        $this->fileParser = $fileParser;
        $this->geminiVision = $geminiVision;
        $this->crudService = $crudService;
    }

    /**
     * Handle uploaded receipt images, PDFs, or CSV/XLSX spreadsheets for officer roles only.
     */
    public function upload(Request $request)
    {
        $user = $request->user() ?: auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'reply' => 'Sesi login berakhir. Silakan masuk kembali.'], 401);
        }

        $secGuard = app(ChatbotSecurityGuardService::class);
        $liveRole = $secGuard->resolveLiveRole($user);
        if ($liveRole === 'mahasiswa' || !in_array($liveRole, ['admin', 'ketua', 'bendahara'], true)) {
            AuditLog::record(
                'chatbot_crud_ilegal_diblokir',
                "Percobaan akses unggah berkas dokumen oleh {$user->name} ({$user->npm}, role: {$liveRole}) ditolak",
                $user,
                'chatbot_file',
                ['endpoint' => 'upload', 'actual_role' => $liveRole, 'ip' => $request->ip()]
            );
            return response()->json([
                'success' => false,
                'reply' => 'Fitur unggah berkas dan pemindai dokumen tidak tersedia untuk role Mahasiswa.',
            ], 403);
        }

        if ($blockResponse = $this->checkUserBlocked($user)) {
            return $blockResponse;
        }

        $request->validate([
            'file' => ['required', 'file', 'max:4096'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [
            'file.required' => 'Pilih berkas yang akan diunggah terlebih dahulu.',
            'file.max' => 'Ukuran berkas maksimal 4 MB.',
            'note.max' => 'Catatan tambahan maksimal 300 karakter.',
        ]);

        $note = trim((string) $request->input('note', ''));
        if ($note !== '' && InputSecurityService::detectMaliciousInput($note) !== null) {
            AuditLog::record(
                'chatbot_script_blocked',
                'Catatan unggahan dokumen ditolak karena pola skrip/injeksi: ' . InputSecurityService::safeAuditSnippet($note, 100),
                $user,
                'chatbot_file',
                ['reason' => InputSecurityService::detectMaliciousInput($note)]
            );

            return response()->json([
                'success' => false,
                'reply' => 'Catatan ditolak karena mengandung pola skrip atau kode tidak aman.',
            ], 422);
        }

        if ($note !== '') {
            $noteViolation = $secGuard->inspectMessage($note, $user);
            if ($noteViolation !== null && in_array($noteViolation['type'], ['role_impersonation', 'proxy_authority_spoof', 'jailbreak_override', 'privilege_escalation'], true)) {
                AuditLog::record(
                    $noteViolation['audit_action'],
                    'Catatan unggahan dokumen ditolak karena indikasi impersonasi/override: ' . InputSecurityService::safeAuditSnippet($note, 120),
                    $user,
                    'chatbot_file',
                    ['violation_type' => $noteViolation['type'], 'actual_role' => $liveRole, 'claimed_role' => $noteViolation['claimed_role']]
                );

                return response()->json([
                    'success' => false,
                    'reply' => 'Unggahan ditolak oleh sistem keamanan karena catatan mengandung klaim identitas/wewenang tidak sah atau perintah override.',
                ], 403);
            }
        }

        $ingested = $this->fileParser->ingestUploadedFile($request->file('file'), (int) $user->id);
        if (empty($ingested['success'])) {
            return response()->json([
                'success' => false,
                'reply' => $ingested['error'] ?? 'Berkas gagal diproses.',
            ], 422);
        }

        if ($ingested['kind'] === 'spreadsheet') {
            if (!empty($ingested['injection_detected'])) {
                AuditLog::record(
                    'chatbot_prompt_injection_blocked',
                    'Unggahan spreadsheet diblokir karena mengandung indikasi prompt injection.',
                    $user,
                    'chatbot_file',
                    ['original_name' => $ingested['original_name'], 'file_hash' => $ingested['file_hash']]
                );

                return response()->json([
                    'success' => false,
                    'reply' => 'Berkas ditolak oleh sistem keamanan karena mengandung pola perintah tidak sah.',
                ], 422);
            }

            $draftResult = $this->crudService->buildDraftFromSpreadsheet($ingested, $user, $this->geminiVision);
            if (empty($draftResult['success'])) {
                return response()->json([
                    'success' => false,
                    'reply' => $draftResult['error'] ?? 'Spreadsheet gagal dibaca.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'reply' => $draftResult['draft']['summary'],
                'draft' => $draftResult['draft'],
                'action_executed' => false,
            ]);
        }

        // Image or PDF route: validate and extract via Gemini Vision.
        $visionResult = $this->geminiVision->analyzeDocument(
            $ingested['binary'],
            $ingested['mime'],
            $user->role,
            $note,
            false,
            $this->buildVisionContext($user->role)
        );

        if (empty($visionResult['success'])) {
            $this->fileParser->deleteQuarantineFile($ingested['temp_path'] ?? null);
            return response()->json([
                'success' => false,
                'reply' => $visionResult['error'] ?? 'Sistem validasi dokumen gagal membaca berkas. Silakan coba unggah ulang.',
            ], 502);
        }

        $visionData = $visionResult['data'];
        if (!empty($visionData['prompt_injection_detected'])) {
            $this->fileParser->deleteQuarantineFile($ingested['temp_path'] ?? null);
            AuditLog::record(
                'chatbot_prompt_injection_blocked',
                'Dokumen ditolak oleh sistem keamanan karena mengandung indikasi prompt injection.',
                $user,
                'chatbot_file',
                ['original_name' => $ingested['original_name'], 'file_hash' => $ingested['file_hash']]
            );

            return response()->json([
                'success' => false,
                'reply' => 'Dokumen ditolak oleh sistem validasi keamanan karena mengandung instruksi mencurigakan di dalam berkas.',
            ], 422);
        }

        if (empty($visionData['is_valid_document'])) {
            $this->fileParser->deleteQuarantineFile($ingested['temp_path'] ?? null);
            $reason = $visionData['rejection_reason']
                ?: ($user->role === 'bendahara'
                    ? 'Gambar atau berkas tidak terbaca sebagai nota belanja, bukti transfer, atau daftar kas yang valid.'
                    : 'Gambar atau berkas tidak terbaca sebagai daftar mahasiswa dengan Nama dan NPM yang jelas.');

            return response()->json([
                'success' => false,
                'reply' => 'Dokumen belum terbaca valid: ' . $reason,
            ], 422);
        }

        $draftResult = $this->crudService->buildDraftFromVision(
            $visionData,
            $ingested,
            $user,
            'chatbot_file',
            'document-validator'
        );

        if (empty($draftResult['success'])) {
            return response()->json([
                'success' => false,
                'reply' => $draftResult['error'] ?? 'Draft tidak dapat dibuat dari dokumen ini.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'reply' => $draftResult['draft']['summary'],
            'draft' => $draftResult['draft'],
            'action_executed' => false,
        ]);
    }

    /**
     * Live Google Lens style camera scanner endpoint backed by Gemini Vision.
     */
    public function lensScan(Request $request)
    {
        $user = $request->user() ?: auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'reply' => 'Sesi login berakhir.'], 401);
        }

        $secGuard = app(ChatbotSecurityGuardService::class);
        $liveRole = $secGuard->resolveLiveRole($user);
        if ($liveRole === 'mahasiswa' || !in_array($liveRole, ['admin', 'ketua', 'bendahara'], true)) {
            AuditLog::record(
                'chatbot_crud_ilegal_diblokir',
                "Percobaan akses pemindai kamera oleh {$user->name} ({$user->npm}, role: {$liveRole}) ditolak",
                $user,
                'chatbot_lens',
                ['endpoint' => 'lensScan', 'actual_role' => $liveRole, 'ip' => $request->ip()]
            );
            return response()->json([
                'success' => false,
                'reply' => 'Fitur pemindai kamera langsung tidak tersedia untuk role Mahasiswa.',
            ], 403);
        }

        if ($blockResponse = $this->checkUserBlocked($user)) {
            return $blockResponse;
        }

        $request->validate([
            'image_data' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:300'],
            'mode' => ['nullable', 'in:auto,manual'],
        ]);

        $mode = (string) $request->input('mode', 'manual');
        $note = trim((string) $request->input('note', ''));
        if ($note !== '' && InputSecurityService::detectMaliciousInput($note) !== null) {
            AuditLog::record(
                'chatbot_script_blocked',
                'Catatan pemindaian kamera ditolak karena pola skrip/injeksi: ' . InputSecurityService::safeAuditSnippet($note, 100),
                $user,
                'chatbot_lens',
                ['reason' => InputSecurityService::detectMaliciousInput($note)]
            );

            return response()->json([
                'success' => false,
                'detected' => false,
                'reply' => 'Catatan ditolak karena mengandung pola skrip atau kode tidak aman.',
            ], 422);
        }

        if ($note !== '') {
            $noteViolation = $secGuard->inspectMessage($note, $user);
            if ($noteViolation !== null && in_array($noteViolation['type'], ['role_impersonation', 'proxy_authority_spoof', 'jailbreak_override', 'privilege_escalation'], true)) {
                AuditLog::record(
                    $noteViolation['audit_action'],
                    'Catatan pemindaian kamera ditolak karena indikasi impersonasi/override: ' . InputSecurityService::safeAuditSnippet($note, 120),
                    $user,
                    'chatbot_lens',
                    ['violation_type' => $noteViolation['type'], 'actual_role' => $liveRole, 'claimed_role' => $noteViolation['claimed_role']]
                );

                return response()->json([
                    'success' => false,
                    'detected' => false,
                    'reply' => 'Pemindaian ditolak oleh sistem keamanan karena catatan mengandung klaim identitas/wewenang tidak sah.',
                ], 403);
            }
        }

        $ingested = $this->fileParser->ingestCameraDataUrl((string) $request->input('image_data'), (int) $user->id);
        if (empty($ingested['success'])) {
            return response()->json([
                'success' => false,
                'detected' => false,
                'reply' => $ingested['error'] ?? 'Tangkapan kamera tidak valid.',
            ], 422);
        }

        $visionResult = $this->geminiVision->analyzeDocument(
            $ingested['binary'],
            $ingested['mime'],
            $user->role,
            $note,
            $mode === 'auto',
            $this->buildVisionContext($user->role)
        );

        if (empty($visionResult['success'])) {
            $this->fileParser->deleteQuarantineFile($ingested['temp_path'] ?? null);
            return response()->json([
                'success' => false,
                'detected' => false,
                'reply' => $visionResult['error'] ?? 'Sistem validasi dokumen sedang tidak merespons. Silakan coba beberapa saat lagi.',
            ], 502);
        }

        $visionData = $visionResult['data'];

        if (!empty($visionData['prompt_injection_detected'])) {
            $this->fileParser->deleteQuarantineFile($ingested['temp_path'] ?? null);
            AuditLog::record(
                'chatbot_prompt_injection_blocked',
                'Tangkapan kamera ditolak karena terdeteksi indikasi prompt injection.',
                $user,
                'chatbot_lens',
                ['file_hash' => $ingested['file_hash']]
            );

            return response()->json([
                'success' => false,
                'detected' => false,
                'reply' => 'Dokumen ditolak karena mengandung instruksi mencurigakan.',
            ], 422);
        }

        if (empty($visionData['is_valid_document'])) {
            $this->fileParser->deleteQuarantineFile($ingested['temp_path'] ?? null);
            $hint = $visionData['rejection_reason']
                ?: 'Arahkan kamera lebih dekat dan pastikan teks dokumen terlihat terang dan fokus.';

            if ($mode === 'auto') {
                return response()->json([
                    'success' => true,
                    'detected' => false,
                    'hint' => $hint,
                ]);
            }

            return response()->json([
                'success' => false,
                'detected' => false,
                'reply' => 'Dokumen belum terbaca valid: ' . $hint,
            ], 422);
        }

        $draftResult = $this->crudService->buildDraftFromVision(
            $visionData,
            $ingested,
            $user,
            'chatbot_lens',
            'document-validator'
        );

        if (empty($draftResult['success'])) {
            return response()->json([
                'success' => false,
                'detected' => false,
                'reply' => $draftResult['error'] ?? 'Draft tidak dapat dibuat dari tangkapan kamera.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'detected' => true,
            'reply' => $draftResult['draft']['summary'],
            'draft' => $draftResult['draft'],
            'action_executed' => false,
        ]);
    }

    /**
     * Stream a quarantined preview image strictly to its authenticated owner.
     */
    public function previewFile(Request $request, string $draftId)
    {
        $user = $request->user() ?: auth()->user();
        if (!$user || $user->role === 'mahasiswa') {
            abort(403);
        }

        $draft = $this->crudService->getOwnedDraft($draftId, $user);
        if (!$draft || empty($draft['is_image']) || empty($draft['temp_path'])) {
            abort(404);
        }

        $tempPath = $draft['temp_path'];
        if (!$this->fileParser->isSafeQuarantinePath($tempPath) || !Storage::disk('local')->exists($tempPath)) {
            abort(404);
        }

        $bytes = Storage::disk('local')->get($tempPath);
        $mime = in_array($draft['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)
            ? $draft['mime']
            : 'image/jpeg';

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Confirm an editable draft and commit CRUD changes atomically.
     */
    public function confirmDraft(Request $request, string $draftId)
    {
        $user = $request->user() ?: auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'reply' => 'Sesi login berakhir.'], 401);
        }

        $liveRole = app(ChatbotSecurityGuardService::class)->resolveLiveRole($user);
        if ($liveRole === 'mahasiswa' || !in_array($liveRole, ['admin', 'ketua', 'bendahara'], true)) {
            AuditLog::record(
                'chatbot_crud_ilegal_diblokir',
                "Percobaan konfirmasi draft '{$draftId}' oleh {$user->name} ({$user->npm}, role: {$liveRole}) ditolak",
                $user,
                'chatbot_draft',
                ['draft_id' => $draftId, 'actual_role' => $liveRole, 'ip' => $request->ip()]
            );
            return response()->json(['success' => false, 'reply' => 'Akses ditolak.'], 403);
        }

        try {
            $overrides = $request->only([
                'type',
                'amount',
                'date',
                'description',
                'student_id',
                'weeks',
                'month',
                'year',
                'selected_indices',
                'selected_dues_indices',
                'selected_tx_indices',
                'student_overrides',
                'edited_rows',
            ]);

            if (isset($overrides['description']) && is_string($overrides['description']) && InputSecurityService::hasUnsafeMarkup($overrides['description'])) {
                AuditLog::record(
                    'chatbot_script_blocked',
                    'Keterangan draft ditolak karena karakter/skrip tidak aman: ' . InputSecurityService::safeAuditSnippet($overrides['description'], 100),
                    $user,
                    'chatbot_draft',
                    ['draft_id' => $draftId, 'field' => 'description']
                );

                return response()->json([
                    'success' => false,
                    'reply' => 'Keterangan draft mengandung karakter atau pola skrip yang tidak diizinkan.',
                    'action_executed' => false,
                ], 422);
            }

            if (isset($overrides['edited_rows']) && is_array($overrides['edited_rows'])) {
                foreach ($overrides['edited_rows'] as $rowEdit) {
                    if (!is_array($rowEdit)) {
                        continue;
                    }
                    foreach (['name', 'npm', 'description'] as $fieldKey) {
                        if (isset($rowEdit[$fieldKey]) && is_string($rowEdit[$fieldKey]) && InputSecurityService::hasUnsafeMarkup($rowEdit[$fieldKey])) {
                            AuditLog::record(
                                'chatbot_script_blocked',
                                'Edit baris draft ditolak karena karakter/skrip tidak aman: ' . InputSecurityService::safeAuditSnippet($rowEdit[$fieldKey], 100),
                                $user,
                                'chatbot_draft',
                                ['draft_id' => $draftId, 'field' => $fieldKey]
                            );

                            return response()->json([
                                'success' => false,
                                'reply' => 'Isian baris draft mengandung karakter atau pola skrip yang tidak diizinkan.',
                                'action_executed' => false,
                            ], 422);
                        }
                    }
                }
            }

            $result = $this->crudService->confirmDraft($draftId, $user, $overrides);
            if (empty($result['success'])) {
                return response()->json([
                    'success' => false,
                    'reply' => $result['error'] ?? 'Gagal menyimpan draft.',
                    'action_executed' => false,
                ], (int) ($result['status'] ?? 422));
            }

            $executed = !empty($result['action_executed']);
            return response()->json([
                'success' => true,
                'reply' => $result['reply'],
                'action_executed' => $executed,
                'created_count' => (int) ($result['created_count'] ?? 1),
                'sync_version' => $executed ? DataSyncService::getVersionToken($user) : null,
            ]);
        } catch (\Throwable $e) {
            Log::error('Chatbot document confirm error: ' . $e->getMessage(), [
                'draft_id' => $draftId,
                'user_id' => $user->id,
                'user_role' => $user->role,
            ]);

            return response()->json([
                'success' => false,
                'reply' => 'Terjadi kendala saat menyimpan data ke database. Perubahan dibatalkan agar data tetap aman.',
                'action_executed' => false,
            ], 500);
        }
    }

    /**
     * Discard an unconfirmed draft and delete its temporary file.
     */
    public function cancelDraft(Request $request, string $draftId)
    {
        $user = $request->user() ?: auth()->user();
        if (!$user || $user->role === 'mahasiswa') {
            return response()->json(['success' => false, 'reply' => 'Akses ditolak.'], 403);
        }

        $result = $this->crudService->cancelDraft($draftId, $user);

        return response()->json([
            'success' => true,
            'reply' => $result['reply'],
            'action_executed' => false,
        ]);
    }

    private function checkUserBlocked(User $user)
    {
        $blockKey = 'chatbot_blocked_user_' . $user->id;
        if (!Cache::has($blockKey)) {
            return null;
        }

        $blockUntil = (int) Cache::get($blockKey);
        $remainingSeconds = max(1, $blockUntil - time());
        $remainingMinutes = ceil($remainingSeconds / 60);

        return response()->json([
            'success' => false,
            'is_blocked' => true,
            'remaining_seconds' => $remainingSeconds,
            'reply' => "Akses chatbot akun Anda sedang diblokir sementara ({$remainingMinutes} menit tersisa).",
        ], 403);
    }

    private function buildVisionContext(string $userRole): array
    {
        $context = [
            'today' => date('Y-m-d'),
            'dues_rate' => AcademicService::getDuesRatePerWeek(),
            'active_semester' => AcademicService::getActiveSemester(),
            'expected_npm_hint' => $this->buildExpectedNpmHint(),
        ];

        if ($userRole === 'bendahara') {
            $context['students'] = User::orderBy('name')
                ->limit(60)
                ->get(['name', 'npm'])
                ->map(function ($u) {
                    return ['name' => $u->name, 'npm' => $u->npm];
                })
                ->toArray();
        }

        return $context;
    }

    private function buildExpectedNpmHint(): string
    {
        $npms = User::whereNotNull('npm')->pluck('npm')->toArray();
        $lengths = [];
        $prefixes = [];
        foreach ($npms as $npm) {
            $clean = trim((string) $npm);
            if (preg_match('/^\d{5,20}$/', $clean)) {
                $len = strlen($clean);
                $lengths[$len] = ($lengths[$len] ?? 0) + 1;
                $pref = substr($clean, 0, 4);
                $prefixes[$pref] = ($prefixes[$pref] ?? 0) + 1;
            }
        }
        if (empty($lengths)) {
            return '';
        }
        arsort($lengths);
        $dominantLen = (int) array_key_first($lengths);
        arsort($prefixes);
        $dominantPrefix = (string) array_key_first($prefixes);

        return "{$dominantLen} digit angka (umumnya diawali {$dominantPrefix})";
    }
}
