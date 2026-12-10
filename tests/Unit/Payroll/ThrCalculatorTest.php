<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\ThrCalculator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ThrCalculatorTest extends TestCase
{
    private function d(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }

    public function test_masa_kerja_dihitung_dalam_bulan_penuh(): void
    {
        $c = new ThrCalculator();

        $this->assertSame(14, $c->completedMonths($this->d('2025-01-06'), $this->d('2026-03-20')));
        $this->assertSame(5, $c->completedMonths($this->d('2025-10-15'), $this->d('2026-03-20')));
        $this->assertSame(1, $c->completedMonths($this->d('2026-02-20'), $this->d('2026-03-20')));      // tepat 1 bulan
        $this->assertSame(0, $c->completedMonths($this->d('2026-02-21'), $this->d('2026-03-20')));      // kurang 1 hari
        $this->assertSame(0, $c->completedMonths($this->d('2026-03-01'), $this->d('2026-03-20')));
        $this->assertSame(0, $c->completedMonths($this->d('2026-04-01'), $this->d('2026-03-20')));      // masuk setelah hari raya
        $this->assertSame(0, $c->completedMonths($this->d('2026-03-20'), $this->d('2026-03-20')));
        $this->assertSame(12, $c->completedMonths($this->d('2025-03-20'), $this->d('2026-03-20')));
        $this->assertSame(11, $c->completedMonths($this->d('2025-03-21'), $this->d('2026-03-20')));
        $this->assertSame(12, $c->completedMonths($this->d('2024-12-15'), $this->d('2026-01-14')));     // lintas tahun
    }

    public function test_tanggal_masuk_akhir_bulan_dihitung_penuh_di_bulan_yang_lebih_pendek(): void
    {
        $c = new ThrCalculator();

        $this->assertSame(1, $c->completedMonths($this->d('2026-01-31'), $this->d('2026-02-28')));
        $this->assertSame(3, $c->completedMonths($this->d('2026-01-31'), $this->d('2026-04-30')));
    }

    public function test_nominal_thr_sesuai_permenaker_6_2016(): void
    {
        $c = new ThrCalculator();
        $wage = 12_000_000;

        foreach ([0 => 0, 1 => 1_000_000, 5 => 5_000_000, 7 => 7_000_000, 11 => 11_000_000, 12 => 12_000_000, 14 => 12_000_000, 40 => 12_000_000] as $months => $expected) {
            $this->assertSame($expected, $c->amount($wage, $months), "Masa kerja {$months} bulan");
        }
    }

    public function test_pembulatan_setengah_ke_atas_dan_upah_nol(): void
    {
        $c = new ThrCalculator();

        $this->assertSame(5_833_333, $c->amount(10_000_000, 7));   // 5.833.333,33
        $this->assertSame(3, $c->amount(5, 6));                   // 2,5 dibulatkan ke atas
        $this->assertSame(0, $c->amount(0, 12));
    }

    public function test_upah_negatif_ditolak(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new ThrCalculator())->amount(-1, 5);
    }

    public function test_pekerja_yang_berhenti_dalam_30_hari_sebelum_hari_raya_tetap_berhak(): void
    {
        $c = new ThrCalculator();
        $holiday = $this->d('2026-03-20');

        $this->assertTrue($c->eligible(null, $holiday));
        $this->assertTrue($c->eligible($this->d('2026-02-18'), $holiday));   // tepat 30 hari sebelumnya
        $this->assertFalse($c->eligible($this->d('2026-02-17'), $holiday));  // 31 hari sebelumnya
        $this->assertTrue($c->eligible($this->d('2026-04-30'), $holiday));   // berhenti setelah hari raya
    }
}
