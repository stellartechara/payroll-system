<?php

declare(strict_types=1);

namespace App\Payroll;

/** Memeriksa berkas CSV tabel TER. Kolom effective_from di berkas (jika ada) diabaikan; tanggal diisi di formulir. */
final class TerCsvValidator
{
    public const MAX_ROWS = 500;
    private const MAX_ERRORS = 30;

    /**
     * @return array{rows: array<int, array{category: string, min: int, max: int|null, rate_bps: int}>, errors: array<int, string>, warnings: array<int, string>}
     */
    public function validate(string $csv): array
    {
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $errors = [];

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);

        $header = fgetcsv($handle);

        if ($header === false || $header === [null]) {
            return ['rows' => [], 'errors' => ['Berkas kosong.'], 'warnings' => []];
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);

        foreach (['category', 'min_gross', 'max_gross', 'rate_bps'] as $column) {
            if (! in_array($column, $header, true)) {
                $errors[] = "Kolom '{$column}' tidak ada di baris pertama (pemisah kolom harus koma).";
            }
        }

        if ($errors !== []) {
            return ['rows' => [], 'errors' => $errors, 'warnings' => []];
        }

        $idx = array_flip($header);
        $rows = [];
        $line = 1;

        while (($cells = fgetcsv($handle)) !== false) {
            $line++;

            if ($cells === [null]) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                $errors[] = 'Baris terlalu banyak (maksimal ' . self::MAX_ROWS . ').';
                break;
            }

            $category = strtoupper(trim((string) ($cells[$idx['category']] ?? '')));
            $min = trim((string) ($cells[$idx['min_gross']] ?? ''));
            $max = trim((string) ($cells[$idx['max_gross']] ?? ''));
            $rate = trim((string) ($cells[$idx['rate_bps']] ?? ''));
            $valid = true;

            if (! in_array($category, ['A', 'B', 'C'], true)) {
                $errors[] = "Baris {$line}: kategori harus A, B, atau C.";
                $valid = false;
            }
            if (! $this->isInt($min)) {
                $errors[] = "Baris {$line}: min_gross harus bilangan bulat tanpa pemisah ribuan.";
                $valid = false;
            }
            if ($max !== '' && ! $this->isInt($max)) {
                $errors[] = "Baris {$line}: max_gross harus bilangan bulat atau dikosongkan (rentang terakhir).";
                $valid = false;
            }
            if (! $this->isInt($rate) || (int) $rate > 10000) {
                $errors[] = "Baris {$line}: rate_bps harus bilangan bulat 0 sampai 10000 (13% ditulis 1300).";
                $valid = false;
            }
            if ($valid && $max !== '' && (int) $max < (int) $min) {
                $errors[] = "Baris {$line}: max_gross lebih kecil dari min_gross.";
                $valid = false;
            }

            if ($valid) {
                $rows[] = ['category' => $category, 'min' => (int) $min, 'max' => $max === '' ? null : (int) $max, 'rate_bps' => (int) $rate, 'line' => $line];
            }
        }

        fclose($handle);

        $warnings = [];

        if ($errors === []) {
            [$structureErrors, $warnings] = $this->checkStructure($rows);
            $errors = $structureErrors;
        }

        if (count($errors) > self::MAX_ERRORS) {
            $more = count($errors) - self::MAX_ERRORS;
            $errors = array_slice($errors, 0, self::MAX_ERRORS);
            $errors[] = "... dan {$more} masalah lain.";
        }

        $clean = array_map(fn ($r) => ['category' => $r['category'], 'min' => $r['min'], 'max' => $r['max'], 'rate_bps' => $r['rate_bps']], $rows);

        return ['rows' => $clean, 'errors' => $errors, 'warnings' => $warnings];
    }

    /** @return array{0: array<int, string>, 1: array<int, string>} */
    private function checkStructure(array $rows): array
    {
        $errors = [];
        $warnings = [];
        $byCategory = [];

        foreach ($rows as $row) {
            $byCategory[$row['category']][] = $row;
        }

        foreach (['A', 'B', 'C'] as $category) {
            if (empty($byCategory[$category])) {
                $errors[] = "Kategori {$category} tidak ada.";
                continue;
            }

            $list = $byCategory[$category];
            usort($list, fn ($a, $b) => $a['min'] <=> $b['min']);

            if (count($list) < 2) {
                $errors[] = "Kategori {$category} hanya punya satu rentang, tabel TER minimal memiliki dua.";
            }
            if ($list[0]['min'] !== 0) {
                $errors[] = "Kategori {$category}: rentang pertama harus dimulai dari 0.";
            }

            for ($i = 0; $i < count($list); $i++) {
                $row = $list[$i];
                $isLast = $i === count($list) - 1;

                if ($isLast && $row['max'] !== null) {
                    $errors[] = "Kategori {$category}: rentang terakhir (baris {$row['line']}) harus tanpa batas atas (max_gross kosong).";
                }
                if (! $isLast && $row['max'] === null) {
                    $errors[] = "Kategori {$category}: baris {$row['line']} tanpa batas atas, tetapi masih ada rentang sesudahnya.";
                }
                if ($i > 0) {
                    $prev = $list[$i - 1];

                    if ($prev['max'] !== null && $row['min'] !== $prev['max'] + 1) {
                        $errors[] = $row['min'] <= $prev['max']
                            ? "Kategori {$category}: rentang tumpang tindih antara baris {$prev['line']} dan {$row['line']}."
                            : "Kategori {$category}: ada celah antara baris {$prev['line']} dan {$row['line']} (seharusnya min_gross " . ($prev['max'] + 1) . ').';
                    }
                    if ($row['rate_bps'] < $prev['rate_bps']) {
                        $errors[] = "Kategori {$category}: tarif turun pada baris {$row['line']} (penghasilan naik, tarif tidak boleh turun).";
                    }
                }
            }

            if ($list[0]['rate_bps'] !== 0) {
                $warnings[] = "Kategori {$category}: tarif rentang pertama bukan 0%. Pastikan ini sesuai ketentuan.";
            }
            if (end($list)['rate_bps'] !== 3400) {
                $warnings[] = "Kategori {$category}: tarif tertinggi bukan 34%. Pastikan ini sesuai ketentuan.";
            }
        }

        return [$errors, $warnings];
    }

    private function isInt(string $value): bool
    {
        return $value !== '' && strlen($value) <= 13 && ctype_digit($value);
    }
}
