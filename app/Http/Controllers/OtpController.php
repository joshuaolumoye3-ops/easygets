<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Retired.
 *
 * These endpoints let anyone read an SMS code or cancel a number without signing
 * in. No screen used them. Numbers are handled by HistoryController, which
 * requires a login and checks that the number belongs to the user.
 *
 * The methods stay so existing route definitions keep resolving. Each call is
 * logged, so attempts to use them are visible.
 */
class OtpController extends Controller
{
    public function check(Request $request): JsonResponse
    {
        return $this->retired($request);
    }

    public function cancel(Request $request): JsonResponse
    {
        return $this->retired($request);
    }

    public function rebuy(Request $request): JsonResponse
    {
        return $this->retired($request);
    }

    private function retired(Request $request): JsonResponse
    {
        Log::warning('Retired OTP endpoint requested', [
            'path'    => $request->path(),
            'ip'      => $request->ip(),
            'user_id' => $request->user()?->id,
        ]);

        return response()->json([
            'success' => false,
            'message' => 'This endpoint is no longer available. Use your history page.',
        ], 410);
    }
}
