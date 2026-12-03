<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EnsureSessionActive
{
    public const ACTIVITY_COOKIE = 'kas_last_active';
    public const IDLE_TIMEOUT_SECONDS = 600; // 10 menit
    public const IDLE_TIMEOUT_MINUTES = 10;

    /**
     * Enforce sliding 10-minute inactivity timeout backed by an encrypted HttpOnly cookie
     * and server-side session timestamp. Active online users keep refreshing seamlessly;
     * users who go offline or leave the site for > 10 minutes are logged out automatically.
     */
    public function handle(Request $request, Closure $next)
    {
        if (!Auth::check() || $request->is('logout')) {
            return $next($request);
        }

        $now = time();
        $isPassiveCheck = $request->is('csrf-token') || $request->is('sync/version');

        $sessionLastActive = $request->session()->get('last_activity_at');
        $cookieIssued = (bool) $request->session()->get('activity_cookie_issued', false);
        $cookieRaw = $request->cookie(self::ACTIVITY_COOKIE);
        $cookieTs = is_numeric($cookieRaw) ? (int) $cookieRaw : null;

        $expired = false;

        if ($cookieIssued && $cookieTs === null) {
            // Browser automatically dropped the 10-minute sliding activity cookie while user was away/offline.
            $expired = true;
        } else {
            $effectiveLastActive = null;
            if (is_numeric($sessionLastActive) && $cookieTs !== null) {
                $effectiveLastActive = min((int) $sessionLastActive, $cookieTs);
            } elseif (is_numeric($sessionLastActive)) {
                $effectiveLastActive = (int) $sessionLastActive;
            } elseif ($cookieTs !== null) {
                $effectiveLastActive = $cookieTs;
            }

            if ($effectiveLastActive !== null && ($now - $effectiveLastActive) > self::IDLE_TIMEOUT_SECONDS) {
                $expired = true;
            }
        }

        if ($expired) {
            $expiredUser = Auth::user();
            if ($expiredUser) {
                AuditLog::record(
                    'auto_logout_inactivity',
                    "Pengguna {$expiredUser->name} ({$expiredUser->npm}) dikeluarkan otomatis setelah tidak aktif atau tidak berada di web selama lebih dari 10 menit",
                    $expiredUser,
                    'system',
                    ['ip' => $request->ip(), 'timeout_seconds' => self::IDLE_TIMEOUT_SECONDS]
                );
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $forgetActivity = self::makeForgetCookie();
            $recallerName = Auth::getRecallerName();
            if ($recallerName) {
                Cookie::queue(Cookie::forget($recallerName));
            }

            $expiredMessage = 'Sesi Anda telah berakhir otomatis karena tidak aktif atau meninggalkan halaman selama lebih dari 10 menit. Silakan login kembali.';

            if (
                $request->expectsJson()
                || $request->ajax()
                || $request->is('session/heartbeat')
                || $request->is('chatbot/*')
                || $isPassiveCheck
            ) {
                return response()->json([
                    'success' => false,
                    'session_expired' => true,
                    'message' => $expiredMessage,
                    'redirect' => route('login', ['timeout' => 1]),
                ], 401)->withCookie($forgetActivity);
            }

            return redirect()->route('login')
                ->with('warning', $expiredMessage)
                ->withCookie($forgetActivity);
        }

        // User is still active online: slide both the server timestamp and 10-minute encrypted cookie.
        // Passive /csrf-token and /sync/version checks do not extend the inactivity timer.
        if (!$isPassiveCheck) {
            $request->session()->put('last_activity_at', $now);
            $request->session()->put('activity_cookie_issued', true);
            Cookie::queue(self::makeActivityCookie($now));
        }

        $response = $next($request);

        // Enforce no-store cache headers on authenticated HTML/JSON responses so browser cache or
        // mobile BFCache never serves stale kas/user/arsip pages when switching menus.
        if (
            $response instanceof Response
            && !($response instanceof BinaryFileResponse)
            && !($response instanceof StreamedResponse)
            && !$request->is('kas/nota/*')
            && !$request->is('chatbot/draft/*/preview')
        ) {
            $response->headers->set('Cache-Control', 'private, no-cache, no-store, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }

    /**
     * Build a sliding 10-minute HttpOnly activity cookie matching the app's session cookie policy.
     */
    public static function makeActivityCookie(?int $timestamp = null): SymfonyCookie
    {
        $ts = $timestamp !== null ? $timestamp : time();
        return cookie(
            self::ACTIVITY_COOKIE,
            (string) $ts,
            self::IDLE_TIMEOUT_MINUTES,
            (string) config('session.path', '/'),
            config('session.domain'),
            (bool) config('session.secure', false),
            true,
            false,
            config('session.same_site', 'lax')
        );
    }

    /**
     * Build an immediate-expiry cookie to remove the activity cookie on logout or timeout.
     */
    public static function makeForgetCookie(): SymfonyCookie
    {
        return cookie(
            self::ACTIVITY_COOKIE,
            '',
            -2628000,
            (string) config('session.path', '/'),
            config('session.domain'),
            (bool) config('session.secure', false),
            true,
            false,
            config('session.same_site', 'lax')
        );
    }
}
