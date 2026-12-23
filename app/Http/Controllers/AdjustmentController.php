<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Payroll\AdjustmentService;
use App\Payroll\OpeningBalanceCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class AdjustmentController extends Controller
{
    public function __construct(private readonly AdjustmentService $service)
    {
    }

    public function index(Request $request): View
    {
        $sources = $this->service->sourcePeriods();
        $source = $sources->firstWhere('id', (int) $request->query('source'));

        $history = DB::table('payroll_adjustments as a')
            ->join('payroll_periods as s', 's.id', '=', 'a.period_id')
            ->join('employees as e', 'e.id', '=', 'a.employee_id')
            ->leftJoin('payroll_periods as t', 't.id', '=', 'a.target_period_id')
            ->orderByDesc('a.id')
            ->limit(200)
            ->get([
                'a.id', 'a.amount', 'a.reason', 'e.name', 'e.employee_number',
                's.year as source_year', 's.month as source_month',
                't.year as target_year', 't.month as target_month', 't.status as target_status',
            ]);

        return view('adjustments.index', [
            'sources' => $sources,
            'source' => $source,
            'targets' => $source ? $this->service->targetPeriodsFor($source) : collect(),
            'employees' => $source ? $this->service->employeesInSource($source) : collect(),
            'history' => $history,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $source = PayrollPeriod::find((int) $request->input('source'));
        $target = PayrollPeriod::find((int) $request->input('target'));
        $employee = Employee::find((int) $request->input('employee'));
        $back = redirect()->route('adjustments.index', $source ? ['source' => $source->id] : []);

        $kind = (string) $request->input('kind');
        $amount = OpeningBalanceCsv::parseAmount(trim((string) $request->input('amount')));
        $errors = [];

        if (! in_array($kind, ['kurang', 'lebih'], true)) {
            $errors[] = 'Pilih jenis koreksi: kurang bayar atau lebih bayar.';
        }

        if ($amount === null) {
            $errors[] = 'Jumlah koreksi harus angka bulat rupiah tanpa desimal.';
        }

        if ($errors === []) {
            $signed = $kind === 'kurang' ? $amount : -$amount;
            $errors = $this->service->validate($source, $target, $employee, $signed, (string) $request->input('reason', ''));
        }

        if ($errors !== []) {
            return $back->withInput()->withErrors(['koreksi' => $errors]);
        }

        $this->service->create($source, $target, $employee, $signed, (string) $request->input('reason'), $request->user()->id);

        return $back->with('status', sprintf(
            'Koreksi untuk %s disimpan. Hitung ulang payroll periode tujuan agar koreksi masuk ke hasil gaji.',
            $employee->name
        ));
    }

    public function destroy(PayrollAdjustment $adjustment): RedirectResponse
    {
        $target = $adjustment->target_period_id ? PayrollPeriod::find($adjustment->target_period_id) : null;

        if ($target === null || $target->status !== 'draft') {
            return redirect()->route('adjustments.index')->withErrors([
                'koreksi' => ['Koreksi ini sudah dipakai pada periode terkunci (atau tidak punya periode tujuan) dan tidak dapat dihapus.'],
            ]);
        }

        $adjustment->delete(); // lewat model, supaya tercatat di audit log

        return redirect()->route('adjustments.index')->with('status', 'Koreksi dihapus. Hitung ulang payroll periode tujuan.');
    }
}
