<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\OpeningBalanceCsv;
use PHPUnit\Framework\TestCase;

final class OpeningBalanceCsvTest extends TestCase
{
    private const HEADER = "employee_number,through_month,gross_tax_total,pension_total,pph21_withheld_total\n";

    public function test_parse_amount_menerima_titik_ribuan_dan_menolak_desimal_atau_minus(): void
    {
        foreach ([
            '270720000' => 270_720_000, '270.720.000' => 270_720_000, 'Rp 270.720.000' => 270_720_000,
            'rp270.720.000' => 270_720_000, '0' => 0, '1.000' => 1000,
        ] as $input => $expected) {
            $this->assertSame($expected, OpeningBalanceCsv::parseAmount((string) $input), "Input {$input}");
        }

        foreach (['1234.56', '-5', '12,5', 'abc', '', '1.00', '99999999999999'] as $input) {
            $this->assertNull(OpeningBalanceCsv::parseAmount($input), "Input '{$input}' seharusnya ditolak");
        }
    }

    public function test_pemisah_koma_dengan_bom_kolom_nama_dan_baris_kosong(): void
    {
        $csv = "\xEF\xBB\xBFemployee_number,name,through_month,months,gross_tax_total,pension_total,pph21_withheld_total\n"
            . "EMP-1,Budi,9,,300720000,900000,42299200\n"
            . "EMP-2,Sari,,,,,\n"
            . ",,,,,,\n"
            . "EMP-3,Dewi,9,8,\"270.720.000\",810000,\"35.190.000\"\n";

        $result = (new OpeningBalanceCsv())->parse($csv);

        $this->assertSame([], $result['errors']);
        $this->assertCount(2, $result['rows']);                       // baris tanpa isian dilewati
        $this->assertNull($result['rows'][0]['data']['months']);       // kosong = dihitung otomatis
        $this->assertSame(8, $result['rows'][1]['data']['months']);
        $this->assertSame(270_720_000, $result['rows'][1]['data']['gross_tax_total']);
        $this->assertSame(35_190_000, $result['rows'][1]['data']['pph21_withheld_total']);
        $this->assertSame([2, 5], [$result['rows'][0]['line'], $result['rows'][1]['line']]);
    }

    public function test_pemisah_titik_koma_seperti_excel_indonesia(): void
    {
        $csv = "employee_number;through_month;gross_tax_total;pension_total;pph21_withheld_total\r\nEMP-1;9;300.720.000;900.000;42.299.200\r\n";

        $result = (new OpeningBalanceCsv())->parse($csv);

        $this->assertSame([], $result['errors']);
        $this->assertSame(300_720_000, $result['rows'][0]['data']['gross_tax_total']);
        $this->assertSame(42_299_200, $result['rows'][0]['data']['pph21_withheld_total']);
    }

    public function test_berkas_kosong_dan_kolom_wajib_hilang(): void
    {
        $this->assertSame(['Berkas kosong.'], (new OpeningBalanceCsv())->parse('')['errors']);
        $this->assertNotSame([], (new OpeningBalanceCsv())->parse("employee_number,through_month\nEMP-1,9\n")['errors']);
    }

    public function test_galat_per_baris_menyebut_nomor_barisnya_dan_tidak_menerima_baris_mana_pun(): void
    {
        $csv = self::HEADER
            . "EMP-1,9,100,,50\n"          // baris 2: iuran belum diisi
            . "EMP-2,9,1234.56,10,5\n"     // baris 3: desimal
            . "EMP-3,9,100,10,5\n"
            . "EMP-3,9,100,10,5\n"         // baris 5: duplikat
            . ",9,100,10,5\n";             // baris 6: tanpa nomor

        $result = (new OpeningBalanceCsv())->parse($csv);
        $all = implode("\n", $result['errors']);

        $this->assertSame([], $result['rows']);
        $this->assertStringContainsString('Baris 2', $all);
        $this->assertStringContainsString('pension_total', $all);
        $this->assertStringContainsString('tanpa desimal', $all);
        $this->assertStringContainsString('Baris 5', $all);
        $this->assertStringContainsString('lebih dari sekali', $all);
        $this->assertStringContainsString('Baris 6', $all);
        $this->assertStringContainsString('no. karyawan kosong', $all);
    }

    public function test_jumlah_pesan_galat_dibatasi(): void
    {
        $csv = self::HEADER;
        for ($i = 0; $i < 100; $i++) {
            $csv .= "E{$i},9,x,1,1\n";
        }

        $this->assertLessThanOrEqual(31, count((new OpeningBalanceCsv())->parse($csv)['errors']));
    }
}
