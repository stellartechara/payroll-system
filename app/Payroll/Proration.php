<?php

declare(strict_types=1);

namespace App\Payroll;

/** Faktor proporsional gaji untuk satu karyawan pada satu bulan. */
final readonly class Proration
{
    public function __construct(
        public string $method,
        public int $numerator,
        public int $denominator,
        public int $units, // hari yang dihitung (kalender atau hari kerja), sebelum dibatasi pembagi
    ) {
    }

    public function isFull(): bool
    {
        return $this->numerator === $this->denominator;
    }

    public function apply(int $amount): int
    {
        return $this->isFull() ? $amount : Money::fraction($amount, $this->numerator, $this->denominator);
    }

    public function describe(): string
    {
        return $this->method === ProrationCalculator::CALENDAR
            ? "{$this->units} dari {$this->denominator} hari kalender"
            : "{$this->units} hari kerja dari pembagi {$this->denominator}";
    }

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        return [
            'method' => $this->method,
            'numerator' => $this->numerator,
            'denominator' => $this->denominator,
            'units' => $this->units,
            'description' => $this->describe(),
        ];
    }
}
