<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DuesPayment;
use App\Models\KasTransaction;
use App\Models\User;

class DatabaseBackupService
{
    /**
     * Resolve whether a requested backup scope is authorized for the given live role.
     * Returns the canonical scope ('full', 'accounts', or 'kas') or null if unauthorized.
     */
    public function resolveAuthorizedScope(string $liveRole, string $requestedScope = 'auto'): ?string
    {
        $req = strtolower(trim($requestedScope));
        if ($req === '' || $req === 'auto') {
            if ($liveRole === 'admin') {
                return 'full';
            }
            if ($liveRole === 'ketua') {
                return 'accounts';
            }
            if ($liveRole === 'bendahara') {
                return 'kas';
            }
            return null;
        }

        if ($liveRole === 'admin' && in_array($req, ['full', 'accounts'], true)) {
            return $req;
        }
        if ($liveRole === 'ketua' && $req === 'accounts') {
            return 'accounts';
        }
        if ($liveRole === 'bendahara' && $req === 'kas') {
            return 'kas';
        }

        return null;
    }

    /**
     * Build a role-scoped, credential-free JSON backup payload with SHA-256 integrity hash.
     */
    public function buildBackupPayload(User $actor, string $scope): array
    {
        $activeSemester = AcademicService::getActiveSemester();
        $duesRate = AcademicService::getDuesRatePerWeek();
        $data = [
            'settings' => [
                'active_semester' => $activeSemester,
                'kelas_label' => AcademicService::getKelasLabel($activeSemester),
                'tahun_ajaran' => AcademicService::getTahunAjaran($activeSemester),
                'dues_rate_per_week' => $duesRate,
            ],
        ];
        $counts = [];

        if ($scope === 'full' || $scope === 'accounts') {
            $activeUsers = User::orderBy('id', 'asc')
                ->get(['id', 'name', 'npm', 'email', 'role', 'semester', 'status_akademik', 'tahun_ajaran', 'created_at', 'updated_at'])
                ->map(function ($u) {
                    return [
                        'id' => (int) $u->id,
                        'name' => (string) $u->name,
                        'npm' => (string) $u->npm,
                        'email' => (string) $u->email,
                        'role' => (string) $u->role,
                        'semester' => (string) $u->semester,
                        'status_akademik' => (string) ($u->status_akademik ?: 'Aktif'),
                        'tahun_ajaran' => (string) ($u->tahun_ajaran ?: ''),
                        'created_at' => $u->created_at ? $u->created_at->toIso8601String() : null,
                        'updated_at' => $u->updated_at ? $u->updated_at->toIso8601String() : null,
                    ];
                })
                ->values()
                ->toArray();

            $deletedUsers = User::onlyTrashed()
                ->orderBy('deleted_at', 'desc')
                ->get(['id', 'name', 'npm', 'email', 'role', 'semester', 'status_akademik', 'tahun_ajaran', 'created_at', 'updated_at', 'deleted_at'])
                ->map(function ($u) {
                    return [
                        'id' => (int) $u->id,
                        'name' => (string) $u->name,
                        'npm' => (string) $u->npm,
                        'email' => (string) $u->email,
                        'role' => (string) $u->role,
                        'semester' => (string) $u->semester,
                        'status_akademik' => (string) ($u->status_akademik ?: 'Aktif'),
                        'tahun_ajaran' => (string) ($u->tahun_ajaran ?: ''),
                        'created_at' => $u->created_at ? $u->created_at->toIso8601String() : null,
                        'updated_at' => $u->updated_at ? $u->updated_at->toIso8601String() : null,
                        'deleted_at' => $u->deleted_at ? $u->deleted_at->toIso8601String() : null,
                    ];
                })
                ->values()
                ->toArray();

            $data['users_active'] = $activeUsers;
            $data['users_deleted'] = $deletedUsers;
            $counts['users_active'] = count($activeUsers);
            $counts['users_deleted'] = count($deletedUsers);
        }

        if ($scope === 'full' || $scope === 'kas') {
            $activeTx = KasTransaction::with('user')
                ->orderBy('date', 'asc')
                ->orderBy('id', 'asc')
                ->get()
                ->map(function ($tx) {
                    return $this->serializeTransaction($tx, false);
                })
                ->values()
                ->toArray();

            $deletedTx = KasTransaction::onlyTrashed()
                ->with('user')
                ->orderBy('deleted_at', 'desc')
                ->get()
                ->map(function ($tx) {
                    return $this->serializeTransaction($tx, true);
                })
                ->values()
                ->toArray();

            $activeDues = DuesPayment::with('user')
                ->orderBy('year', 'asc')
                ->orderBy('month', 'asc')
                ->orderBy('week_number', 'asc')
                ->get()
                ->map(function ($dp) {
                    return $this->serializeDues($dp, false);
                })
                ->values()
                ->toArray();

            $deletedDues = DuesPayment::onlyTrashed()
                ->with('user')
                ->orderBy('deleted_at', 'desc')
                ->get()
                ->map(function ($dp) {
                    return $this->serializeDues($dp, true);
                })
                ->values()
                ->toArray();

            $data['kas_transactions_active'] = $activeTx;
            $data['kas_transactions_deleted'] = $deletedTx;
            $data['dues_payments_active'] = $activeDues;
            $data['dues_payments_deleted'] = $deletedDues;
            $counts['kas_transactions_active'] = count($activeTx);
            $counts['kas_transactions_deleted'] = count($deletedTx);
            $counts['dues_payments_active'] = count($activeDues);
            $counts['dues_payments_deleted'] = count($deletedDues);
        }

        // Scoped audit logs (credential-free, capped to recent 250 entries)
        $auditQuery = AuditLog::latest('id')->take(250);
        if ($scope === 'kas') {
            $auditQuery->whereIn('action', [
                'catat_transaksi', 'edit_transaksi', 'hapus_transaksi', 'pulihkan_transaksi',
                'bayar_iuran', 'batal_iuran', 'batalkan_iuran', 'atur_tarif_iuran', 'atur_tarif',
                'ekspor_excel', 'unduh_backup_database',
            ]);
        } elseif ($scope === 'accounts') {
            $auditQuery->whereIn('action', [
                'tambah_akun', 'ubah_identitas_akun', 'ubah_role', 'ubah_akademik',
                'ubah_semester_aktif', 'kenaikan_semester', 'reset_password',
                'hapus_akun', 'pulihkan_akun', 'unduh_backup_database',
            ]);
        }

        $auditEntries = $auditQuery->get()->map(function ($log) {
            return [
                'id' => (int) $log->id,
                'action' => (string) $log->action,
                'description' => (string) $log->description,
                'actor_name' => (string) $log->user_name,
                'actor_role' => (string) $log->user_role,
                'actor_npm' => (string) ($log->user_npm ?: ''),
                'source' => (string) $log->source,
                'created_at' => $log->created_at ? $log->created_at->toIso8601String() : null,
            ];
        })->values()->toArray();

        $data['audit_logs'] = $auditEntries;
        $counts['audit_logs'] = count($auditEntries);

        $dataJson = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $checksum = hash('sha256', (string) $dataJson);

        return [
            'metadata' => [
                'system' => 'Sistem Pengelolaan Kas S1 Informatika UPS Tegal',
                'backup_format_version' => '1.0',
                'scope' => $scope,
                'exported_by' => [
                    'name' => (string) $actor->name,
                    'npm' => (string) $actor->npm,
                    'role' => (string) $actor->role,
                ],
                'exported_at_wib' => date('d/m/Y H:i:s') . ' WIB',
                'exported_at_iso' => now()->toIso8601String(),
                'counts' => $counts,
                'integrity_sha256' => $checksum,
            ],
            'data' => $data,
        ];
    }

    private function serializeTransaction(KasTransaction $tx, bool $includeDeletedAt): array
    {
        $row = [
            'id' => (int) $tx->id,
            'user_id' => $tx->user_id ? (int) $tx->user_id : null,
            'user_name' => $tx->user ? (string) $tx->user->name : null,
            'user_npm' => $tx->user ? (string) $tx->user->npm : null,
            'type' => (string) $tx->type,
            'amount' => (float) $tx->amount,
            'date' => $tx->date ? $tx->date->format('Y-m-d') : null,
            'description' => (string) $tx->description,
            'semester' => (string) $tx->semester,
            'tahun_ajaran' => (string) ($tx->tahun_ajaran ?: ''),
            'proof_image' => $tx->proof_image ? (string) $tx->proof_image : null,
            'created_at' => $tx->created_at ? $tx->created_at->toIso8601String() : null,
            'updated_at' => $tx->updated_at ? $tx->updated_at->toIso8601String() : null,
        ];
        if ($includeDeletedAt) {
            $row['deleted_at'] = $tx->deleted_at ? $tx->deleted_at->toIso8601String() : null;
        }
        return $row;
    }

    private function serializeDues(DuesPayment $dp, bool $includeDeletedAt): array
    {
        $row = [
            'id' => (int) $dp->id,
            'user_id' => (int) $dp->user_id,
            'user_name' => $dp->user ? (string) $dp->user->name : null,
            'user_npm' => $dp->user ? (string) $dp->user->npm : null,
            'kas_transaction_id' => $dp->kas_transaction_id ? (int) $dp->kas_transaction_id : null,
            'semester' => (string) $dp->semester,
            'year' => (int) $dp->year,
            'month' => (int) $dp->month,
            'week_number' => (int) $dp->week_number,
            'status' => (string) ($dp->status ?: 'lunas'),
            'created_at' => $dp->created_at ? $dp->created_at->toIso8601String() : null,
        ];
        if ($includeDeletedAt) {
            $row['deleted_at'] = $dp->deleted_at ? $dp->deleted_at->toIso8601String() : null;
        }
        return $row;
    }
}
