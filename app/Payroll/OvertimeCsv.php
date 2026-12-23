<?php

declare(strict_types=1);

namespace App\Payroll;

/**
 * Membaca berkas CSV lembur per hari (pemisah koma atau titik koma, seperti hasil Excel berbahasa Indonesia).
 * Kolom: employee_number, work_date, day_type, minutes. Nama kolom dan jenis hari berbahasa Indonesia juga diterima.
 */
final class OvertimeCsv
{
    public const MAX_ROWS = 5000;
    public const MAX_MINUTES = 1440;
    private const MAX_ERRORS = 30;

    private const COLUMN_ALIASES = [
        'employee_number' => ['employee_number', 'nomor_karyawan', 'no_karyawan'],
        'work_date' => ['work_date', 'tanggal'],
        'day_type' => ['day_type', 'jenis_hari'],
        'minutes' => ['minutes', 'menit', 'durasi_menit'],
    ];

    private const DAY_TYPES = [
        'weekday' => ['weekday', 'hari_kerja', 'kerja', 'biasa'],
        'holiday' => ['holiday', 'libur', 'hari_libur', 'libur_nasional'],
    ];

    /**
     * Baris yang kolom tanggal, jenis hari, dan durasinya kosong semua dilewati (templat berisi satu baris per karyawan).
     *
     * @return array{rows: array<int, array{line: int, employee_number: string, work_date: string, day_type: string, minutes: int}>, errors: array<int, string>}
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
                $header = array_map(fn ($h) => (string) preg_replace('/\s+/', '_', strtolower(trim((string) $h))), $cells);
            }
        }

        $index = [];
        $errors = [];

        foreach (self::COLUMN_ALIASES as $column => $aliases) {
            foreach ($aliases as $alias) {
                $position = $header === null ? false : array_search($alias, $header, true);
                if ($position !== false) {
                    $index[$column] = (int) $position;
                    break;
                }
            }

            if (! isset($index[$column])) {
                $errors[] = "Kolom '{$column}' tidak ada di baris judul (nama lain yang diterima: " . implode(', ', array_slice(self::COLUMN_ALIASES[$column], 1)) . ').';
            }
        }

        if ($errors !== []) {
            fclose($handle);

            return ['rows' => [], 'errors' => $errors];
        }

        $rows = [];
        $seen = [];

        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $line++;

            if ($cells === [null]) {
                continue;
            }

            $number = trim((string) ($cells[$index['employee_number']] ?? ''));
            $rawDate = trim((string) ($cells[$index['work_date']] ?? ''));
            $rawType = trim((string) ($cells[$index['day_type']] ?? ''));
            $rawMinutes = trim((string) ($cells[$index['minutes']] ?? ''));

            if ($rawDate === '' && $rawType === '' && $rawMinutes === '') {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                $errors[] = 'Baris terlalu banyak (maksimal ' . self::MAX_ROWS . ').';
                break;
            }

            if ($number === '') {
                $errors[] = "Baris {$line}: no. karyawan kosong.";
                continue;
            }

            $problem = false;

            $date = self::parseDate($rawDate);
            if ($date === null) {
                $errors[] = "Baris {$line} ({$number}): tanggal '{$rawDate}' tidak valid. Gunakan 2026-03-15 atau 15/03/2026.";
                $problem = true;
            }

            $type = self::parseDayType($rawType);
            if ($type === null) {
                $errors[] = "Baris {$line} ({$number}): jenis hari '{$rawType}' tidak dikenal. Gunakan hari_kerja atau libur.";
                $problem = true;
            }

            if (preg_match('/^\d{1,4}$/', $rawMinutes) !== 1 || (int) $rawMinutes < 1 || (int) $rawMinutes > self::MAX_MINUTES) {
                $errors[] = "Baris {$line} ({$number}): durasi harus angka bulat menit antara 1 dan " . self::MAX_MINUTES . ' (jam dikali 60).';
                $problem = true;
            }

            if ($problem) {
                continue;
            }

            $key = $number . '|' . $date;
            if (isset($seen[$key])) {
                $errors[] = "Baris {$line}: {$number} pada {$date} muncul lebih dari sekali (juga di baris {$seen[$key]}). Satu catatan per karyawan per hari.";
                continue;
            }
            $seen[$key] = $line;

            $rows[] = ['line' => $line, 'employee_number' => $number, 'work_date' => $date, 'day_type' => $type, 'minutes' => (int) $rawMinutes];
        }

        fclose($handle);

        if (count($errors) > self::MAX_ERRORS) {
            $more = count($errors) - self::MAX_ERRORS;
            $errors = array_slice($errors, 0, self::MAX_ERRORS);
            $errors[] = "... dan {$more} masalah lain.";
        }

        return ['rows' => $errors === [] ? $rows : [], 'errors' => $errors];
    }

    /** "2026-03-15", "15/03/2026", dan "15-03-2026" menjadi "2026-03-15". Tanggal yang tidak ada di kalender ditolak. */
    public static function parseDate(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m) === 1) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/', $value, $m) === 1) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /** Mengembalikan "weekday" atau "holiday", atau null bila tidak dikenal. */
    public static function parseDayType(string $value): ?string
    {
        $normalized = str_replace([' ', '-'], '_', strtolower(trim($value)));

        foreach (self::DAY_TYPES as $type => $aliases) {
            if (in_array($normalized, $aliases, true)) {
                return $type;
            }
        }

        return null;
    }
}
