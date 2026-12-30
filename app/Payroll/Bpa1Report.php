<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rekap data untuk mengisi BPA1 (bukti pemotongan PPh 21 pegawai tetap) di Coretax.
 * Ini lembar kerja, bukan bukti potong: dokumen yang sah hanya diterbitkan lewat Coretax.
 * Hanya memuat periode yang sudah terkunci (Disetujui atau Dibayar).
 */
final class Bpa1Report
{
    private const LOCKED = ['approved', 'paid'];

    public const CSV_HEADER = [
        'no_karyawan', 'nama', 'status_ptkp', 'jenis_pemotongan', 'masa_pajak_terakhir', 'jumlah_masa_pajak',
        'gaji_pokok', 'tunjangan_tetap', 'lembur', 'bonus', 'thr', 'koreksi_kurang_bayar', 'premi_jkk_jkm', 'dari_saldo_awal',
        'angka_8_penghasilan_bruto', 'angka_9_biaya_jabatan', 'angka_10_iuran_pensiun_jht', 'angka_11_zakat',
        'angka_12_jumlah_pengurang', 'angka_13_penghasilan_neto', 'angka_15_neto_setahun', 'angka_16_ptkp', 'angka_17_pkp',
        'angka_18_pph_atas_pkp', 'angka_19_pph_terutang', 'angka_21_pph_dikreditkan', 'angka_22_pph_dipotong_sebelumnya',
        'angka_23_pph_masa_terakhir', 'catatan',
    ];

    /** @return array<int, int> tahun yang punya periode terkunci, terbaru dulu */
    public function years(): array
    {
        return DB::table('payroll_periods')->whereIn('status', self::LOCKED)->distinct()->orderByDesc('year')
            ->pluck('year')->map(fn ($y) => (int) $y)->all();
    }

    /** @return Collection<int, array<string, mixed>> satu baris per karyawan yang masa pajak terakhirnya sudah terkunci */
    public function forYear(int $year): Collection
    {
        $lastItems = $this->lastItemsQuery($year)->orderBy('p.month')->get(['i.employee_id', 'i.params_snapshot', 'p.month'])
            ->keyBy('employee_id');

        if ($lastItems->isEmpty()) {
            return collect();
        }

        return Employee::whereIn('id', $lastItems->keys()->all())->with('position')->orderBy('employee_number')->get()
            ->map(fn (Employee $employee) => $this->build($employee, $year, $lastItems->get($employee->id)))
            ->filter()->values();
    }

    /** @return array<string, mixed>|null */
    public function forEmployee(Employee $employee, int $year): ?array
    {
        $last = $this->lastItemsQuery($year)->where('i.employee_id', $employee->id)->orderByDesc('p.month')
            ->first(['i.employee_id', 'i.params_snapshot', 'p.month']);

        return $last === null ? null : $this->build($employee->loadMissing('position'), $year, $last);
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    public function toCsv(Collection $rows, int $year): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, self::CSV_HEADER, ',', '"', '');

        foreach ($rows as $row) {
            $b = $row['breakdown'];
            fputcsv($handle, [
                $row['employee_number'], $this->safe($row['name']), $row['ptkp_status'], $row['kind'], $this->monthLabel($year, $row['last_month']), $row['months'],
                $b['gaji'], $b['tunjangan'], $b['lembur'], $b['bonus'], $b['thr'], $b['koreksi'], $b['premi'], $b['saldo_awal'],
                $row['gross_year'], $row['job_cost'], $row['pension'], $row['zakat'], $row['total_deductions'], $row['net_income'], $row['net_income'],
                $row['ptkp'], $row['pkp'], $row['annual_tax'], $row['annual_tax'], $row['annual_tax'], $row['withheld_before'], $row['tax_this_period'],
                $this->safe(implode(' | ', $row['warnings'])),
            ], ',', '"', '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return "\xEF\xBB\xBF" . $csv;
    }

    public function monthLabel(int $year, int $month): string
    {
        return Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F Y');
    }

    private function lastItemsQuery(int $year)
    {
        return DB::table('payroll_items as i')
            ->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('p.year', $year)
            ->whereIn('p.status', self::LOCKED)
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(i.params_snapshot, '\$.pph21_method')) = 'annual'");
    }

    /** @return array<string, mixed>|null */
    private function build(Employee $employee, int $year, object $lastItem): ?array
    {
        $snapshot = json_decode((string) $lastItem->params_snapshot, true);
        $last = is_array($snapshot) ? ($snapshot['last_period'] ?? null) : null;

        if (! is_array($last)) {
            return null;
        }

        $lastMonth = (int) $lastItem->month;
        $opening = $last['opening_balance'] ?? null;

        $items = DB::table('payroll_items as i')
            ->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('i.employee_id', $employee->id)->where('p.year', $year)
            ->whereIn('p.status', self::LOCKED)->where('p.month', '<=', $lastMonth)
            ->get(['i.id', 'i.gross_tax', 'i.bpjs_company']);

        $sums = ['gaji' => 0, 'tunjangan' => 0, 'lembur' => 0, 'bonus' => 0, 'thr' => 0, 'koreksi' => 0];

        if ($items->isNotEmpty()) {
            foreach (DB::table('payroll_item_lines')->whereIn('item_id', $items->pluck('id')->all())->get(['label', 'amount']) as $line) {
                $label = (string) $line->label;
                $key = match (true) {
                    str_starts_with($label, 'Gaji pokok') => 'gaji',
                    str_starts_with($label, 'Tunjangan tetap') => 'tunjangan',
                    $label === 'Lembur' => 'lembur',
                    str_starts_with($label, 'Bonus') => 'bonus',
                    $label === 'THR' => 'thr',
                    str_starts_with($label, 'Koreksi gaji') => 'koreksi',
                    default => null,
                };

                if ($key !== null) {
                    $sums[$key] += (int) $line->amount;
                }
            }
        }

        $premi = (int) $items->sum('bpjs_company');
        $systemGross = (int) $items->sum('gross_tax');
        $openingGross = (int) ($opening['gross_tax'] ?? 0);
        $unclassified = $systemGross - array_sum($sums) - $premi;

        $months = (int) $last['months'];
        $jobCost = (int) $last['job_cost'];
        $pension = (int) $last['pension'];
        $zakat = (int) $last['zakat'];
        $taxThisPeriod = (int) $last['tax_this_period'];

        $warnings = [];

        if ($opening !== null) {
            $warnings[] = 'Bulan sebelum aplikasi ini dipakai (sampai bulan ke-' . (int) $opening['through_month'] . ') berasal dari saldo awal: rincian penghasilan hanya tersedia sebagai satu total.';
        }
        if ($unclassified !== 0) {
            $warnings[] = 'Rincian penghasilan berbeda Rp' . number_format(abs($unclassified), 0, ',', '.') . ' dari total bruto sistem: periksa sebelum memakainya.';
        }
        if (! $employee->hasTaxId()) {
            $warnings[] = 'Karyawan tanpa NPWP: pajak setahun sudah memuat tambahan 20%. Periksa cara penyajiannya di Coretax.';
        }
        if ($taxThisPeriod < 0) {
            $warnings[] = 'PPh 21 masa pajak terakhir negatif (lebih potong) dan dikembalikan kepada karyawan: periksa penyajiannya di Coretax.';
        }
        if ($months < 12) {
            $warnings[] = 'Bekerja kurang dari setahun (' . $months . ' masa pajak). Penyetahunan bagi pegawai yang kewajiban pajaknya berakhir atau dimulai di tengah tahun belum didukung.';
        }

        return [
            'employee_id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'name' => $employee->name,
            'position' => $employee->position->name ?? '-',
            'ptkp_status' => $employee->ptkp_status,
            'ptkp_label' => $this->ptkpLabel((string) $employee->ptkp_status),
            'has_tax_id' => $employee->hasTaxId(),
            'npwp_masked' => $this->mask($employee->npwp),
            'nik_masked' => $this->mask($employee->nik_ktp),
            'last_month' => $lastMonth,
            'months' => $months,
            'kind' => $months === 12 ? 'Setahun Penuh' : 'Kurang dari Setahun',
            'breakdown' => $sums + ['premi' => $premi, 'saldo_awal' => $openingGross],
            'gross_year' => (int) $last['gross_year'],
            'job_cost' => $jobCost,
            'pension' => $pension,
            'zakat' => $zakat,
            'total_deductions' => $jobCost + $pension + $zakat,
            'net_income' => (int) $last['net_income'],
            'ptkp' => (int) $last['ptkp'],
            'pkp' => (int) $last['pkp'],
            'annual_tax' => (int) $last['annual_tax'],
            'withheld_before' => (int) $last['withheld_before'],
            'tax_this_period' => $taxThisPeriod,
            'warnings' => $warnings,
        ];
    }

    private function ptkpLabel(string $status): string
    {
        if (preg_match('/^(TK|K)\/(\d)$/', strtoupper($status), $m) !== 1) {
            return $status;
        }

        return ($m[1] === 'K' ? 'Kawin' : 'Tidak Kawin') . ', ' . $m[2] . ' tanggungan';
    }

    /** Identitas disamarkan seperti di slip: dua digit awal dan tiga digit akhir. */
    private function mask(?string $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        $length = strlen($value);

        return $length <= 5 ? str_repeat('•', $length) : substr($value, 0, 2) . str_repeat('•', $length - 5) . substr($value, -3);
    }

    /** Mencegah sel CSV yang diawali rumus dijalankan oleh aplikasi lembar kerja. */
    private function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) ? "'" . $value : $value;
    }
}
