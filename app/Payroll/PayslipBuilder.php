<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Models\Employee;
use App\Support\Mask;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Menyusun data slip satu karyawan. Hanya untuk periode berstatus Paid; selain itu null. */
final class PayslipBuilder
{
    /** @return array<string, mixed>|null */
    public function build(int $periodId, int $employeeId): ?array
    {
        $row = DB::table('payroll_items as i')
            ->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('i.period_id', $periodId)
            ->where('i.employee_id', $employeeId)
            ->where('p.status', 'paid')
            ->first(['i.*', 'p.year', 'p.month', 'p.paid_at']);

        if ($row === null) {
            return null;
        }

        $employee = Employee::withTrashed()->with('position')->find($employeeId);

        if ($employee === null) {
            return null;
        }

        $earnings = [];
        $deductions = [];

        foreach (DB::table('payroll_item_lines')->where('item_id', $row->id)->orderBy('id')->get() as $line) {
            $amount = (int) $line->amount;

            if ($amount >= 0) {
                $earnings[] = ['label' => $line->label, 'amount' => $amount];
            } else {
                $deductions[] = ['label' => $line->label, 'amount' => -$amount];
            }
        }

        $snapshot = json_decode((string) $row->params_snapshot, true) ?: [];
        $year = (int) $row->year;
        $month = (int) $row->month;
        $bps = (int) ($snapshot['ter_rate_bps'] ?? 0);

        return [
            'item_id' => (int) $row->id,
            'period_key' => sprintf('%04d-%02d', $year, $month),
            'period_label' => Carbon::create($year, $month, 1)->locale('id')->translatedFormat('F Y'),
            'slip_number' => sprintf('SLP/%04d/%02d/%s', $year, $month, $employee->employee_number),
            'paid_at' => $row->paid_at ? Carbon::parse($row->paid_at) : null,
            'employee' => [
                'name' => $employee->name,
                'number' => $employee->employee_number,
                'position' => $employee->position?->name,
                'ptkp' => $employee->ptkp_status,
                'npwp' => $employee->hasTaxId() ? Mask::npwp($employee->npwp) : null,
                'bank' => $employee->bank_name,
                'account' => Mask::account($employee->bank_account),
            ],
            'earnings' => $earnings,
            'deductions' => $deductions,
            // Pengembalian kelebihan PPh 21 (pph21 negatif) dihitung sebagai penghasilan, bukan potongan negatif.
            'gross_cash' => (int) $row->gross_cash + max(0, -(int) $row->pph21),
            'total_deductions' => (int) $row->bpjs_employee + max(0, (int) $row->pph21) + (int) $row->other_deductions,
            'take_home_pay' => (int) $row->take_home_pay,
            'tax' => [
                'gross_tax' => (int) $row->gross_tax,
                'category' => $snapshot['ter_category'] ?? '-',
                'rate_percent' => rtrim(rtrim(number_format($bps / 100, 2, ',', '.'), '0'), ','),
                'no_tax_id_penalty' => (bool) ($snapshot['no_tax_id_penalty'] ?? false),
            ],
            'company_paid' => (int) $row->bpjs_company,
            'annual' => $snapshot['last_period'] ?? null,
        ];
    }
}
