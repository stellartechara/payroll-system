<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MonthlyVariable;
use App\Models\OvertimeEntry;
use App\Models\PayrollPeriod;
use App\Payroll\EmployeeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PayrollInputController extends Controller
{
    private const NOT_DRAFT = 'Data hanya dapat diubah saat periode berstatus Draft.';

    public function variables(PayrollPeriod $period): View
    {
        return view('payroll.variables', [
            'period' => $period,
            'employees' => $this->employees($period),
            'existing' => MonthlyVariable::where('period_id', $period->id)->get()->keyBy('employee_id'),
            'editable' => $period->status === 'draft',
        ]);
    }

    public function saveVariables(Request $request, PayrollPeriod $period): RedirectResponse
    {
        if ($period->status !== 'draft') {
            return back()->with('error', self::NOT_DRAFT);
        }

        $request->validate([
            'bonus.*' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'penalty.*' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'cash_advance.*' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ], [
            'integer' => 'Nilai harus berupa bilangan bulat (rupiah).',
            'min' => 'Nilai tidak boleh negatif.',
            'max' => 'Nilai melebihi batas wajar.',
        ]);

        foreach ($this->employees($period) as $employee) {
            $values = [
                'bonus' => (int) ($request->input("bonus.{$employee->id}") ?? 0),
                'penalty' => (int) ($request->input("penalty.{$employee->id}") ?? 0),
                'cash_advance' => (int) ($request->input("cash_advance.{$employee->id}") ?? 0),
            ];

            $existing = MonthlyVariable::where('period_id', $period->id)->where('employee_id', $employee->id)->first();

            if ($existing !== null) {
                $existing->update($values);
            } elseif (array_sum($values) > 0) {
                MonthlyVariable::create($values + ['period_id' => $period->id, 'employee_id' => $employee->id]);
            }
        }

        return back()->with('status', 'Variabel bulanan disimpan. Hitung ulang payroll agar hasilnya ikut berubah.');
    }

    public function overtime(PayrollPeriod $period): View
    {
        [$first, $last] = $this->bounds($period);
        $employees = $this->employees($period);

        return view('payroll.overtime', [
            'period' => $period,
            'employees' => $employees,
            'names' => $employees->pluck('name', 'id'),
            'entries' => OvertimeEntry::where('period_id', $period->id)->orderBy('work_date')->orderBy('employee_id')->get(),
            'first' => $first,
            'last' => $last,
            'editable' => $period->status === 'draft',
        ]);
    }

    public function addOvertime(Request $request, PayrollPeriod $period): RedirectResponse
    {
        if ($period->status !== 'draft') {
            return back()->with('error', self::NOT_DRAFT);
        }

        [$first, $last] = $this->bounds($period);

        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::in($this->employees($period)->pluck('id')->all())],
            'work_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . $first->toDateString(), 'before_or_equal:' . $last->toDateString()],
            'day_type' => ['required', Rule::in(['weekday', 'holiday'])],
            'minutes' => ['required', 'integer', 'min:1', 'max:720'],
        ], [
            'required' => ':attribute wajib diisi.',
            'in' => ':attribute tidak valid.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'date_format' => ':attribute tidak valid.',
            'after_or_equal' => ':attribute di luar periode payroll.',
            'before_or_equal' => ':attribute di luar periode payroll.',
            'min' => ':attribute minimal :min.',
            'max' => ':attribute maksimal :max.',
        ], [
            'employee_id' => 'Karyawan', 'work_date' => 'Tanggal', 'day_type' => 'Jenis hari', 'minutes' => 'Durasi (menit)',
        ]);

        if ($data['day_type'] === 'weekday' && (int) $data['minutes'] > 240) {
            throw ValidationException::withMessages(['minutes' => 'Lembur hari kerja maksimal 4 jam (240 menit) per hari.']);
        }

        if (OvertimeEntry::where('employee_id', $data['employee_id'])->where('work_date', $data['work_date'])->exists()) {
            throw ValidationException::withMessages(['work_date' => 'Lembur karyawan ini pada tanggal tersebut sudah dicatat.']);
        }

        OvertimeEntry::create([
            'period_id' => $period->id,
            'employee_id' => (int) $data['employee_id'],
            'work_date' => $data['work_date'],
            'day_type' => $data['day_type'],
            'minutes' => (int) $data['minutes'],
        ]);

        return back()->with('status', 'Lembur dicatat. Hitung ulang payroll agar hasilnya ikut berubah.');
    }

    public function deleteOvertime(PayrollPeriod $period, OvertimeEntry $entry): RedirectResponse
    {
        abort_unless($entry->period_id === $period->id, 404);

        if ($period->status !== 'draft') {
            return back()->with('error', self::NOT_DRAFT);
        }

        $entry->delete();

        return back()->with('status', 'Catatan lembur dihapus. Hitung ulang payroll agar hasilnya ikut berubah.');
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function bounds(PayrollPeriod $period): array
    {
        $first = Carbon::create((int) $period->year, (int) $period->month, 1)->startOfDay();

        return [$first, $first->copy()->endOfMonth()];
    }

    private function employees(PayrollPeriod $period)
    {
        [$first, $last] = $this->bounds($period);

        return EmployeeScope::query($first, $last)->orderBy('employee_number')->get(['id', 'employee_number', 'name']);
    }
}
