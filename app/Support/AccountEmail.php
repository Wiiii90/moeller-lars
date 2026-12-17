<?php

namespace App\Support;

use Illuminate\Support\Str;

final class AccountEmail
{
    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }

    /** Preserve invalid/non-string input for the native validator. */
    public static function normalizeInput(mixed $state): mixed
    {
        return is_string($state) ? self::normalize($state) : $state;
    }
}
