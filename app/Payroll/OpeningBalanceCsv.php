<?php

declare(strict_types=1);

namespace App\Payroll;

/** Membaca berkas CSV saldo awal pajak (pemisah koma atau titik koma, seperti hasil Excel berbahasa Indonesia). */
final class OpeningBalanceCsv
{
    public const MAX_ROWS = 2000;
    private const MAX_ERRORS = 30;
    private const REQUIRED = ['employee_number', 'through_month', 'gross_tax_total', 'pension_total', 'pph21_withheld_total'];
    private const VALUE_COLUMNS = ['through_month', 'months', 'gross_tax_total', 'pension_total', 'pph21_withheld_total'];

    /**
     * Baris yang seluruh isiannya kosong dilewati. Nominal ditulis angka bulat rupiah, boleh dengan titik ribuan.
     *
     * @return array{rows: array<int, array{line: int, employee_number: string, data: array<string, int|null>}>, errors: array<int, string>}
     */
    public function parse(string $csv): array
    {
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);

        $firstLine = '';
        while (($peek = fgets($handle)) !== false) {
            if (trim($peek) !== '') {
                $firstLine = $peek;
                break;
            }
        }
        rewind($handle);

        if ($firstLine === '') {
            fclose($handle);

            return ['rows' => [], 'errors' => ['Berkas kosong.']];
        }

        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $header = null;
        $line = 0;
        while ($header === null && ($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells !== [null]) {
                $header = array_map(fn ($h) => strtolower(trim((string) $h)), $cells);
            }
        }

        $errors = [];

        foreach (self::REQUIRED as $column) {
            if ($header === null || ! in_array($column, $header, true)) {
                $errors[] = "Kolom '{$column}' tidak ada di baris judul.";
            }
        }

        if ($errors !== []) {
            fclose($handle);

            return ['rows' => [], 'errors' => $errors];
        }

        $index = array_flip($header);
        $rows = [];
        $seen = [];

        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $line++;

            if ($cells === [null]) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                $errors[] = 'Baris terlalu banyak (maksimal ' . self::MAX_ROWS . ').';
                break;
            }

            $number = trim((string) ($cells[$index['employee_number']] ?? ''));
            $raw = [];
            foreach (self::VALUE_COLUMNS as $column) {
                $raw[$column] = isset($index[$column]) ? trim((string) ($cells[$index[$column]] ?? '')) : '';
            }

            if (implode('', $raw) === '') {
                continue; // karyawan tanpa saldo awal: dilewati
            }

            if ($number === '') {
                $errors[] = "Baris {$line}: no. karyawan kosong.";
                continue;
            }

            if (isset($seen[$number])) {
                $errors[] = "Baris {$line}: no. karyawan {$number} muncul lebih dari sekali (juga di baris {$seen[$number]}).";
                continue;
            }
            $seen[$number] = $line;

            $data = [];
            $valid = true;

            foreach (self::VALUE_COLUMNS as $column) {
                $value = $raw[$column];

                if ($value === '') {
                    if ($column === 'months') {
                        $data[$column] = null; // dihitung otomatis
                        continue;
                    }
                    $errors[] = "Baris {$line} ({$number}): kolom {$column} belum diisi.";
                    $valid = false;
                    continue;
                }

                $parsed = in_array($column, ['through_month', 'months'], true)
                    ? (preg_match('/^\d{1,2}$/', $value) === 1 ? (int) $value : null)
                    : self::parseAmount($value);

                if ($parsed === null) {
                    $errors[] = "Baris {$line} ({$number}): kolom {$column} harus berupa angka bulat tanpa desimal.";
                    $valid = false;
                    continue;
                }

                $data[$column] = $parsed;
            }

            if ($valid) {
                $rows[] = ['line' => $line, 'employee_number' => $number, 'data' => $data];
            }
        }

        fclose($handle);

        if (count($errors) > self::MAX_ERRORS) {
            $more = count($errors) - self::MAX_ERRORS;
            $errors = array_slice($errors, 0, self::MAX_ERRORS);
            $errors[] = "... dan {$more} masalah lain.";
        }

        return ['rows' => $errors === [] ? $rows : [], 'errors' => $errors];
    }

    /** "270.720.000", "Rp 270.720.000", dan "270720000" menjadi 270720000. Desimal dan tanda minus ditolak. */
    public static function parseAmount(string $value): ?int
    {
        $value = trim(str_ireplace(['Rp', "\xC2\xA0", ' '], '', $value));

        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $value) === 1) {
            $value = str_replace('.', '', $value);
        }

        if (preg_match('/^\d{1,13}$/', $value) !== 1) {
            return null;
        }

        return (int) $value;
    }
}
