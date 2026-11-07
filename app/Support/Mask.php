<?php

declare(strict_types=1);

namespace App\Support;

/** Penyamaran data pribadi untuk tampilan (NFR-05). */
final class Mask
{
    public static function keep(?string $value, int $head, int $tail): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        $length = strlen($value);

        if ($length <= $head + $tail) {
            return str_repeat('•', $length);
        }

        return substr($value, 0, $head) . str_repeat('•', $length - $head - $tail) . substr($value, $length - $tail);
    }

    public static function nik(?string $value): string
    {
        return self::keep($value, 4, 4);
    }

    public static function npwp(?string $value): string
    {
        return self::keep($value, 2, 3);
    }

    public static function account(?string $value): string
    {
        return self::keep($value, 0, 4);
    }
}
