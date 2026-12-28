<?php

declare(strict_types=1);

namespace App\Support\Platform;

final class PlatformHome
{
    public static function url(): string
    {
        return route('admin.dashboard');
    }
}
