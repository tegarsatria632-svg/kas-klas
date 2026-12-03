<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureSessionActive;
use App\Models\User;
use App\Models\AuditLog;
use App\Services\InputSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function showLoginForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }
        return response()
            ->view('auth.login')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function login(Request $request)
    {
        if (!$request->filled('npm') && $request->filled('username')) {
            $request->merge(['npm' => $request->input('username')]);
        }

        // Validasi input awal: Memastikan kedua field tidak kosong dan dalam batas panjang aman
        $validator = Validator::make($request->all(), [
            'npm' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:128'],
        ], [
            'npm.required' => 'Nomor Pokok Mahasiswa (NPM) atau Username wajib diisi.',
            'npm.max' => 'NPM atau Username maksimal 100 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.max' => 'Kata sandi maksimal 128 karakter.',
        ]);

        if ($validator->fails()) {
            $rawNpm = is_string($request->input('npm')) ? $request->input('npm') : '';
            $redirect = back()->withErrors($validator);
            if ($rawNpm !== '' && !InputSecurityService::hasUnsafeMarkup($rawNpm)) {
                $redirect = $redirect->withInput($request->only('npm'));
            }
            return $redirect;
        }

        $inputNpm = trim((string) $request->input('npm'));
        $password = (string) $request->input('password');
        $clientIp = (string) $request->ip();

        // Throttle Key: kombinasi hash identitas + IP, serta limiter IP-wide anti credential stuffing
        $throttleKey = 'login:' . sha1(Str::lower($inputNpm)) . '|' . $clientIp;
        $ipThrottleKey = 'login_ip:' . $clientIp;

        // 0a. Cek blokir sementara berbasis IP (15x gagal lintas akun dalam 5 menit)
        if (RateLimiter::tooManyAttempts($ipThrottleKey, 15)) {
            $seconds = RateLimiter::availableIn($ipThrottleKey);
            $minutes = ceil($seconds / 60);

            AuditLog::record(
                'login_diblokir',
                "Percobaan login ditolak karena alamat IP {$clientIp} melewati batas gagal lintas akun ({$seconds} detik tersisa)",
                null,
                'web_form',
                ['ip' => $clientIp, 'scope' => 'ip_burst', 'seconds_remaining' => $seconds]
            );

            return back()->withErrors([
                'npm' => "Terlalu banyak percobaan login gagal dari jaringan Anda. Silakan tunggu {$seconds} detik (" . ($minutes > 1 ? "sekitar {$minutes} menit" : "kurang dari 1 menit") . ") sebelum mencoba kembali.",
            ]);
        }

        // 0b. Blokir payload skrip/SQLi sebelum query database atau refleksi input
        if (InputSecurityService::hasUnsafeMarkup($inputNpm)) {
            RateLimiter::hit($throttleKey, 300);
            RateLimiter::hit($ipThrottleKey, 300);

            AuditLog::record(
                'login_payload_diblokir',
                'Percobaan login diblokir karena input identitas mengandung pola skrip tidak aman: ' . InputSecurityService::safeAuditSnippet($inputNpm, 80),
                null,
                'web_form',
                [
                    'ip' => $clientIp,
                    'reason' => InputSecurityService::detectMaliciousInput($inputNpm) ?: 'unsafe_characters',
                ]
            );

            return back()->withErrors([
                'npm' => 'Input NPM atau Username mengandung karakter atau pola yang tidak diizinkan.',
            ]);
        }

        // 0c. Cek apakah identitas sudah terkena blokir sementara (3x gagal atau lebih)
        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = ceil($seconds / 60);
            $safeNpm = InputSecurityService::safeAuditSnippet($inputNpm, 60);

            AuditLog::record(
                'login_diblokir',
                "Percobaan login ditolak karena identitas '{$safeNpm}' sedang diblokir sementara ({$seconds} detik tersisa)",
                null,
                'web_form',
                ['npm' => $safeNpm, 'ip' => $clientIp, 'seconds_remaining' => $seconds]
            );

            return back()->withErrors([
                'npm' => "Akses masuk diblokir sementara karena telah 3x gagal login. Silakan tunggu {$seconds} detik (" . ($minutes > 1 ? "sekitar {$minutes} menit" : "kurang dari 1 menit") . ") sebelum mencoba kembali.",
            ])->withInput($request->only('npm'));
        }

        // Cari pengguna berdasarkan NPM, Email, atau Nama Lengkap
        $user = User::where('npm', $inputNpm)
            ->orWhere('email', $inputNpm)
            ->orWhere('name', $inputNpm)
            ->first();

        // 1. Validasi: Username / NPM tidak ditemukan
        if (!$user) {
            RateLimiter::hit($throttleKey, 300); // Kunci 5 menit (300 detik) jika tembus batas 3x
            RateLimiter::hit($ipThrottleKey, 300);
            $attempts = RateLimiter::attempts($throttleKey);
            $remaining = max(0, 3 - $attempts);
            $safeNpm = InputSecurityService::safeAuditSnippet($inputNpm, 60);

            if ($remaining === 0) {
                $seconds = RateLimiter::availableIn($throttleKey);
                AuditLog::record(
                    'login_diblokir',
                    "Akses masuk diblokir 5 menit untuk identitas '{$safeNpm}' setelah 3x gagal login",
                    null,
                    'web_form',
                    ['npm' => $safeNpm, 'ip' => $clientIp, 'lockout_seconds' => $seconds]
                );

                return back()->withErrors([
                    'npm' => "Anda telah 3x gagal login. Akses login Anda diblokir sementara selama 5 menit ({$seconds} detik).",
                ])->withInput($request->only('npm'));
            }

            return back()->withErrors([
                'npm' => 'Username atau NPM yang Anda masukkan tidak ditemukan atau belum terdaftar.',
            ])->withInput($request->only('npm'));
        }

        // 2. Validasi: Cek kecocokan kata sandi
        $passwordMatches = Hash::check($password, $user->password);
        if (!$passwordMatches && hash_equals((string) $user->password, $password)) {
            // Self-healing jika password di database pernah diinput dalam format teks biasa (plain-text):
            // Otomatis upgrade ke bcrypt hash
            $user->update(['password' => Hash::make($password)]);
            $passwordMatches = true;
        }

        if (!$passwordMatches) {
            RateLimiter::hit($throttleKey, 300); // Kunci 5 menit (300 detik) jika tembus batas 3x
            RateLimiter::hit($ipThrottleKey, 300);
            $attempts = RateLimiter::attempts($throttleKey);
            $remaining = max(0, 3 - $attempts);

            if ($remaining === 0) {
                $seconds = RateLimiter::availableIn($throttleKey);
                AuditLog::record(
                    'login_diblokir',
                    "Akses masuk diblokir 5 menit untuk akun {$user->name} ({$user->npm}) setelah 3x gagal memasukkan kata sandi",
                    $user,
                    'web_form',
                    ['npm' => $user->npm, 'ip' => $clientIp, 'lockout_seconds' => $seconds]
                );

                return back()->withErrors([
                    'password' => "Anda telah 3x gagal login. Akses login Anda diblokir sementara selama 5 menit ({$seconds} detik).",
                ])->withInput($request->only('npm'));
            }

            return back()->withErrors([
                'password' => "Kata sandi yang Anda masukkan salah.",
            ])->withInput($request->only('npm'));
        }

        // 3. Login berhasil: Bersihkan limiter percobaan gagal
        RateLimiter::clear($throttleKey);

        Auth::login($user, false);
        $request->session()->regenerate();

        $now = time();
        $request->session()->put('last_activity_at', $now);
        $request->session()->put('activity_cookie_issued', true);

        AuditLog::record(
            'login_berhasil',
            "Pengguna {$user->name} ({$user->npm}) berhasil masuk ke sistem",
            $user,
            'web_form',
            ['ip' => $request->ip()]
        );

        return redirect()->intended(route('dashboard'))
            ->with('success', "Selamat datang, {$user->name}! Anda berhasil masuk ke sistem.")
            ->withCookie(EnsureSessionActive::makeActivityCookie($now));
    }

    public function heartbeat(Request $request)
    {
        return response()->json([
            'active' => true,
            'expires_in' => EnsureSessionActive::IDLE_TIMEOUT_SECONDS,
            'server_time' => time(),
            'token' => csrf_token(),
        ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')
            ->with('status', 'Anda telah berhasil keluar dari sistem.')
            ->withCookie(EnsureSessionActive::makeForgetCookie())
            ->withHeaders([
                'Cache-Control' => 'no-cache, no-store, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => 'Sat, 01 Jan 2000 00:00:00 GMT',
            ]);
    }

    /**
     * Pengaturan Ganti Password Mandiri oleh Pengguna
     */
    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:128'],
            'new_password' => ['required', 'string', 'min:6', 'max:128', 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => 'Kata sandi saat ini (lama) wajib diisi.',
            'current_password.max' => 'Kata sandi saat ini maksimal 128 karakter.',
            'new_password.required' => 'Kata sandi baru wajib diisi.',
            'new_password.min' => 'Kata sandi baru minimal 6 karakter.',
            'new_password.max' => 'Kata sandi baru maksimal 128 karakter.',
            'new_password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'new_password.different' => 'Kata sandi baru tidak boleh sama dengan kata sandi saat ini.',
        ]);

        $user = $request->user();

        $currentMatches = Hash::check($validated['current_password'], $user->password)
            || hash_equals((string) $user->password, $validated['current_password']);
        if (!$currentMatches) {
            return $this->respondCrudError(
                $request,
                ['current_password' => 'Kata sandi saat ini yang Anda masukkan salah.'],
                'change_password',
                [],
                false
            );
        }

        $user->update([
            'password' => Hash::make($validated['new_password']),
        ]);

        return $this->respondCrudSuccess(
            $request,
            'Kata sandi akun Anda berhasil diperbarui. Gunakan kata sandi baru untuk login berikutnya.'
        );
    }
}
