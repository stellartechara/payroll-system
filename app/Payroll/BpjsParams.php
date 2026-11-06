<?php

declare(strict_types=1);

namespace App\Payroll;

final readonly class BpjsParams
{
    public function __construct(
        public int $jhtEmployeeBps,
        public int $jpEmployeeBps,
        public int $healthEmployeeBps,
        public int $jpWageCap,
        public int $healthWageCap,
        public int $jkkBps,
        public int $jkmBps,
    ) {
    }
}