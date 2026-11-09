<?php

namespace Tests\Unit;

use App\Payroll\TerCsvValidator;
use PHPUnit\Framework\TestCase;

class TerCsvValidatorTest extends TestCase
{
    private const HEADER = "category,min_gross,max_gross,rate_bps\n";

    private function ok(): string
    {
        return self::HEADER . implode("\n", [
            'A,0,5000000,0', 'A,5000001,10000000,100', 'A,10000001,,3400',
            'B,0,6000000,0', 'B,6000001,12000000,100', 'B,12000001,,3400',
            'C,0,7000000,0', 'C,7000001,14000000,100', 'C,14000001,,3400',
        ]);
    }

    private function validate(string $csv): array
    {
        return (new TerCsvValidator())->validate($csv);
    }

    private function hasError(array $result, string $needle): bool
    {
        foreach ($result['errors'] as $error) {
            if (str_contains($error, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function test_berkas_valid_diterima_tanpa_peringatan(): void
    {
        $result = $this->validate($this->ok());

        $this->assertSame([], $result['errors']);
        $this->assertSame([], $result['warnings']);
        $this->assertCount(9, $result['rows']);
        $this->assertSame(['category' => 'A', 'min' => 10000001, 'max' => null, 'rate_bps' => 3400], $result['rows'][2]);
    }

    public function test_bom_baris_kosong_dan_huruf_kecil_ditoleransi(): void
    {
        $csv = "\xEF\xBB\xBF" . str_replace('A,', 'a,', $this->ok()) . "\n\n";

        $this->assertSame([], $this->validate($csv)['errors']);
    }

    public function test_kolom_effective_from_di_berkas_diabaikan(): void
    {
        $csv = "category,min_gross,max_gross,rate_bps,effective_from\n"
            . "A,0,5,0,2099-01-01\nA,6,,3400,2099-01-01\n"
            . "B,0,5,0,2099-01-01\nB,6,,3400,2099-01-01\n"
            . "C,0,5,0,2099-01-01\nC,6,,3400,2099-01-01\n";

        $result = $this->validate($csv);

        $this->assertSame([], $result['errors']);
        $this->assertArrayNotHasKey('effective_from', $result['rows'][0]);
    }

    public function test_berkas_kosong_atau_header_salah(): void
    {
        $this->assertTrue($this->hasError($this->validate(''), 'kosong'));
        $this->assertTrue($this->hasError($this->validate("kategori;min;max;tarif\nA;0;5;0"), "Kolom 'category' tidak ada"));
    }

    public function test_celah_dan_tumpang_tindih_terdeteksi(): void
    {
        $gap = str_replace('A,5000001,10000000,100', 'A,5000005,10000000,100', $this->ok());
        $overlap = str_replace('A,5000001,10000000,100', 'A,4000000,10000000,100', $this->ok());

        $this->assertTrue($this->hasError($this->validate($gap), 'celah'));
        $this->assertTrue($this->hasError($this->validate($overlap), 'tumpang tindih'));
    }

    public function test_kategori_hilang_atau_tidak_dikenal(): void
    {
        $withoutC = implode("\n", array_filter(explode("\n", $this->ok()), fn ($l) => ! str_starts_with($l, 'C,')));
        $unknown = str_replace('B,0,6000000,0', 'Z,0,6000000,0', $this->ok());

        $this->assertTrue($this->hasError($this->validate($withoutC), 'Kategori C tidak ada'));
        $this->assertTrue($this->hasError($this->validate($unknown), 'kategori harus A, B, atau C'));
    }

    public function test_rentang_terakhir_harus_tanpa_batas_dan_rentang_tengah_harus_berbatas(): void
    {
        $closedLast = str_replace('A,10000001,,3400', 'A,10000001,99999999,3400', $this->ok());
        $openMiddle = str_replace('A,0,5000000,0', 'A,0,,0', $this->ok());

        $this->assertTrue($this->hasError($this->validate($closedLast), 'tanpa batas atas'));
        $this->assertTrue($this->hasError($this->validate($openMiddle), 'masih ada rentang sesudahnya'));
    }

    public function test_tarif_tidak_boleh_turun_dan_harus_valid(): void
    {
        $decreasing = str_replace('A,5000001,10000000,100', 'A,5000001,10000000,0', str_replace('A,0,5000000,0', 'A,0,5000000,50', $this->ok()));
        $tooBig = str_replace('B,6000001,12000000,100', 'B,6000001,12000000,20000', $this->ok());
        $notNumber = str_replace('C,7000001,14000000,100', 'C,7000001,14000000,abc', $this->ok());

        $this->assertTrue($this->hasError($this->validate($decreasing), 'tarif turun'));
        $this->assertTrue($this->hasError($this->validate($tooBig), 'rate_bps'));
        $this->assertTrue($this->hasError($this->validate($notNumber), 'rate_bps'));
    }

    public function test_angka_dengan_pemisah_ribuan_atau_negatif_ditolak(): void
    {
        $thousands = str_replace('A,0,5000000,0', 'A,0,"5.000.000",0', $this->ok());
        $negative = str_replace('A,0,5000000,0', 'A,-1,5000000,0', $this->ok());

        $this->assertTrue($this->hasError($this->validate($thousands), 'max_gross'));
        $this->assertTrue($this->hasError($this->validate($negative), 'min_gross'));
    }

    public function test_peringatan_bila_tarif_awal_bukan_nol_atau_tertinggi_bukan_34_persen(): void
    {
        $csv = str_replace('A,0,5000000,0', 'A,0,5000000,25', str_replace('A,10000001,,3400', 'A,10000001,,3000', $this->ok()));

        $result = $this->validate($csv);

        $this->assertSame([], $result['errors']);
        $this->assertCount(2, $result['warnings']);
    }

    public function test_jumlah_pesan_error_dibatasi(): void
    {
        $lines = [];
        for ($i = 0; $i < 100; $i++) {
            $lines[] = "X,{$i},{$i},0";
        }

        $errors = $this->validate(self::HEADER . implode("\n", $lines))['errors'];

        $this->assertLessThanOrEqual(31, count($errors));
    }
}
