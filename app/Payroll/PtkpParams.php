<?php

declare(strict_types=1);

namespace App\Payroll;

final readonly class PtkpParams
{
    public function __construct(
        public int $self,
        public int $marriedAdd,
        public int $dependentAdd,
    ) {
    }

    /** TK/0 sampai TK/3 dan K/0 sampai K/3. */
    public function forStatus(string $status): int
    {
        if (! preg_match('/^(TK|K)\/([0-3])$/', strtoupper(trim($status)), $m)) {
            throw new \InvalidArgumentException("Status PTKP tidak dikenal: {$status}");
        }

        return $this->self + ($m[1] === 'K' ? $this->marriedAdd : 0) + ((int) $m[2]) * $this->dependentAdd;
    }
}
