<?php

declare(strict_types=1);

namespace Tests\Unit\Payroll;

use App\Payroll\OvertimeCsv;
use PHPUnit\Framework\TestCase;

final class OvertimeCsvTest extends TestCase
{
    private const HEADER = "employee_number,work_date,day_type,minutes\n";

    public function test_format_tanggal_yang_diterima_dan_ditolak(): void
    {
        foreach ([
            '2026-03-15' => '2026-03-15', '15/03/2026' => '2026-03-15', '15-03-2026' => '2026-03-15',
            '5/3/2026' => '2026-03-05', '2026-3-5' => '2026-03-05', '29/02/2028' => '2028-02-29',
        ] as $input => $expected) {
            $this->assertSame($expected, OvertimeCsv::parseDate((string) $input), "Input {$input}");
        }

        foreach (['2026-02-30', '31/04/2026', '29/02/2026', '15.03.2026', 'besok', ''] as $input) {
            $this->assertNull(OvertimeCsv::parseDate($input), "Input '{$input}' seharusnya ditolak");
        }
    }

    public function test_jenis_hari_dalam_bahasa_indonesia_dan_inggris(): void
    {
        foreach (['weekday', 'Hari Kerja', 'hari_kerja', 'KERJA'] as $input) {
            $this->assertSame('weekday', OvertimeCsv::parseDayType($input), $input);
        }
        foreach (['holiday', 'libur', 'Hari Libur', 'libur-nasional'] as $input) {
            $this->assertSame('holiday', OvertimeCsv::parseDayType($input), $input);
        }
        foreach (['minggu', ''] as $input) {
            $this->assertNull(OvertimeCsv::parseDayType($input), $input);
        }
    }

    public function test_pemisah_koma_dengan_bom_kolom_nama_dan_baris_templat_kosong(): void
    {
        $csv = "\xEF\xBB\xBFemployee_number,name,work_date,day_type,minutes\n"
            . "EMP-1,Budi,2026-03-10,weekday,90\n"
            . "EMP-1,Budi,15/03/2026,libur,300\n"
            . "EMP-2,Sari,,,\n"
            . ",,,,\n";

        $result = (new OvertimeCsv())->parse($csv);

        $this->assertSame([], $result['errors']);
        $this->assertCount(2, $result['rows']);                       // baris tanpa isian dilewati
        $this->assertSame('2026-03-10', $result['rows'][0]['work_date']);
        $this->assertSame(90, $result['rows'][0]['minutes']);
        $this->assertSame(['2026-03-15', 'holiday', 300], [$result['rows'][1]['work_date'], $result['rows'][1]['day_type'], $result['rows'][1]['minutes']]);
        $this->assertSame([2, 3], [$result['rows'][0]['line'], $result['rows'][1]['line']]);
    }

    public function test_pemisah_titik_koma_dengan_judul_kolom_indonesia(): void
    {
        $csv = "nomor_karyawan;tanggal;jenis_hari;menit\r\nEMP-1;10/03/2026;Hari Kerja;90\r\nEMP-3;11/03/2026;libur;60\r\n";

        $result = (new OvertimeCsv())->parse($csv);

        $this->assertSame([], $result['errors']);
        $this->assertCount(2, $result['rows']);
        $this->assertSame('holiday', $result['rows'][1]['day_type']);
    }

    public function test_kolom_wajib_hilang_dan_berkas_kosong(): void
    {
        $result = (new OvertimeCsv())->parse("employee_number,work_date\nEMP-1,2026-03-10\n");

        $this->assertCount(2, $result['errors']);
        $this->assertStringContainsString('day_type', implode(' ', $result['errors']));
        $this->assertStringContainsString('minutes', implode(' ', $result['errors']));
        $this->assertSame(['Berkas kosong.'], (new OvertimeCsv())->parse("\n\n")['errors']);
    }

    public function test_galat_per_baris_menyebut_nomor_barisnya_dan_tidak_menerima_baris_mana_pun(): void
    {
        $csv = self::HEADER
            . "EMP-1,2026-03-10,weekday,90\n"     // baris 2: sah
            . "EMP-1,2026-02-30,weekday,90\n"     // baris 3: tanggal tidak ada
            . "EMP-2,2026-03-11,minggu,90\n"      // baris 4: jenis hari
            . "EMP-4,2026-03-13,weekday,0\n"      // baris 5: nol menit
            . "EMP-4,2026-03-14,weekday,9999\n"   // baris 6: terlalu besar
            . "EMP-5,2026-03-15,weekday,abc\n"    // baris 7: bukan angka
            . "EMP-1,2026-03-10,weekday,60\n"     // baris 8: duplikat dengan baris 2
            . ",2026-03-16,weekday,60\n";         // baris 9: tanpa nomor

        $result = (new OvertimeCsv())->parse($csv);
        $all = implode("\n", $result['errors']);

        $this->assertSame([], $result['rows']);
        foreach (['Baris 3', 'Baris 4', 'Baris 5', 'Baris 6', 'Baris 7', 'Baris 8', 'Baris 9'] as $needle) {
            $this->assertStringContainsString($needle, $all);
        }
        $this->assertStringContainsString('lebih dari sekali', $all);
        $this->assertStringContainsString('baris 2', $all);
        $this->assertStringContainsString('no. karyawan kosong', $all);
    }

    public function test_menit_desimal_ditolak_karena_jam_harus_dikalikan_60(): void
    {
        $result = (new OvertimeCsv())->parse(self::HEADER . "EMP-1,2026-03-10,weekday,1.5\n");

        $this->assertSame([], $result['rows']);
        $this->assertStringContainsString('jam dikali 60', implode(' ', $result['errors']));
    }

    public function test_jumlah_pesan_galat_dibatasi(): void
    {
        $csv = self::HEADER;
        for ($i = 0; $i < 100; $i++) {
            $csv .= "E{$i},x,weekday,60\n";
        }

        $this->assertLessThanOrEqual(31, count((new OvertimeCsv())->parse($csv)['errors']));
    }
}
