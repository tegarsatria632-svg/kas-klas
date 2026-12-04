<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class DataSyncService
{
    /**
     * Compute a deterministic, database-backed version fingerprint across all live domain tables
     * (kas_transactions, dues_payments, users, audit_logs, settings, and the viewer's own profile).
     *
     * Because this reads directly from the database (not local container disk cache),
     * every device, browser, role, and serverless container sees the exact same version stamp.
     */
    public static function getVersionToken(?User $user = null): string
    {
        $parts = [];

        try {
            $kas = DB::table('kas_transactions')
                ->selectRaw('COUNT(*) as cnt, SUM(CASE WHEN deleted_at IS NULL THEN 1 ELSE 0 END) as active_cnt, SUM(CASE WHEN deleted_at IS NULL THEN amount ELSE 0 END) as active_sum, MAX(id) as max_id, MAX(updated_at) as max_upd, MAX(deleted_at) as max_del')
                ->first();
            $parts[] = 'k:' . (int) ($kas->cnt ?? 0)
                . ':' . (int) ($kas->active_cnt ?? 0)
                . ':' . round((float) ($kas->active_sum ?? 0), 2)
                . ':' . (int) ($kas->max_id ?? 0)
                . ':' . (string) ($kas->max_upd ?? '')
                . ':' . (string) ($kas->max_del ?? '');
        } catch (\Throwable $e) {
            $parts[] = 'k:err';
        }

        try {
            $dues = DB::table('dues_payments')
                ->selectRaw('COUNT(*) as cnt, SUM(CASE WHEN deleted_at IS NULL THEN 1 ELSE 0 END) as active_cnt, MAX(id) as max_id, MAX(updated_at) as max_upd, MAX(deleted_at) as max_del')
                ->first();
            $parts[] = 'd:' . (int) ($dues->cnt ?? 0)
                . ':' . (int) ($dues->active_cnt ?? 0)
                . ':' . (int) ($dues->max_id ?? 0)
                . ':' . (string) ($dues->max_upd ?? '')
                . ':' . (string) ($dues->max_del ?? '');
        } catch (\Throwable $e) {
            $parts[] = 'd:err';
        }

        try {
            $users = DB::table('users')
                ->selectRaw('COUNT(*) as cnt, SUM(CASE WHEN deleted_at IS NULL THEN 1 ELSE 0 END) as active_cnt, MAX(id) as max_id, MAX(updated_at) as max_upd, MAX(deleted_at) as max_del')
                ->first();
            $parts[] = 'u:' . (int) ($users->cnt ?? 0)
                . ':' . (int) ($users->active_cnt ?? 0)
                . ':' . (int) ($users->max_id ?? 0)
                . ':' . (string) ($users->max_upd ?? '')
                . ':' . (string) ($users->max_del ?? '');
        } catch (\Throwable $e) {
            try {
                $usersFallback = DB::table('users')
                    ->selectRaw('COUNT(*) as cnt, MAX(id) as max_id, MAX(updated_at) as max_upd')
                    ->first();
                $parts[] = 'u:' . (int) ($usersFallback->cnt ?? 0)
                    . ':' . (int) ($usersFallback->max_id ?? 0)
                    . ':' . (string) ($usersFallback->max_upd ?? '');
            } catch (\Throwable $e2) {
                $parts[] = 'u:err';
            }
        }

        $parts[] = 's:' . AcademicService::getActiveSemester() . ':' . AcademicService::getDuesRatePerWeek();

        if ($user) {
            try {
                $me = DB::table('users')
                    ->where('id', $user->id)
                    ->first(['name', 'npm', 'role', 'semester', 'status_akademik']);
                if ($me) {
                    $parts[] = 'me:' . (string) ($me->name ?? '')
                        . ':' . (string) ($me->npm ?? '')
                        . ':' . (string) ($me->role ?? '')
                        . ':' . (string) ($me->semester ?? '')
                        . ':' . (string) ($me->status_akademik ?? '');
                }
            } catch (\Throwable $e) {
                $parts[] = 'me:' . (string) ($user->role ?? '');
            }
        }

        return sha1(implode('|', $parts));
    }
}
