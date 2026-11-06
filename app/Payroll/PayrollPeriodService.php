<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PayrollPeriodService
{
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

            $employees = Employee::with('position')
                ->whereDate('join_date', '<=', $last->toDateString())
                ->where(function ($q) use ($first) {
                    $q->whereNull('end_date')->orWhereDate('end_date', '>=', $first->toDateString());
                })
                ->orderBy('id')
                ->get();

            $warnings = [];

            foreach ($employees as $employee) {
                if ($employee->join_date->gt($first)
                    || ($employee->end_date !== null && $employee->end_date->lt($last))) {
                    $warnings[] = "{$employee->name}: masuk/keluar di tengah bulan, pro-rata belum didukung (dihitung penuh).";
                }

                $v = $variables->get($employee->id);
                $weekdayMinutes = (int) ($v->overtime_weekday_minutes ?? 0);
                $holidayMinutes = (int) ($v->overtime_holiday_minutes ?? 0);
                $bonus = (int) ($v->bonus ?? 0);
                $penalty = (int) ($v->penalty ?? 0);
                $cashAdvance = (int) ($v->cash_advance ?? 0);

                $baseSalary = (int) $employee->position->base_salary;
                $allowance = (int) $employee->position->fixed_allowance;
                $wage = $baseSalary + $allowance;

                try {
                    $overtimePay = $overtime->calculate($wage, OvertimeDayType::Weekday, $pattern, $weekdayMinutes)
                        + $overtime->calculate($wage, OvertimeDayType::Holiday, $pattern, $holidayMinutes);
                } catch (\DomainException $e) {
                    throw new \DomainException("{$employee->name}: {$e->getMessage()}");
                }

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

            return $warnings;
        });
    }
}