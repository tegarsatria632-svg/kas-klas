<?php

namespace App\Http\Controllers;

use App\Services\AcademicService;
use App\Services\DataSyncService;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    /**
     * Lightweight real-time data version check endpoint polled by active visible tabs
     * so all roles, browsers, and devices stay tightly synchronized without manual refresh.
     */
    public function version(Request $request)
    {
        $user = $request->user() ?: auth()->user();
        if (!$user) {
            return response()->json([
                'authenticated' => false,
                'session_expired' => true,
                'redirect' => route('login', ['timeout' => 1]),
            ], 401);
        }

        return response()->json([
            'authenticated' => true,
            'version' => DataSyncService::getVersionToken($user),
            'semester' => AcademicService::getActiveSemester(),
            'role' => $user->role,
        ])->withHeaders([
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }
}
