<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\Money;
use PHPUnit\Framework\TestCase;

final class MoneyFractionTest extends TestCase
{
    public function test_pembulatan_half_up(): void
    {
        $this->assertSame(333, Money::fraction(1000, 1, 3));
        $this->assertSame(667, Money::fraction(1000, 2, 3));
        $this->assertSame(5_483_871, Money::fraction(10_000_000, 17, 31));
        $this->assertSame(0, Money::fraction(0, 5, 7));
        $this->assertSame(3, Money::fraction(5, 1, 2));   // 2,5 dibulatkan ke atas
        $this->assertSame(4, Money::fraction(7, 1, 2));   // 3,5 dibulatkan ke atas
        $this->assertSame(1000, Money::fraction(1000, 3, 3));
    }

    public function test_masukan_tidak_valid_ditolak(): void
    {
        foreach ([[-1, 1, 2], [1, -1, 2], [1, 1, 0], [1, 1, -2]] as [$amount, $num, $den]) {
            try {
                Money::fraction($amount, $num, $den);
                $this->fail("Seharusnya ditolak: {$amount}, {$num}, {$den}");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
