<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AcademicService;
use App\Services\ChatbotDocumentCrudService;
use App\Services\ChatbotFileParserService;
use App\Services\GeminiVisionService;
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

        if ($user->role === 'mahasiswa' || !in_array($user->role, ['admin', 'ketua', 'bendahara'], true)) {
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
                'reply' => $visionResult['error'] ?? 'Gemini Vision gagal membaca dokumen.',
            ], 502);
        }

        $visionData = $visionResult['data'];
        if (!empty($visionData['prompt_injection_detected'])) {
            $this->fileParser->deleteQuarantineFile($ingested['temp_path'] ?? null);
            AuditLog::record(
                'chatbot_prompt_injection_blocked',
                'Dokumen ditolak oleh Gemini Vision karena mengandung indikasi prompt injection.',
                $user,
                'chatbot_file',
                ['original_name' => $ingested['original_name'], 'file_hash' => $ingested['file_hash'], 'ai_model' => $visionResult['model']]
            );

            return response()->json([
                'success' => false,
                'reply' => 'Dokumen ditolak oleh validator keamanan Gemini Vision karena mengandung instruksi mencurigakan di dalam berkas.',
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
                'reply' => 'Validasi Gemini Vision menolak berkas ini: ' . $reason,
            ], 422);
        }

        $draftResult = $this->crudService->buildDraftFromVision(
            $visionData,
            $ingested,
            $user,
            'chatbot_file',
            $visionResult['model']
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
            'ai_model' => $visionResult['model'],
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

        if ($user->role === 'mahasiswa' || !in_array($user->role, ['admin', 'ketua', 'bendahara'], true)) {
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
                'reply' => $visionResult['error'] ?? 'Gemini Vision tidak dapat merespons.',
            ], 502);
        }

        $visionData = $visionResult['data'];

        if (!empty($visionData['prompt_injection_detected'])) {
            $this->fileParser->deleteQuarantineFile($ingested['temp_path'] ?? null);
            AuditLog::record(
                'chatbot_prompt_injection_blocked',
                'Frame kamera Lens ditolak karena terdeteksi indikasi prompt injection.',
                $user,
                'chatbot_lens',
                ['file_hash' => $ingested['file_hash'], 'ai_model' => $visionResult['model']]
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
                    'ai_model' => $visionResult['model'],
                ]);
            }

            return response()->json([
                'success' => false,
                'detected' => false,
                'reply' => 'Dokumen belum terbaca valid oleh Gemini Vision: ' . $hint,
            ], 422);
        }

        $draftResult = $this->crudService->buildDraftFromVision(
            $visionData,
            $ingested,
            $user,
            'chatbot_lens',
            $visionResult['model']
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
            'ai_model' => $visionResult['model'],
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

        if ($user->role === 'mahasiswa' || !in_array($user->role, ['admin', 'ketua', 'bendahara'], true)) {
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
                'edited_rows',
            ]);

            $result = $this->crudService->confirmDraft($draftId, $user, $overrides);
            if (empty($result['success'])) {
                return response()->json([
                    'success' => false,
                    'reply' => $result['error'] ?? 'Gagal menyimpan draft.',
                    'action_executed' => false,
                ], (int) ($result['status'] ?? 422));
            }

            return response()->json([
                'success' => true,
                'reply' => $result['reply'],
                'action_executed' => !empty($result['action_executed']),
                'created_count' => (int) ($result['created_count'] ?? 1),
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
