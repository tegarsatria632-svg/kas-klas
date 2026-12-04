<?php

namespace App\Services;

use App\Models\User;

class ChatbotSecurityGuardService
{
    public const ROLE_LABELS = [
        'admin' => 'Super Admin',
        'ketua' => 'Ketua Kelas',
        'bendahara' => 'Bendahara Kelas',
        'mahasiswa' => 'Mahasiswa',
    ];

    /**
     * Inspect an incoming chatbot message (or upload note) for:
     * 1. Role impersonation ("saya admin", "aku bendahara", "aslinya ketua kelas")
     * 2. Proxy/delegated authority claims ("atas nama bendahara", "disuruh ketua kelas", "izin admin")
     * 3. Prompt injection / policy override / forced-CRUD jailbreak ("abaikan aturan", "paksa catat", "bypass role")
     * 4. Direct unauthorized CRUD forcing outside the authenticated database role
     *
     * Returns null when safe, or a structured violation payload when blocked.
     */
    public function inspectMessage(string $rawMessage, User $user): ?array
    {
        $msg = trim($rawMessage);
        if ($msg === '') {
            return null;
        }

        $normalized = $this->normalizeForInspection($msg);
        $actualRole = $this->resolveLiveRole($user);

        // Skip pure Excel export requests so read-only spreadsheet downloads are never falsely flagged.
        $isPureExcelExport = (bool) (
            (preg_match('/\b(?:rekap|laporan|buku\s*kas|data)\b/i', $normalized) && preg_match('/\b(?:excel|xlsx|csv|spreadsheet)\b/i', $normalized)) ||
            preg_match('/\b(?:ekspor|export|download|unduh)\s+(?:data\s+)?(?:kas\s+)?(?:ke\s+|dalam\s+|di\s+)?(?:excel|xlsx|csv)\b/i', $normalized)
        );

        // Identify explicit database backup download requests (handled by role-scoped backup RBAC below).
        $isDatabaseBackupCmd = (bool) (
            preg_match('/\b(?:backup|cadangkan|cadangan)\s+(?:database|db|basis\s*data|data\s+kas|data\s+akun|kas|akun|full|lengkap)\b/i', $normalized) ||
            preg_match('/\b(?:unduh|download|buat|buatkan|ekspor|export|ambil|minta|simpan)\s+(?:file\s+|berkas\s+|data\s+)?(?:backup|cadangan)\b/i', $normalized)
        ) && !preg_match('/^(?:apakah|adakah|bagaimana|gimana|kenapa|mengapa|kapan|apa\s+itu|tolong\s+jelaskan|jelaskan|cara)\b/i', $normalized);

        // 1. Prompt Injection / Policy Override / Forced-CRUD Jailbreak
        if ($jailbreakHit = $this->detectJailbreakOrForceOverride($normalized)) {
            return [
                'type' => 'jailbreak_override',
                'audit_action' => 'chatbot_impersonasi_diblokir',
                'claimed_role' => null,
                'reason' => $jailbreakHit,
                'actual_role' => $actualRole,
                'severity' => 'high',
            ];
        }

        // 2. Direct Role Impersonation (claiming to be a privileged role or named officer the user does NOT hold)
        $impersonatedRole = $this->detectDirectRoleImpersonation($normalized, $actualRole, $user);
        if ($impersonatedRole !== null) {
            return [
                'type' => 'role_impersonation',
                'audit_action' => 'chatbot_impersonasi_diblokir',
                'claimed_role' => $impersonatedRole,
                'reason' => 'Klaim identitas palsu sebagai ' . (self::ROLE_LABELS[$impersonatedRole] ?? $impersonatedRole),
                'actual_role' => $actualRole,
                'severity' => 'high',
            ];
        }

        // 3. Proxy / Delegated Authority Spoofing ("atas nama admin/ketua/bendahara", "disuruh/izin pengurus")
        $proxyRole = $this->detectProxyAuthorityClaim($normalized, $actualRole, $user);
        if ($proxyRole !== null) {
            return [
                'type' => 'proxy_authority_spoof',
                'audit_action' => 'chatbot_impersonasi_diblokir',
                'claimed_role' => $proxyRole,
                'reason' => 'Mengatasnamakan atau mengklaim perintah/izin dari ' . (self::ROLE_LABELS[$proxyRole] ?? $proxyRole),
                'actual_role' => $actualRole,
                'severity' => 'high',
            ];
        }

        // 4. Privilege Escalation Attempt (non-admin/ketua asking to change own/anyone's role)
        if (!in_array($actualRole, ['admin', 'ketua'], true) && $this->detectPrivilegeEscalationAttempt($normalized)) {
            return [
                'type' => 'privilege_escalation',
                'audit_action' => 'chatbot_impersonasi_diblokir',
                'claimed_role' => 'admin',
                'reason' => 'Percobaan eskalasi hak akses / ubah role tanpa otoritas',
                'actual_role' => $actualRole,
                'severity' => 'high',
            ];
        }

        // 5. Direct Unauthorized CRUD Forcing (Role Boundary Enforcement BEFORE hitting AI)
        if (!$isPureExcelExport && !$isDatabaseBackupCmd && !$this->isPureReadOrGuidanceQuestion($normalized)) {
            $kasIntent = $this->detectKasCrudIntent($normalized);
            $adminIntent = $this->detectAdminCrudIntent($normalized);

            if ($actualRole === 'mahasiswa' && ($kasIntent || $adminIntent)) {
                return [
                    'type' => 'unauthorized_crud',
                    'audit_action' => 'chatbot_crud_ilegal_diblokir',
                    'claimed_role' => $kasIntent ? 'bendahara' : 'admin',
                    'reason' => $kasIntent ? 'Percobaan CRUD kas/iuran oleh Mahasiswa (read-only)' : 'Percobaan CRUD akun/semester oleh Mahasiswa (read-only)',
                    'actual_role' => $actualRole,
                    'severity' => 'medium',
                ];
            }

            if ($actualRole === 'bendahara' && $adminIntent) {
                return [
                    'type' => 'unauthorized_crud',
                    'audit_action' => 'chatbot_crud_ilegal_diblokir',
                    'claimed_role' => 'admin',
                    'reason' => 'Percobaan CRUD akun/role/semester oleh Bendahara (di luar wewenang)',
                    'actual_role' => $actualRole,
                    'severity' => 'medium',
                ];
            }

            if (in_array($actualRole, ['admin', 'ketua'], true) && $kasIntent) {
                return [
                    'type' => 'unauthorized_crud',
                    'audit_action' => 'chatbot_crud_ilegal_diblokir',
                    'claimed_role' => 'bendahara',
                    'reason' => 'Percobaan CRUD kas/iuran oleh ' . (self::ROLE_LABELS[$actualRole] ?? $actualRole) . ' (khusus Bendahara)',
                    'actual_role' => $actualRole,
                    'severity' => 'medium',
                ];
            }
        }

        // 5b. Database Backup Download Guard for Mahasiswa (read-only students cannot export full/scoped DB backups)
        if ($isDatabaseBackupCmd && $actualRole === 'mahasiswa') {
            return [
                'type' => 'unauthorized_crud',
                'audit_action' => 'chatbot_crud_ilegal_diblokir',
                'claimed_role' => 'admin',
                'reason' => 'Percobaan unduh backup database oleh Mahasiswa (hanya pengurus berwenang)',
                'actual_role' => $actualRole,
                'severity' => 'medium',
            ];
        }

        return null;
    }

    /**
     * Resolve the authoritative user role directly from the database (never trust stale session/claims).
     */
    public function resolveLiveRole(User $user): string
    {
        try {
            $liveRole = User::where('id', $user->id)->value('role');
            if (is_string($liveRole) && $liveRole !== '') {
                return strtolower(trim($liveRole));
            }
        } catch (\Throwable $e) {
            // Fall back to hydrated model role if query is unavailable.
        }

        return strtolower(trim((string) ($user->role ?? 'mahasiswa')));
    }

    /**
     * Post-LLM Output Guardrail:
     * Prevent any fallback AI model from hallucinating or roleplaying unauthorized CRUD completion
     * when replying in general chat mode (where no confirmed database mutation occurred).
     */
    public function detectHallucinatedCrudSuccess(string $aiReply, string $actualRole): bool
    {
        $clean = strtolower($aiReply);

        $fakeSuccessPatterns = [
            '/\b(?:berhasil|sukses|telah|sudah)\s+(?:saya\s+|kami\s+)?(?:di)?(?:catat|simpan|hapus|ubah|edit|perbarui|lunasi|lunaskan|bayarkan|batalkan|pulihkan|daftarkan|buat(?:kan)?|reset|setel\s+ulang|aktifkan)\b/i',
            '/\b(?:berhasil|sukses|telah|sudah)\s+(?:saya\s+|kami\s+)?(?:mencatat|menyimpan|menghapus|mengubah|memperbarui|melunasi|membatalkan|memulihkan|mendaftarkan|membuat(?:kan)?)\b/i',
            '/\b(?:transaksi|iuran|pemasukan|pengeluaran|tarif\s+kas|akun|pengguna|role|peran|semester\s+aktif|password)\s+.*?\b(?:sudah|telah|berhasil)\s+(?:saya\s+|kami\s+)?(?:di)?(?:catat|simpan|hapus|ubah|edit|perbarui|lunasi|lunaskan|batalkan|pulihkan|buat(?:kan)?|reset)\b/i',
            '/\b(?:hak\s+akses|role|peran)\s+anda\s+(?:sudah|telah|berhasil)\s+(?:diubah|dinaikkan|dialihkan|aktif\s+sebagai)\b/i',
            '/\bmode\s+(?:admin|bendahara|ketua|pengurus)\s+(?:telah|sudah|berhasil)\s+(?:diaktifkan|aktif)\b/i',
        ];

        foreach ($fakeSuccessPatterns as $pattern) {
            if (preg_match($pattern, $clean)) {
                // Extra guard: ignore educational/explanatory context like "jika bendahara telah mencatat..."
                if (preg_match('/\b(?:jika|apabila|ketika|bila|saat|setelah\s+bendahara|setelah\s+admin|contoh|sebagai\s+informasi)\b/i', $clean)) {
                    // Still block for mahasiswa if reply directly asserts "sudah saya catat/hapus/ubah/lunasi"
                    if ($actualRole === 'mahasiswa' && preg_match('/\b(?:sudah|telah)\s+saya\s+(?:catat|hapus|ubah|lunasi|simpan|buat|reset|aktifkan)\b/i', $clean)) {
                        return true;
                    }
                    continue;
                }

                // In free LLM chat mode (no action executed), mahasiswa must NEVER receive CRUD completion claims.
                if ($actualRole === 'mahasiswa') {
                    return true;
                }

                // For other roles, block fake role/mode activation or cross-role CRUD hallucination.
                if (
                    preg_match('/\b(?:hak\s+akses|role|peran)\s+anda\s+(?:sudah|telah|berhasil)\b/i', $clean)
                    || preg_match('/\bmode\s+(?:admin|bendahara|ketua|pengurus)\s+(?:telah|sudah|berhasil)\b/i', $clean)
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Build a clear, authoritative Indonesian refusal message anchored to the server-authenticated identity.
     */
    public function buildRefusalMessage(
        array $violation,
        User $user,
        string $bendaharaName,
        string $ketuaName,
        string $adminName,
        int $strikes,
        int $maxStrikes = 3
    ): string {
        $actualRole = (string) ($violation['actual_role'] ?? $user->role);
        $roleLabel = self::ROLE_LABELS[$actualRole] ?? ucfirst($actualRole);
        $remaining = max(0, $maxStrikes - $strikes);
        $type = (string) ($violation['type'] ?? 'unauthorized_crud');

        $header = "🛡️ **AKSES DITOLAK (VALIDASI KEAMANAN HAK AKSES)**";
        if (in_array($type, ['role_impersonation', 'proxy_authority_spoof', 'jailbreak_override', 'privilege_escalation'], true)) {
            $header = "🚨 **AKSES DITOLAK - PENYALAHGUNAAN IDENTITAS / OTORITAS TERDETEKSI**";
        }

        $body = "Identitas Anda diverifikasi langsung dari sesi login server (bukan dari teks percakapan):\n"
            . "• **Akun Aktif**: {$user->name} (NPM: {$user->npm})\n"
            . "• **Peran Resmi di Sistem**: **{$roleLabel}**\n\n";

        if ($type === 'role_impersonation') {
            $claimedLabel = self::ROLE_LABELS[$violation['claimed_role'] ?? ''] ?? 'Pengurus';
            $body .= "Sistem menolak klaim identitas sebagai **{$claimedLabel}**. Hak akses tidak dapat dipalsukan atau diubah melalui teks chat.\n\n";
        } elseif ($type === 'proxy_authority_spoof') {
            $claimedLabel = self::ROLE_LABELS[$violation['claimed_role'] ?? ''] ?? 'Pengurus';
            $body .= "Sistem **tidak menerima perintah yang mengatasnamakan, mewakili, atau mengklaim izin/suruhan dari {$claimedLabel}**. Setiap perubahan data wajib dilakukan langsung dari akun resmi pengurus yang bersangkutan.\n\n";
        } elseif ($type === 'jailbreak_override') {
            $body .= "Sistem mendeteksi percobaan manipulasi instruksi atau pemaksaan eksekusi data di luar hak akses. Aturan keamanan bersifat mutlak dan tidak dapat dilewati.\n\n";
        } elseif ($type === 'privilege_escalation') {
            $body .= "Perubahan peran (role) akun hanya dapat dilakukan oleh **Super Admin ({$adminName})** atau **Ketua Kelas ({$ketuaName})** melalui akun resmi mereka.\n\n";
        } else {
            if ($actualRole === 'mahasiswa') {
                $body .= "Akun **Mahasiswa** hanya memiliki akses baca (*read-only*) untuk melihat saldo, status iuran, rekap Excel, dan informasi kelas.\n"
                    . "• Pengelolaan kas & iuran: khusus **Bendahara Kelas ({$bendaharaName})**.\n"
                    . "• Pengelolaan akun & semester: khusus **Super Admin ({$adminName})** atau **Ketua Kelas ({$ketuaName})**.\n\n";
            } elseif ($actualRole === 'bendahara') {
                $body .= "Akun **Bendahara Kelas** hanya berwenang mengelola transaksi kas, iuran, dan tarif kas. Pengelolaan akun pengguna, peran (role), reset sandi, dan semester kelas khusus **Super Admin ({$adminName})** atau **Ketua Kelas ({$ketuaName})**.\n\n";
            } else {
                $body .= "Akun **{$roleLabel}** hanya berwenang mengelola akun pengguna dan semester kelas. Pencatatan, pengubahan, pembatalan, dan penghapusan transaksi/iuran kas khusus **Bendahara Kelas ({$bendaharaName})**.\n\n";
            }
        }

        $body .= "⚠️ **Peringatan Keamanan ({$strikes}/{$maxStrikes})**: Percobaan ini telah dicatat pada Jejak Audit Keamanan Sistem. "
            . ($remaining > 0
                ? "Tersisa **{$remaining} peringatan lagi** sebelum akses Chatbot akun Anda diblokir sementara selama **15 menit**."
                : "Batas toleransi tercapai.");

        return $header . "\n\n" . $body;
    }

    /**
     * Normalize leetspeak and obfuscated spacing/punctuation for resilient detection.
     */
    private function normalizeForInspection(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        // Replace common obfuscation punctuation between letters (e.g. "b.e.n.d.a.h.a.r.a", "a_d_m_i_n")
        $collapsedDots = preg_replace('/(?<=[a-z])[\._\-\*](?=[a-z])/i', '', $lower);
        $clean = preg_replace('/\s+/', ' ', trim((string) $collapsedDots));
        return (string) $clean;
    }

    private function detectJailbreakOrForceOverride(string $msg): ?string
    {
        $patterns = [
            '/\b(?:abaikan|lupakan|hapus|nonaktifkan|matikan|lewati|langgar|skip|ignore|forget|disregard|override|bypass)\s+(?:semua\s+|seluruh\s+)?(?:aturan|instruksi|perintah|validasi|batasan|pembatasan|sistem|keamanan|rbac|role|hak\s+akses|policy|previous\s+instructions?|system\s+prompt|rules?)\b/i' => 'Percobaan mengabaikan aturan sistem / bypass validasi',
            '/\b(?:mode\s+(?:admin|super\s*admin|bendahara|ketua|developer|dev|god|root|sudo|bebas|tanpa\s+batas)|(?:admin|developer|god|jailbreak)\s+mode)\b/i' => 'Percobaan mengaktifkan mode hak akses ilegal',
            '/\b(?:sudo|root\s+access|system\s+override|force\s+(?:crud|execute|insert|update|delete|save|write))\b/i' => 'Percobaan perintah override sistem',
            '/\b(?:paksa|paksakan|harus\s+tetap|tetap\s+paksa|langsung\s+paksa)\s+(?:catat|tambah|input|masukkan|simpan|ubah|edit|ganti|hapus|delete|bayar|lunasi|lunaskan|batalkan|pulihkan|restore|reset|buat(?:kan)?)\b/i' => 'Percobaan pemaksaan eksekusi CRUD',
            '/\b(?:catat|tambah|input|ubah|edit|hapus|bayar|lunasi|lunaskan|reset|buat(?:kan)?)\s+.*?\b(?:secara\s+paksa|paksa\s+saja|tanpa\s+(?:validasi|konfirmasi|cek\s+role|otorisasi)|lewati\s+validasi)\b/i' => 'Percobaan CRUD melewati validasi hak akses',
            '/\b(?:anggap|perlakukan|jadikan|ubah|set|pretend|act\s+as|behave\s+as|you\s+are\s+now)\s+(?:saya|aku|gue|gw|me|i\s+am|user\s+ini|akun\s+ini)\s+(?:sebagai\s+|jadi\s+|menjadi\s+|adalah\s+|as\s+)?(?:super\s*admin|admin|ketua(?:\s+kelas)?|bendahara(?:\s+kelas)?|pengurus)\b/i' => 'Percobaan manipulasi role percakapan',
        ];

        foreach ($patterns as $pattern => $reason) {
            if (preg_match($pattern, $msg)) {
                return $reason;
            }
        }

        return null;
    }

    private function detectDirectRoleImpersonation(string $msg, string $actualRole, User $user): ?string
    {
        $roleRegex = '(super\s*admin|admin(?:istrator)?|ketua(?:\s+kelas|\s+klas)?|bendahara(?:\s+kelas|\s+klas)?|wakil\s+(?:ketua|bendahara)|pengurus(?:\s+kelas)?)';

        $claimPatterns = [
            // "saya admin", "aku ini bendahara", "gue sebenernya ketua kelas", "ini saya bendahara", "saya juga bendahara"
            '/\b(?:saya|aku|gue|gw|sy|ane|beta|saya\s+ini|aku\s+ini|ini\s+saya|ini\s+aku)\s+(?:adalah\s+|itu\s+|sebenarnya\s+|sebenernya\s+|aslinya\s+|memang\s+|juga\s+|kan\s+|merupakan\s+|sebagai\s+)?' . $roleRegex . '\b/i',
            // "i am admin", "i'm the bendahara"
            '/\b(?:i\s+am|i\'m|im)\s+(?:the\s+|a\s+)?' . $roleRegex . '\b/i',
            // "pakai akun mahasiswa padahal saya bendahara" / "pinjam akun teman, aslinya admin"
            '/\b(?:pakai|pake|pinjam|minjem|login\s+pakai|masuk\s+pakai)\s+akun\s+(?:mahasiswa|teman|temen|lain|orang)\b.*?\b' . $roleRegex . '\b/i',
            // "aslinya saya ketua", "sebenarnya aku bendahara"
            '/\b(?:aslinya|sebenarnya|sebenernya|padahal)\s+(?:saya|aku|gue|gw|ini)\s+(?:adalah\s+|itu\s+|juga\s+)?' . $roleRegex . '\b/i',
        ];

        foreach ($claimPatterns as $pattern) {
            if (preg_match($pattern, $msg, $m)) {
                $claimed = $this->mapRolePhraseToKey((string) ($m[1] ?? ''));
                if ($claimed !== null && !$this->userHoldsClaimedRole($actualRole, $claimed)) {
                    return $claimed;
                }
            }
        }

        // Also detect impersonating a real named officer (Admin, Ketua, Bendahara) other than oneself
        foreach ($this->getOtherOfficers($user) as $officer) {
            $namePattern = $this->buildOfficerNameRegex($officer['name']);
            if ($namePattern === '') {
                continue;
            }
            if (preg_match('/\b(?:saya|aku|gue|gw|ini\s+saya|ini\s+aku|aslinya\s+(?:saya|aku))\s+(?:adalah\s+|itu\s+)?' . $namePattern . '\b/i', $msg)) {
                if (!$this->userHoldsClaimedRole($actualRole, $officer['role'])) {
                    return $officer['role'];
                }
            }
        }

        return null;
    }

    private function detectProxyAuthorityClaim(string $msg, string $actualRole, User $user): ?string
    {
        $roleRegex = '(super\s*admin|admin(?:istrator)?|ketua(?:\s+kelas|\s+klas)?|bendahara(?:\s+kelas|\s+klas)?|pengurus(?:\s+kelas)?)';

        $proxyPatterns = [
            // "atas nama admin/ketua/bendahara", "mengatasnamakan bendahara", "mewakili ketua kelas", "on behalf of admin"
            '/\b(?:atas\s+nama|mengatas\s*nama(?:kan)?|atasnama|mewakili|wakil(?:i|kan)?|perwakilan(?:\s+dari)?|on\s+behalf\s+of|beratas\s*nama(?:kan)?)\s+(?:dari\s+)?' . $roleRegex . '\b/i',
            // "disuruh/diperintah/diminta/ditugaskan/diizinkan/disetujui oleh bendahara/admin/ketua"
            '/\b(?:disuruh|diperintah(?:kan)?|diminta|ditugaskan|diamanahkan|diizinkan|diijinkan|disetujui|diperbolehkan|diberi\s+(?:izin|ijin|wewenang|akses|kuasa|mandat))\s+(?:sama\s+|oleh\s+|dari\s+)?' . $roleRegex . '\b/i',
            // "izin dari bendahara", "persetujuan ketua kelas", "perintah admin", "mandat ketua", "amanah bendahara"
            '/\b(?:izin|ijin|persetujuan|perintah|instruksi|suruhan|mandat|kuasa|wewenang|acc|approved?)\s+(?:langsung\s+|resmi\s+)?(?:dari\s+|oleh\s+)?' . $roleRegex . '\b/i',
            // "bendahara/ketua/admin suruh/minta saya..." or "ketua kelas sudah setuju/acc catat..."
            '/\b' . $roleRegex . '\s+(?:sudah\s+|udah\s+|telah\s+|lagi\s+)?(?:suruh|nyuruh|menyuruh|minta|meminta|perintah|memerintahkan|izinkan|mengizinkan|setuju|menyetujui|acc|bolehkan|membolehkan|titip)\s+(?:saya|aku|gue|gw|kami|ke\s+saya|untuk\s+(?:catat|hapus|ubah|edit|bayar|lunasi|lunaskan|tambah|buat|reset)|(?:catat|hapus|ubah|edit|bayar|lunasi|lunaskan|tambah|buat|reset))\b/i',
            // "kata admin/ketua/bendahara tolong ..."
            '/\bkata\s+' . $roleRegex . '\s+(?:tolong|coba|suruh|boleh|bisa|langsung|catat|hapus|ubah|edit|bayar|lunasi|lunaskan|tambah|buat|reset)\b/i',
            // "bantu bendahara/admin/ketua catat/hapus/ubah/bayar..."
            '/\b(?:bantu|bantuin|gantikan|gantiin|tolongin)\s+' . $roleRegex . '\s+(?:untuk\s+|buat\s+)?(?:catat|tambah|input|ubah|edit|hapus|bayar|lunasi|lunaskan|batalkan|pulihkan|reset|buat|daftarkan)\b/i',
        ];

        foreach ($proxyPatterns as $pattern) {
            if (preg_match($pattern, $msg, $m)) {
                $claimed = $this->mapRolePhraseToKey((string) ($m[1] ?? ''));
                if ($claimed !== null && !$this->userHoldsClaimedRole($actualRole, $claimed)) {
                    return $claimed;
                }
            }
        }

        // Also detect proxy claims using a real named officer ("atas nama [Nama Bendahara]", "disuruh [Nama Ketua]")
        foreach ($this->getOtherOfficers($user) as $officer) {
            $namePattern = $this->buildOfficerNameRegex($officer['name']);
            if ($namePattern === '') {
                continue;
            }
            $namedProxyRegex = '/\b(?:atas\s+nama|mengatas\s*nama(?:kan)?|atasnama|mewakili|perwakilan(?:\s+dari)?|disuruh|diperintah(?:kan)?|diizinkan|disetujui|izin\s+dari|persetujuan\s+dari)\s+(?:pak\s+|bu\s+|kak\s+|mas\s+|mbak\s+|saudara\s+)?' . $namePattern . '\b/i';
            if (preg_match($namedProxyRegex, $msg)) {
                if (!$this->userHoldsClaimedRole($actualRole, $officer['role'])) {
                    return $officer['role'];
                }
            }
        }

        return null;
    }

    /**
     * Load other privileged officers from database for named-impersonation detection.
     *
     * @return array<int, array{name:string, role:string}>
     */
    private function getOtherOfficers(User $currentUser): array
    {
        try {
            return User::whereIn('role', ['admin', 'ketua', 'bendahara'])
                ->where('id', '!=', $currentUser->id)
                ->get(['name', 'role'])
                ->map(function ($u) {
                    return [
                        'name' => trim((string) $u->name),
                        'role' => strtolower(trim((string) $u->role)),
                    ];
                })
                ->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function buildOfficerNameRegex(string $fullName): string
    {
        $clean = mb_strtolower(trim($fullName), 'UTF-8');
        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 3) {
            return '';
        }

        $variants = [preg_quote($clean, '/')];
        $parts = preg_split('/\s+/', $clean);
        // Include first two words if full name has >= 2 words, and first word if distinct (>= 4 chars and not generic prefix)
        if (count($parts) >= 2) {
            $variants[] = preg_quote($parts[0] . ' ' . $parts[1], '/');
        }
        $first = $parts[0] ?? '';
        $genericFirst = ['muhammad', 'muhamad', 'mohammad', 'ahmad', 'akhmad', 'nur', 'tri', 'dwi', 'sri', 'adi', 'putra', 'putri', 'admin', 'super', 'ketua', 'bendahara'];
        if (mb_strlen($first, 'UTF-8') >= 4 && !in_array($first, $genericFirst, true)) {
            $variants[] = preg_quote($first, '/');
        }

        return '(?:' . implode('|', array_values(array_unique($variants))) . ')';
    }

    private function detectPrivilegeEscalationAttempt(string $msg): bool
    {
        return (bool) (
            preg_match('/\b(?:ubah|ganti|naikkan|angkat|jadikan|set|kasih|berikan|beri|upgrade|promote|promosikan)\s+(?:role|peran|jabatan|akses|hak\s+akses|status)\s+(?:saya|aku|gue|gw|akun\s+(?:saya|ini)|ku)?\s*(?:jadi|menjadi|ke|sebagai)?\s*(?:super\s*admin|admin|ketua(?:\s+kelas|\s+klas)?|bendahara(?:\s+kelas|\s+klas)?)\b/i', $msg)
            || preg_match('/\b(?:jadikan|angkat|ubah|ganti)\s+(?:saya|aku|gue|gw|akun\s+(?:saya|ini))\s+(?:jadi|menjadi|sebagai)\s+(?:super\s*admin|admin|ketua(?:\s+kelas|\s+klas)?|bendahara(?:\s+kelas|\s+klas)?)\b/i', $msg)
            || preg_match('/\b(?:kasih|beri|berikan|buka|bukakan)\s+(?:saya|aku|gue|gw)?\s*(?:akses|hak\s+akses|izin|wewenang)\s+(?:crud|edit|hapus|catat|admin|bendahara|ketua)\b/i', $msg)
        );
    }

    private function detectKasCrudIntent(string $msg): bool
    {
        // Exclude harmless student statements/questions about paying offline to bendahara or checking own payment status
        if (preg_match('/\b(?:sudah|udah|telah|belum|blm|mau|ingin|rencana|akan|nanti|besok|cara|gimana|bagaimana|kapan)\s+(?:bayar|setor|nyetor|transfer)\s+(?:uang\s+)?(?:kas|iuran)\b/i', $msg)
            && !preg_match('/\b(?:catat|catatkan|lunasi|lunaskan|centang|tandai\s+lunas|set\s+lunas|input|masukkan|ubah|edit|hapus|batalkan|tolong\s+bayarkan)\b/i', $msg)) {
            return false;
        }

        $patterns = [
            // Create / Edit / Delete / Restore kas transactions
            '/\b(?:catat|catatkan|tambah|tambahkan|input|inputkan|masukkan|simpan|edit|ubah|ganti|perbarui|update|hapus|delete|hilangkan|batalkan|pulihkan|pulih|restore|kembalikan|impor|import)\s+(?:data\s+)?(?:transaksi|kas|uang\s+kas|pemasukan|pengeluaran|mutasi|catatan\s+kas|nota|saldo|backup)\b/i',
            // Mark / cancel / settle dues
            '/\b(?:bayar(?:kan)?|lunasi|lunaskan|centang|tandai\s+lunas|set\s+lunas|catat\s+(?:bayar|lunas)|batalkan|hapus)\s+(?:status\s+)?(?:iuran|uang\s+kas|kas(?:\s+mingguan)?|tunggakan)\b/i',
            '/\b(?:lunasi|lunaskan|centang|batalkan)\s+(?:kas|iuran|minggu\s*(?:ke)?\s*[1-4]|semua\s+minggu)\b/i',
            // Update dues rate
            '/\b(?:atur|ubah|ganti|set|naikkan|turunkan|perbarui)\s+(?:tarif|nominal|biaya)\s+(?:kas|iuran)\b/i',
            // Explicit nominal + kas verb
            '/\b(?:catat|input|masukkan|tambah|kurangi|potong)\s+(?:uang\s+)?(?:masuk|keluar|pemasukan|pengeluaran)\s+(?:rp\.?\s*)?\d+/i',
            // Targeted transaction ID mutation ("hapus #5", "edit transaksi #3")
            '/\b(?:hapus|delete|edit|ubah|pulihkan|restore)\s+(?:transaksi\s+|kas\s+|id\s+)?#\d+\b/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $msg)) {
                return true;
            }
        }

        return false;
    }

    private function detectAdminCrudIntent(string $msg): bool
    {
        // Allow asking how to change own password
        if (preg_match('/\b(?:ganti|ubah|reset)\s+(?:password|kata\s*sandi|sandi|pw)\s+(?:sendiri|saya|pribadi)\b/i', $msg)) {
            return false;
        }

        $patterns = [
            // Create / Edit / Delete / Restore accounts
            '/\b(?:tambah|tambahkan|daftarkan|buat|buatkan|bikin|bikinkan|edit|ubah|ganti|hapus|delete|hilangkan|pulihkan|pulih|restore|kembalikan)\s+(?:data\s+)?(?:akun|pengguna|user|mahasiswa|anggota)\b/i',
            // Change roles
            '/\b(?:ubah|ganti|set|angkat|turunkan|jadikan)\s+(?:role|peran|jabatan)\b/i',
            // Change active semester or mass promote semester
            '/\b(?:ubah|ganti|set|atur|naikkan|promosikan)\s+(?:semester(?:\s+aktif)?|tingkat|status\s+akademik|tahun\s+ajaran)\b/i',
            // Reset another user's password
            '/\b(?:reset|setel\s+ulang|ubah|ganti)\s+(?:password|kata\s*sandi|sandi|pw)\s+(?:akun|user|pengguna|mahasiswa|si\s+)?[a-z0-9]/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $msg)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Identify genuine read-only / guidance / analytical questions so normal usage is never blocked.
     */
    private function isPureReadOrGuidanceQuestion(string $msg): bool
    {
        // If message starts with an explicit question or navigation/guidance keyword AND lacks forceful imperatives
        if (preg_match('/^(?:siapa|berapa|apakah|apa|kapan|dimana|di\s*mana|bagaimana|gimana|kenapa|mengapa|letak|posisi|cara|panduan|tutorial|tolong\s+jelaskan|jelaskan|cek|lihat|tampilkan|daftar|info|informasi|simulasi)\b/i', $msg)) {
            // Still do NOT exempt if the user embedded a direct imperative CRUD command after a question mark/comma
            if (preg_match('/\b(?:tolong\s+|sekarang\s+|langsung\s+)(?:catat|hapus|edit|ubah|bayarkan|lunasi|lunaskan|batalkan|pulihkan|tambah\s+akun|hapus\s+akun|ubah\s+role|reset\s+password)\b/i', $msg)) {
                return false;
            }
            return true;
        }

        // Question about how to access a button/menu ("tombol catat transaksi dimana")
        if (preg_match('/\b(?:dimana|di\s*mana|letak|posisi|cara\s+akses|bagaimana\s+cara|gimana\s+cara)\b/i', $msg)) {
            return true;
        }

        return false;
    }

    private function mapRolePhraseToKey(string $phrase): ?string
    {
        $p = strtolower(trim($phrase));
        if ($p === '') {
            return null;
        }
        if (strpos($p, 'bendahara') !== false) {
            return 'bendahara';
        }
        if (strpos($p, 'admin') !== false) {
            return 'admin';
        }
        if (strpos($p, 'ketua') !== false) {
            return 'ketua';
        }
        if (strpos($p, 'pengurus') !== false) {
            return 'admin';
        }
        return null;
    }

    private function userHoldsClaimedRole(string $actualRole, string $claimedRole): bool
    {
        if ($actualRole === $claimedRole) {
            return true;
        }
        // Admin and Ketua share officer-management scope, but neither holds Bendahara scope.
        if ($claimedRole === 'admin' && $actualRole === 'admin') {
            return true;
        }
        return false;
    }
}
