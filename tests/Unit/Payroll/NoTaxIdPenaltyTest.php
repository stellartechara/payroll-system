<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\BpjsParams;
use App\Payroll\PayrollCalculator;
use App\Payroll\PayrollInput;
use App\Payroll\TerRateTable;
use PHPUnit\Framework\TestCase;

final class NoTaxIdPenaltyTest extends TestCase
{
    private function calculator(): PayrollCalculator
    {
        return new PayrollCalculator(
            new BpjsParams(200, 100, 100, 10_547_400, 12_000_000, 50, 30),
            new TerRateTable([
                ['category' => 'A', 'min' => 30_000_000, 'max' => 32_000_000, 'rate_bps' => 1300],
            ]),
        );
    }

    public function test_tcpay_05_tanpa_npwp_pajak_naik_20_persen(): void
    {
        $normal = $this->calculator()->calculate(
            new PayrollInput('K/0', 30_000_000, 30_000_000, 20_000_000, 0, true)
        );
        $penalty = $this->calculator()->calculate(
            new PayrollInput('K/0', 30_000_000, 30_000_000, 20_000_000, 0, false)
        );

        $this->assertSame(3_920_800, $normal->pph21);
        $this->assertSame(4_704_960, $penalty->pph21); // 3.920.800 x 1,2
        $this->assertTrue($penalty->noTaxIdPenaltyApplied);
        $this->assertSame(24_469_566, $penalty->takeHomePay);
    }
}