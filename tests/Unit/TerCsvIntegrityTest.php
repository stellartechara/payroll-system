<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TerCsvIntegrityTest extends TestCase
{
    private function rows(): array
    {
        $path = __DIR__ . '/../../database/data/ter_rates.csv';

        if (! is_file($path)) {
            $this->markTestSkipped('ter_rates.csv belum ada.');
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $byCategory = [];

        while (($line = fgetcsv($handle)) !== false) {
            if (count($line) !== count($header)) {
                continue;
            }
            $r = array_combine($header, $line);
            $byCategory[$r['category']][] = [
                'min' => (int) $r['min_gross'],
                'max' => $r['max_gross'] === '' ? null : (int) $r['max_gross'],
                'rate' => (int) $r['rate_bps'],
            ];
        }
        fclose($handle);

        foreach ($byCategory as &$list) {
            usort($list, fn ($a, $b) => $a['min'] <=> $b['min']);
        }

        return $byCategory;
    }

    public function test_tiga_kategori_lengkap(): void
    {
        $this->assertEqualsCanonicalizing(['A', 'B', 'C'], array_keys($this->rows()));
    }

    public function test_rentang_menyambung_tanpa_celah_atau_tumpang_tindih(): void
    {
        foreach ($this->rows() as $category => $list) {
            $this->assertSame(0, $list[0]['min'], "Kategori {$category} harus mulai dari 0");

            for ($i = 1; $i < count($list); $i++) {
                $this->assertSame(
                    $list[$i - 1]['max'] + 1,
                    $list[$i]['min'],
                    "Celah/tumpang tindih di kategori {$category} sebelum baris min={$list[$i]['min']}"
                );
            }

            $this->assertNull(end($list)['max'], "Rentang terakhir kategori {$category} harus tanpa batas atas");
        }
    }

    public function test_tarif_tidak_pernah_turun_saat_penghasilan_naik(): void
    {
        foreach ($this->rows() as $category => $list) {
            for ($i = 1; $i < count($list); $i++) {
                $this->assertGreaterThanOrEqual(
                    $list[$i - 1]['rate'],
                    $list[$i]['rate'],
                    "Tarif turun di kategori {$category} pada min={$list[$i]['min']}"
                );
            }
        }
    }

    public function test_titik_awal_dan_akhir_dan_kasus_acuan(): void
    {
        foreach ($this->rows() as $category => $list) {
            $this->assertSame(0, $list[0]['rate'], "Tarif rentang pertama kategori {$category} harus 0%");
            $this->assertSame(3400, end($list)['rate'], "Tarif tertinggi kategori {$category} harus 34%");
        }

        // Kasus acuan DDTCNews: kategori A, bruto Rp30.160.000 dikenai 13%.
        $found = null;
        foreach ($this->rows()['A'] as $row) {
            if (30_160_000 >= $row['min'] && ($row['max'] === null || 30_160_000 <= $row['max'])) {
                $found = $row['rate'];
            }
        }
        $this->assertSame(1300, $found);
    }
}