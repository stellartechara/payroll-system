<?php

declare(strict_types=1);

namespace App\Payroll;

/** Tarif progresif Pasal 17 ayat (1) huruf a UU PPh, per lapisan. */
final class ProgressiveTaxTable
{
    /**
     * @param array<int, array{upper: int|null, rate_bps: int}> $layers dari lapisan terendah;
     *        'upper' = batas atas kumulatif, hanya lapisan terakhir yang boleh null
     */
    public function __construct(private readonly array $layers)
    {
        if ($layers === []) {
            throw new \InvalidArgumentException('Tarif progresif tidak boleh kosong.');
        }

        $previous = 0;
        $last = count($layers) - 1;

        foreach (array_values($layers) as $i => $layer) {
            if ($layer['upper'] === null && $i !== $last) {
                throw new \InvalidArgumentException('Hanya lapisan terakhir yang boleh tanpa batas atas.');
            }
            if ($layer['upper'] !== null && $i === $last) {
                throw new \InvalidArgumentException('Lapisan terakhir harus tanpa batas atas.');
            }
            if ($layer['upper'] !== null && $layer['upper'] <= $previous) {
                throw new \InvalidArgumentException('Batas atas lapisan harus naik.');
            }
            $previous = $layer['upper'] ?? $previous;
        }
    }

    public function tax(int $taxable): int
    {
        if ($taxable < 0) {
            throw new \InvalidArgumentException('PKP tidak boleh negatif.');
        }

        $tax = 0;
        $lower = 0;

        foreach ($this->layers as $layer) {
            $upper = $layer['upper'];
            $top = $upper === null ? $taxable : min($taxable, $upper);

            if ($top > $lower) {
                $tax += Money::percentOf($top - $lower, $layer['rate_bps']);
            }

            if ($upper === null || $taxable <= $upper) {
                break;
            }

            $lower = $upper;
        }

        return $tax;
    }
}
