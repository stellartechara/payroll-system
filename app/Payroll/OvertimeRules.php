<?php

declare(strict_types=1);

namespace App\Payroll;

final class OvertimeRules
{
    /**
     * @param array<string, array<int, array{minutes: int|null, multiplier_x100: int}>> $tiers
     *        Tiap tier berisi durasi (menit, null = sisanya) dan pengali x100 (150 = 1,5x).
     */
    public function __construct(private array $tiers)
    {
    }

    /** Default ilustrasi dari PP 35/2021, wajib diverifikasi (SRS bab 10). */
    public static function default(): self
    {
        return new self([
            'weekday' => [
                ['minutes' => 60, 'multiplier_x100' => 150],
                ['minutes' => null, 'multiplier_x100' => 200],
            ],
            'holiday_6' => [
                ['minutes' => 420, 'multiplier_x100' => 200],
                ['minutes' => 60, 'multiplier_x100' => 300],
                ['minutes' => null, 'multiplier_x100' => 400],
            ],
            'holiday_5' => [
                ['minutes' => 480, 'multiplier_x100' => 200],
                ['minutes' => 60, 'multiplier_x100' => 300],
                ['minutes' => null, 'multiplier_x100' => 400],
            ],
        ]);
    }

    /** @return array<int, array{minutes: int|null, multiplier_x100: int}> */
    public function tiersFor(OvertimeDayType $day, WorkPattern $pattern): array
    {
        $key = $day === OvertimeDayType::Weekday ? 'weekday' : 'holiday_' . $pattern->value;

        return $this->tiers[$key] ?? throw new \RuntimeException("Aturan lembur tidak ditemukan: {$key}");
    }
}