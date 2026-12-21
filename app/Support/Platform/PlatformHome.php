<?php

declare(strict_types=1);

namespace App\Support\Platform;

final class PlatformHome
{
    public static function url(): string
    {
        if (config('wcodex.keep_zentra_admin')) {
            return route('admin.dashboard');
        }

        return 'https://wcodex.cloud';
    }
}
