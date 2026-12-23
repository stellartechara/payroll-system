<?php

declare(strict_types=1);

namespace App\Payroll;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Sidik jari semua masukan perhitungan satu periode. Berubah jika ada masukan yang berubah. */
final class PayrollInputsFingerprint
{
    public function forPeriod(int $periodId): string
    {
        $period = DB::table('payroll_periods')->where('id', $periodId)->first()
            ?? throw new \RuntimeException('Periode payroll tidak ditemukan.');

        $first = Carbon::create((int) $period->year, (int) $period->month, 1)->startOfDay();
        $last = $first->copy()->endOfMonth();

        $employees = EmployeeScope::query($first, $last)->with('position')->orderBy('id')->get()
            ->map(fn ($e) => [
                $e->id,
                $e->position_id,
                (int) $e->position->base_salary,
                (int) $e->position->fixed_allowance,
                $e->ptkp_status,
                $e->hasTaxId(),
                $e->join_date->format('Y-m-d'),
                $e->end_date?->format('Y-m-d'),
            ])->all();

        $variables = DB::table('monthly_variables')->where('period_id', $periodId)
            ->orderBy('employee_id')->get(['employee_id', 'bonus', 'penalty', 'cash_advance'])
            ->map(fn ($r) => [(int) $r->employee_id, (int) $r->bonus, (int) $r->penalty, (int) $r->cash_advance])->all();

        $overtime = DB::table('overtime_entries')->where('period_id', $periodId)
            ->orderBy('employee_id')->orderBy('work_date')
            ->get(['employee_id', 'work_date', 'day_type', 'minutes'])
            ->map(fn ($r) => [(int) $r->employee_id, (string) $r->work_date, $r->day_type, (int) $r->minutes])->all();

        $adjustments = DB::table('payroll_adjustments')->where('target_period_id', $periodId)->orderBy('id')
            ->get(['id', 'employee_id', 'period_id', 'amount'])
            ->map(fn ($r) => [(int) $r->id, (int) $r->employee_id, (int) $r->period_id, (int) $r->amount])
            ->all();

        $thr = DB::table('thr_payments')->where('period_id', $periodId)->orderBy('employee_id')
            ->get(['employee_id', 'holiday_date', 'amount'])
            ->map(fn ($r) => [(int) $r->employee_id, (string) $r->holiday_date, (int) $r->amount])
            ->all();

        $opening = DB::table('tax_opening_balances')->where('year', (int) $period->year)->orderBy('employee_id')
            ->get(['employee_id', 'through_month', 'months', 'gross_tax_total', 'pension_total', 'pph21_withheld_total'])
            ->map(fn ($r) => [(int) $r->employee_id, (int) $r->through_month, (int) $r->months, (int) $r->gross_tax_total, (int) $r->pension_total, (int) $r->pph21_withheld_total])
            ->all();

        $regulation = [
            DB::table('regulation_parameters')->orderBy('id')->get(['key', 'value', 'effective_from'])->all(),
            DB::table('ter_rates')->orderBy('id')->get(['category', 'min_gross', 'max_gross', 'rate_bps', 'effective_from'])->all(),
            DB::table('tax_brackets')->orderBy('id')->get(['layer_order', 'upper_limit', 'rate_bps', 'effective_from'])->all(),
            DB::table('overtime_multipliers')->orderBy('id')
                ->get(['day_type', 'work_pattern', 'tier_order', 'tier_minutes', 'multiplier_x100', 'effective_from'])->all(),
        ];

        return hash('sha256', json_encode([
            'pattern' => (string) config('payroll.work_pattern', '5'),
            'prorate_method' => (string) config('payroll.prorate_method', 'calendar'),
            'employees' => $employees,
            'variables' => $variables,
            'overtime' => $overtime,
            'opening' => $opening,
            'thr' => $thr,
            'adjustments' => $adjustments,
            'regulation' => $regulation,
        ], JSON_THROW_ON_ERROR));
    }
}
