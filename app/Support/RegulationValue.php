<?php

declare(strict_types=1);

namespace App\Support;

/** Konversi nilai parameter antara tampilan (persen, rupiah) dan penyimpanan (bilangan bulat). */
final class RegulationValue
{
    /** @return int|null nilai simpan, atau null bila format salah atau di luar batas */
    public static function parse(array $def, string $input): ?int
    {
        $input = trim($input);

        if ($def['type'] === 'percent') {
            if (! preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?$/', $input, $m)) {
                return null;
            }
            $value = (int) $m[1] * 100 + (isset($m[2]) ? (int) str_pad($m[2], 2, '0') : 0);
        } else {
            $clean = str_replace(['.', ' '], '', $input);
            if (! preg_match('/^\d{1,12}$/', $clean)) {
                return null;
            }
            $value = (int) $clean;
        }

        return ($value < $def['min'] || $value > $def['max']) ? null : $value;
    }

    public static function display(array $def, string|int $stored): string
    {
        $stored = (int) $stored;

        if ($def['type'] === 'percent') {
            $int = intdiv($stored, 100);
            $frac = $stored % 100;

            return ($frac === 0 ? (string) $int : $int . ',' . rtrim(str_pad((string) $frac, 2, '0', STR_PAD_LEFT), '0')) . '%';
        }

        return 'Rp ' . number_format($stored, 0, ',', '.');
    }

    public static function hint(array $def): string
    {
        if ($def['type'] === 'percent') {
            return 'Isi persen antara ' . self::display($def, $def['min']) . ' dan ' . self::display($def, $def['max'])
                . ' (maksimal 2 desimal, contoh: 2 atau 0,24).';
        }

        return 'Isi rupiah antara ' . self::display($def, $def['min']) . ' dan ' . self::display($def, $def['max']) . '.';
    }
}
