<?php

declare(strict_types=1);

namespace App\Payroll;

final class TerRateTable
{
    /**
     * @param array<int, array{category: string, min: int, max: int|null, rate_bps: int}> $rows
     *        min dan max sama-sama inklusif; max null = tanpa batas atas.
     */
    public function __construct(private array $rows)
    {
    }

    public function rateBps(TerCategory $category, int $gross): int
    {
        foreach ($this->rows as $row) {
            if ($row['category'] === $category->value
                && $gross >= $row['min']
                && ($row['max'] === null || $gross <= $row['max'])) {
                return $row['rate_bps'];
            }
        }

        throw new \RuntimeException("Tarif TER tidak ditemukan: kategori {$category->value}, bruto {$gross}");
    }
}