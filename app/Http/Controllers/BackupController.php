<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\ChatbotSecurityGuardService;
use App\Services\DatabaseBackupService;
use Illuminate\Http\Request;

class BackupController extends Controller
{
    /**
     * Download role-scoped database backup JSON generated via Chatbot command.
     * - Super Admin: full (or accounts)
     * - Ketua Kelas: accounts
     * - Bendahara Kelas: kas
     * - Mahasiswa: 403 Forbidden
     */
    public function download(Request $request)
    {
        $user = $request->user() ?: auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Sesi login berakhir.'], 401);
        }

        $liveRole = app(ChatbotSecurityGuardService::class)->resolveLiveRole($user);
        $requestedScope = (string) $request->query('scope', 'auto');
        $backupService = app(DatabaseBackupService::class);
        $authorizedScope = $backupService->resolveAuthorizedScope($liveRole, $requestedScope);

        if ($authorizedScope === null) {
            AuditLog::record(
                'chatbot_crud_ilegal_diblokir',
                "Percobaan unduh backup database (scope: {$requestedScope}) ditolak untuk {$user->name} ({$user->npm}, role: {$liveRole})",
                $user,
                'chatbot',
                ['requested_scope' => $requestedScope, 'actual_role' => $liveRole, 'ip' => $request->ip()]
            );

            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak memiliki wewenang mengunduh backup database dengan cakupan tersebut.',
            ], 403);
        }

        $payload = $backupService->buildBackupPayload($user, $authorizedScope);
        $scopeTagMap = [
            'full' => 'Lengkap',
            'accounts' => 'Akun_Semester',
            'kas' => 'Kas_Iuran',
        ];
        $scopeTag = $scopeTagMap[$authorizedScope] ?? ucfirst($authorizedScope);
        $filename = "Backup_Database_{$scopeTag}_Informatika_UPS_" . date('Y-m-d_His') . '.json';

        AuditLog::record(
            'unduh_backup_database',
            "Mengunduh backup database ({$scopeTag}) format JSON via Chatbot",
            $user,
            'chatbot',
            [
                'scope' => $authorizedScope,
                'counts' => $payload['metadata']['counts'] ?? [],
                'integrity_sha256' => $payload['metadata']['integrity_sha256'] ?? null,
            ]
        );

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
