<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PayrollPeriodService
{
    private const WEEKLY_OVERTIME_LIMIT_MINUTES = 18 * 60;

    public function __construct(private readonly RegulationProvider $regulation)
    {
    }

    /**
     * Menghitung (atau menghitung ulang) seluruh payroll satu periode.
     * Hanya boleh saat status draft. Berjalan dalam satu transaksi (NFR-14).
     *
     * @return array<int, string> peringatan yang perlu ditinjau HR
     */
    public function run(int $periodId): array
    {
        return DB::transaction(function () use ($periodId): array {
            $period = DB::table('payroll_periods')->where('id', $periodId)->lockForUpdate()->first();

            if ($period === null) {
                throw new \RuntimeException('Periode payroll tidak ditemukan.');
            }
            if ($period->status !== 'draft') {
                throw new \DomainException('Payroll hanya dapat dihitung saat status draft.');
            }

            $first = Carbon::create((int) $period->year, (int) $period->month, 1)->startOfDay();
            $last = $first->copy()->endOfMonth();

            $calculator = $this->regulation->calculator($first);
            $bpjsParams = $this->regulation->bpjsParams($first);
            $overtime = new OvertimeCalculator($this->regulation->overtimeRules($first));
            $pattern = WorkPattern::from((string) config('payroll.work_pattern', '5'));
            $lastCalculator = null; // hanya dibuat bila ada karyawan di masa pajak terakhir
            $prorator = new ProrationCalculator((string) config('payroll.prorate_method', 'calendar'), $pattern);

            // Hitung ulang dari nol: hapus hasil lama periode ini.
            $oldIds = DB::table('payroll_items')->where('period_id', $periodId)->pluck('id');
            DB::table('payroll_item_lines')->whereIn('item_id', $oldIds)->delete();
            DB::table('payroll_items')->where('period_id', $periodId)->delete();

            $variables = DB::table('monthly_variables')->where('period_id', $periodId)->get()->keyBy('employee_id');
            $thrPayments = DB::table('thr_payments')->where('period_id', $periodId)->pluck('amount', 'employee_id');
            $adjustments = DB::table('payroll_adjustments')->where('target_period_id', $periodId)->orderBy('id')->get()->groupBy('employee_id');
            $adjustmentSources = DB::table('payroll_periods')
                ->whereIn('id', $adjustments->flatten(1)->pluck('period_id')->unique()->all())->get()->keyBy('id');
            $entries = DB::table('overtime_entries')->where('period_id', $periodId)
                ->orderBy('work_date')->get()->groupBy('employee_id');

            $employees = EmployeeScope::query($first, $last)->with('position')->orderBy('id')->get();
            $priorItems = $this->priorItems((int) $period->year, (int) $period->month, $employees->pluck('id')->all());

            $warnings = [];

            foreach ($employees as $employee) {
                $proration = $prorator->forMonth($first, $last, $employee->join_date, $employee->end_date);

                if (! $proration->isFull()) {
                    $warnings[] = "{$employee->name}: masuk/keluar di tengah bulan, gaji pokok dan tunjangan tetap dihitung proporsional ({$proration->describe()}).";
                }

                $v = $variables->get($employee->id);
                $bonus = (int) ($v->bonus ?? 0);
                $penalty = (int) ($v->penalty ?? 0);
                $cashAdvance = (int) ($v->cash_advance ?? 0);

                $baseSalary = (int) $employee->position->base_salary;
                $allowance = (int) $employee->position->fixed_allowance;
                $wage = $baseSalary + $allowance; // upah penuh sebulan: dasar lembur (1/173)

                $paidBase = $proration->apply($baseSalary);
                $paidAllowance = $proration->apply($allowance);
                $paidWage = $paidBase + $paidAllowance;

                [$overtimePay, $weekdayMinutes, $holidayMinutes, $overtimeWarnings] = $this->overtime(
                    $employee, $entries->get($employee->id, collect()), $overtime, $pattern, $wage, $first, $last
                );
                array_push($warnings, ...$overtimeWarnings);

                $thr = (int) ($thrPayments[$employee->id] ?? 0); // THR bagian penghasilan bruto, bukan dasar iuran BPJS
                $adjustRows = $adjustments->get($employee->id, collect());
                $adjustAdd = (int) $adjustRows->where('amount', '>', 0)->sum('amount');    // kurang bayar: masuk bruto pajak bulan ini
                $adjustSub = -(int) $adjustRows->where('amount', '<', 0)->sum('amount');   // lebih bayar: potongan, tidak mengubah pajak
                $grossCash = $paidWage + $overtimePay + $bonus + $thr + $adjustAdd;
                $otherDeductions = $penalty + $cashAdvance + $adjustSub;

                $r = $calculator->calculate(new PayrollInput(
                    ptkpStatus: $employee->ptkp_status,
                    grossCash: $grossCash,
                    bpjsWageBase: $paidWage, // iuran dari upah yang benar-benar dibayarkan bulan ini (asumsi, verifikasi ke BPJS)
                    jkkJkmWageBase: $paidBase, // basis JKK/JKM: gaji pokok (sesuai contoh DDTC), verifikasi
                    otherDeductions: $otherDeductions,
                    hasTaxId: $employee->hasTaxId(),
                ));

                $pph21 = $r->pph21;
                $takeHomePay = $r->takeHomePay;
                $method = 'ter';
                $annual = null;

                // Masa pajak terakhir: Desember, atau bulan karyawan berhenti bekerja.
                $isLastPeriod = (int) $period->month === 12
                    || ($employee->end_date !== null && $employee->end_date->between($first, $last));

                if ($isLastPeriod) {
                    $lastCalculator ??= $this->regulation->lastPeriodCalculator($first);

                    [$result, $lastWarnings, $openingSnapshot] = $this->lastPeriodTax(
                        $employee, $r, $priorItems->get($employee->id, collect()), $lastCalculator, $period
                    );
                    array_push($warnings, ...$lastWarnings);

                    $pph21 = $result->taxThisPeriod;
                    $takeHomePay = $r->grossCash - $r->bpjsEmployeeTotal - $pph21 - $otherDeductions;
                    $method = 'annual';
                    $annual = $result->toArray() + ($openingSnapshot !== null ? ['opening_balance' => $openingSnapshot] : []);
                }

                if ($takeHomePay < 0) {
                    $warnings[] = "{$employee->name}: take home pay negatif, periksa potongan.";
                }

                $snapshot = [
                    'effective_date' => $first->toDateString(),
                    'pph21_method' => $method,
                    'ter_category' => $r->terCategory->value,
                    'ter_rate_bps' => $r->terRateBps,
                    'no_tax_id_penalty' => $r->noTaxIdPenaltyApplied,
                    'work_pattern' => $pattern->value,
                    'overtime_minutes' => ['weekday' => $weekdayMinutes, 'holiday' => $holidayMinutes],
                    'bpjs' => get_object_vars($bpjsParams),
                ];
                if ($annual !== null) {
                    $snapshot['last_period'] = $annual;
                }
                if (! $proration->isFull()) {
                    $snapshot['proration'] = $proration->toArray();
                }

                $itemId = DB::table('payroll_items')->insertGetId([
                    'period_id' => $periodId,
                    'employee_id' => $employee->id,
                    'gross_cash' => $r->grossCash,
                    'gross_tax' => $r->grossTax,
                    'bpjs_employee' => $r->bpjsEmployeeTotal,
                    'bpjs_company' => $r->jkk + $r->jkm, // porsi perusahaan lain belum dihitung
                    'pension_employee' => $r->jht + $r->jp,
                    'pph21' => $pph21,
                    'other_deductions' => $otherDeductions,
                    'take_home_pay' => $takeHomePay,
                    'params_snapshot' => json_encode($snapshot),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $pphLabel = match (true) {
                    $method === 'annual' && $pph21 < 0 => 'Pengembalian kelebihan PPh 21',
                    $method === 'annual' => 'PPh 21 (masa pajak terakhir)',
                    default => 'PPh 21',
                };

                $suffix = $proration->isFull() ? '' : " (proporsional {$proration->describe()})";

                $lines = [
                    ['Gaji pokok' . $suffix, $paidBase],
                    ['Tunjangan tetap' . $suffix, $paidAllowance],
                    ['Lembur', $overtimePay],
                    ['Bonus/insentif', $bonus],
                    ['THR', $thr],
                    ['JHT karyawan', -$r->jht],
                    ['JP karyawan', -$r->jp],
                    ['BPJS Kesehatan karyawan', -$r->health],
                    [$pphLabel, -$pph21],
                    ['Denda', -$penalty],
                    ['Kasbon', -$cashAdvance],
                ];

                foreach ($adjustRows as $adjustment) {
                    $source = $adjustmentSources->get($adjustment->period_id);
                    $sourceLabel = $source === null ? 'periode lalu' : $this->monthLabel((int) $source->year, (int) $source->month);
                    $amount = (int) $adjustment->amount;
                    $lines[] = [$amount > 0 ? "Koreksi gaji {$sourceLabel}" : "Pengembalian kelebihan bayar {$sourceLabel}", $amount];
                    $warnings[] = sprintf(
                        '%s: koreksi periode %s %s Rp%s diterapkan (%s).',
                        $employee->name, $sourceLabel, $amount > 0 ? 'kurang bayar' : 'lebih bayar',
                        number_format(abs($amount), 0, ',', '.'), $adjustment->reason
                    );
                }

                $rows = [];
                foreach ($lines as [$label, $amount]) {
                    if ($amount === 0 && ! str_starts_with($label, 'Gaji pokok')) {
                        continue;
                    }
                    $rows[] = [
                        'item_id' => $itemId,
                        'component_id' => null,
                        'label' => $label,
                        'amount' => $amount,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                DB::table('payroll_item_lines')->insert($rows);
            }

            DB::table('payroll_periods')->where('id', $periodId)->update([
                'inputs_fingerprint' => app(PayrollInputsFingerprint::class)->forPeriod($periodId),
                'updated_at' => now(),
            ]);

            return $warnings;
        });
    }

    /**
     * Hasil payroll bulan-bulan sebelumnya pada tahun yang sama, dikelompokkan per karyawan.
     *
     * @param array<int, int> $employeeIds
     * @return Collection<int, Collection<int, object>>
     */
    private function priorItems(int $year, int $month, array $employeeIds): Collection
    {
        if ($month <= 1 || $employeeIds === []) {
            return collect();
        }

        return DB::table('payroll_items as i')
            ->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('p.year', $year)
            ->where('p.month', '<', $month)
            ->whereIn('i.employee_id', $employeeIds)
            ->orderBy('p.month')
            ->get(['i.employee_id', 'i.gross_tax', 'i.pph21', 'i.pension_employee', 'p.month', 'p.status'])
            ->groupBy('employee_id');
    }

    /**
     * @param Collection<int, object> $priors
     * @return array{0: LastPeriodResult, 1: array<int, string>}
     */
    private function lastPeriodTax(
        Employee $employee,
        PayrollResult $r,
        Collection $priors,
        LastPeriodTaxCalculator $calculator,
        object $period,
    ): array {
        $year = (int) $period->year;
        $month = (int) $period->month;

        // Data bulan sebelumnya harus final, supaya hasil Desember tidak berubah di kemudian hari.
        foreach ($priors as $prior) {
            if (! in_array($prior->status, ['approved', 'paid'], true)) {
                throw new \DomainException(
                    "{$employee->name}: periode {$this->monthLabel($year, (int) $prior->month)} belum disetujui, "
                    . 'sehingga PPh 21 masa pajak terakhir tidak dapat dihitung.'
                );
            }
        }

        $opening = DB::table('tax_opening_balances')->where('employee_id', $employee->id)->where('year', $year)->first();

        if ($opening !== null) {
            if ((int) $opening->through_month >= $month) {
                throw new \DomainException(
                    "{$employee->name}: saldo awal pajak mencakup sampai bulan {$this->monthLabel($year, (int) $opening->through_month)}, "
                    . "tidak konsisten dengan masa pajak terakhir {$this->monthLabel($year, $month)}. Periksa menu Saldo Awal Pajak."
                );
            }

            if ($priors->contains(fn ($prior) => (int) $prior->month <= (int) $opening->through_month)) {
                throw new \DomainException(
                    "{$employee->name}: sudah punya payroll di aplikasi untuk bulan yang juga dicakup saldo awal pajak "
                    . "(sampai {$this->monthLabel($year, (int) $opening->through_month)}), sehingga akan terhitung ganda. "
                    . 'Hapus saldo awalnya atau sesuaikan bulan cakupannya di menu Saldo Awal Pajak.'
                );
            }
        }

        $warnings = [];
        $startMonth = $employee->join_date->year === $year ? $employee->join_date->month : 1;
        if ($opening !== null) {
            $startMonth = max($startMonth, (int) $opening->through_month + 1);
        }
        $have = $priors->pluck('month')->map(fn ($m) => (int) $m)->all();
        $missing = $startMonth <= $month - 1
            ? array_values(array_diff(range($startMonth, $month - 1), $have))
            : [];

        if ($missing !== []) {
            $warnings[] = sprintf(
                '%s: data PPh 21 untuk %d bulan sebelumnya tidak ditemukan di sistem (%s sampai %s). '
                . 'Hasil PPh 21 masa pajak terakhir dapat tidak akurat, periksa sebelum diverifikasi.',
                $employee->name,
                count($missing),
                $this->monthLabel($year, $missing[0]),
                $this->monthLabel($year, end($missing)),
            );
        }

        $result = $calculator->calculate(new LastPeriodInput(
            ptkpStatus: $employee->ptkp_status,
            grossYear: (int) $priors->sum('gross_tax') + $r->grossTax + (int) ($opening->gross_tax_total ?? 0),
            pensionYear: (int) $priors->sum('pension_employee') + $r->jht + $r->jp + (int) ($opening->pension_total ?? 0),
            zakatYear: 0,
            months: $priors->count() + 1 + (int) ($opening->months ?? 0),
            withheldBefore: (int) $priors->sum('pph21') + (int) ($opening->pph21_withheld_total ?? 0),
            hasTaxId: $employee->hasTaxId(),
        ));

        if ($result->taxThisPeriod < 0) {
            $warnings[] = sprintf(
                '%s: PPh 21 masa pajak terakhir lebih potong Rp%s, dikembalikan kepada karyawan (ditambahkan ke take home pay).',
                $employee->name,
                number_format(-$result->taxThisPeriod, 0, ',', '.')
            );
        }

        $openingSnapshot = $opening === null ? null : [
            'through_month' => (int) $opening->through_month,
            'months' => (int) $opening->months,
            'gross_tax' => (int) $opening->gross_tax_total,
            'pension' => (int) $opening->pension_total,
            'withheld' => (int) $opening->pph21_withheld_total,
        ];

        return [$result, $warnings, $openingSnapshot];
    }

    private function monthLabel(int $year, int $month): string
    {
        return Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F Y');
    }

    /**
     * Lembur dihitung per hari (tier dan batas harian berlaku per hari), lalu dijumlahkan
     * dan dibulatkan sekali untuk satu bulan.
     *
     * @param Collection<int, object> $entries
     * @return array{0: int, 1: int, 2: int, 3: array<int, string>} [upah, menit hari kerja, menit libur, peringatan]
     */
    private function overtime(
        Employee $employee,
        Collection $entries,
        OvertimeCalculator $calculator,
        WorkPattern $pattern,
        int $wage,
        Carbon $first,
        Carbon $last,
    ): array {
        $weighted = 0;
        $weekdayMinutes = 0;
        $holidayMinutes = 0;
        $perWeek = [];

        foreach ($entries as $entry) {
            $date = Carbon::parse($entry->work_date);
            $label = $date->format('d/m/Y');

            if ($date->lt($first) || $date->gt($last)) {
                throw new \DomainException("{$employee->name}: tanggal lembur {$label} di luar periode payroll.");
            }

            $type = OvertimeDayType::from($entry->day_type);
            $minutes = (int) $entry->minutes;

            try {
                $weighted += $calculator->weightedMinutes($type, $pattern, $minutes);
            } catch (\DomainException $e) {
                throw new \DomainException("{$employee->name} ({$label}): {$e->getMessage()}");
            }

            if ($type === OvertimeDayType::Weekday) {
                $weekdayMinutes += $minutes;
                $week = $date->format('o-\WW');
                $perWeek[$week] = ($perWeek[$week] ?? 0) + $minutes;
            } else {
                $holidayMinutes += $minutes;
            }
        }

        // Minggu yang melewati batas bulan hanya terhitung sebagian, jadi ini peringatan, bukan penolakan.
        $warnings = [];
        foreach ($perWeek as $week => $minutes) {
            if ($minutes > self::WEEKLY_OVERTIME_LIMIT_MINUTES) {
                $warnings[] = "{$employee->name}: lembur hari kerja minggu {$week} melebihi 18 jam per minggu.";
            }
        }

        return [$calculator->payFromWeighted($wage, $weighted), $weekdayMinutes, $holidayMinutes, $warnings];
    }
}
