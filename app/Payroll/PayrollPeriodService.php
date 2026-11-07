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

            // Hitung ulang dari nol: hapus hasil lama periode ini.
            $oldIds = DB::table('payroll_items')->where('period_id', $periodId)->pluck('id');
            DB::table('payroll_item_lines')->whereIn('item_id', $oldIds)->delete();
            DB::table('payroll_items')->where('period_id', $periodId)->delete();

            $variables = DB::table('monthly_variables')->where('period_id', $periodId)->get()->keyBy('employee_id');
            $entries = DB::table('overtime_entries')->where('period_id', $periodId)
                ->orderBy('work_date')->get()->groupBy('employee_id');

            $employees = EmployeeScope::query($first, $last)->with('position')->orderBy('id')->get();

            $warnings = [];

            foreach ($employees as $employee) {
                if ($employee->join_date->gt($first)
                    || ($employee->end_date !== null && $employee->end_date->lt($last))) {
                    $warnings[] = "{$employee->name}: masuk/keluar di tengah bulan, pro-rata belum didukung (dihitung penuh).";
                }

                $v = $variables->get($employee->id);
                $bonus = (int) ($v->bonus ?? 0);
                $penalty = (int) ($v->penalty ?? 0);
                $cashAdvance = (int) ($v->cash_advance ?? 0);

                $baseSalary = (int) $employee->position->base_salary;
                $allowance = (int) $employee->position->fixed_allowance;
                $wage = $baseSalary + $allowance;

                [$overtimePay, $weekdayMinutes, $holidayMinutes, $overtimeWarnings] = $this->overtime(
                    $employee, $entries->get($employee->id, collect()), $overtime, $pattern, $wage, $first, $last
                );
                array_push($warnings, ...$overtimeWarnings);

                $grossCash = $wage + $overtimePay + $bonus;
                $otherDeductions = $penalty + $cashAdvance;

                $r = $calculator->calculate(new PayrollInput(
                    ptkpStatus: $employee->ptkp_status,
                    grossCash: $grossCash,
                    bpjsWageBase: $wage,
                    jkkJkmWageBase: $baseSalary, // basis JKK/JKM: gaji pokok (sesuai contoh DDTC), verifikasi
                    otherDeductions: $otherDeductions,
                    hasTaxId: $employee->hasTaxId(),
                ));

                if ($r->takeHomePay < 0) {
                    $warnings[] = "{$employee->name}: take home pay negatif, periksa potongan.";
                }

                $snapshot = [
                    'effective_date' => $first->toDateString(),
                    'ter_category' => $r->terCategory->value,
                    'ter_rate_bps' => $r->terRateBps,
                    'no_tax_id_penalty' => $r->noTaxIdPenaltyApplied,
                    'work_pattern' => $pattern->value,
                    'overtime_minutes' => ['weekday' => $weekdayMinutes, 'holiday' => $holidayMinutes],
                    'bpjs' => get_object_vars($bpjsParams),
                ];

                $itemId = DB::table('payroll_items')->insertGetId([
                    'period_id' => $periodId,
                    'employee_id' => $employee->id,
                    'gross_cash' => $r->grossCash,
                    'gross_tax' => $r->grossTax,
                    'bpjs_employee' => $r->bpjsEmployeeTotal,
                    'bpjs_company' => $r->jkk + $r->jkm, // porsi perusahaan lain belum dihitung
                    'pph21' => $r->pph21,
                    'other_deductions' => $otherDeductions,
                    'take_home_pay' => $r->takeHomePay,
                    'params_snapshot' => json_encode($snapshot),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $lines = [
                    ['Gaji pokok', $baseSalary],
                    ['Tunjangan tetap', $allowance],
                    ['Lembur', $overtimePay],
                    ['Bonus/insentif', $bonus],
                    ['JHT karyawan', -$r->jht],
                    ['JP karyawan', -$r->jp],
                    ['BPJS Kesehatan karyawan', -$r->health],
                    ['PPh 21', -$r->pph21],
                    ['Denda', -$penalty],
                    ['Kasbon', -$cashAdvance],
                ];

                $rows = [];
                foreach ($lines as [$label, $amount]) {
                    if ($amount === 0 && $label !== 'Gaji pokok') {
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
