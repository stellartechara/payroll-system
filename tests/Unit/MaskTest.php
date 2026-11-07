<?php

namespace Tests\Unit;

use App\Support\Mask;
use PHPUnit\Framework\TestCase;

class MaskTest extends TestCase
{
    public function test_nik_menampilkan_4_digit_awal_dan_akhir(): void
    {
        $this->assertSame('3301••••••••0001', Mask::nik('3301012345670001'));
    }

    public function test_rekening_hanya_menampilkan_4_digit_terakhir(): void
    {
        $this->assertSame('••••••7890', Mask::account('1234567890'));
    }

    public function test_nilai_pendek_disamarkan_seluruhnya(): void
    {
        $this->assertSame('•••', Mask::nik('123'));
    }

    public function test_kosong_ditampilkan_sebagai_strip(): void
    {
        $this->assertSame('-', Mask::nik(null));
        $this->assertSame('-', Mask::npwp(''));
    }
}
