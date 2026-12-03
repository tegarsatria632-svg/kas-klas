<?php

namespace App\Http\Controllers;

use App\Services\DataSyncService;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Detect whether the incoming CRUD request expects an in-place quiet JSON response.
     */
    protected function isQuietCrudRequest(Request $request): bool
    {
        return $request->expectsJson() || $request->header('X-Quiet-Crud') === '1';
    }

    /**
     * Return a quiet JSON payload for AJAX CRUD, or stay on the exact current menu/URL via back().
     */
    protected function respondCrudSuccess(Request $request, string $message, array $extra = [])
    {
        if ($this->isQuietCrudRequest($request)) {
            $actor = $request->user() ?: auth()->user();
            return response()->json(array_merge([
                'success' => true,
                'message' => $message,
                'sync_version' => DataSyncService::getVersionToken($actor),
            ], $extra), 200);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Return a 422 JSON validation error for AJAX CRUD, or redirect back() preserving modal error state.
     *
     * @param ValidatorContract|array $errors
     */
    protected function respondCrudError(
        Request $request,
        $errors,
        ?string $errorModal = null,
        array $extraSession = [],
        bool $withInput = true
    ) {
        if ($this->isQuietCrudRequest($request)) {
            if ($errors instanceof ValidatorContract) {
                $errorMap = $errors->errors()->toArray();
                $firstMessage = (string) ($errors->errors()->first() ?: 'Validasi data gagal.');
            } else {
                $errorMap = [];
                $firstMessage = 'Validasi data gagal.';
                foreach ((array) $errors as $key => $val) {
                    $msgs = is_array($val) ? array_values($val) : [(string) $val];
                    $errorMap[(string) $key] = $msgs;
                    if ($firstMessage === 'Validasi data gagal.' && !empty($msgs[0])) {
                        $firstMessage = (string) $msgs[0];
                    }
                }
            }

            return response()->json([
                'success' => false,
                'message' => $firstMessage,
                'errors' => $errorMap,
                'error_modal' => $errorModal,
            ], 422);
        }

        $resp = redirect()->back()->withErrors($errors);
        if ($withInput) {
            $resp = $resp->withInput();
        }
        if ($errorModal !== null) {
            $resp = $resp->with('error_modal', $errorModal);
        }
        foreach ($extraSession as $k => $v) {
            $resp = $resp->with($k, $v);
        }

        return $resp;
    }
}
