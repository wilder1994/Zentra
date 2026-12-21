<?php

declare(strict_types=1);

namespace App\Http\Controllers\Wcodex;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class InternalPlatformSessionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->assertSigned($request);
        abort_unless((bool) config('wcodex.keep_zentra_admin'), 404);

        $user = User::query()->role('super-admin')->where('is_active', true)->orderBy('id')->firstOrFail();
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'ok' => true,
            'user_id' => $user->id,
        ]);
    }

    private function assertSigned(Request $request): void
    {
        $secret = (string) config('wcodex.sync_secret');
        $timestamp = (string) $request->header('X-Wcodex-Timestamp', '');
        $signature = (string) $request->header('X-Wcodex-Signature', '');
        $body = $request->getContent();
        abort_if($secret === '' || $timestamp === '' || abs(time() - (int) $timestamp) > 120, 401);
        abort_unless(hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $secret), $signature), 401);
    }
}
