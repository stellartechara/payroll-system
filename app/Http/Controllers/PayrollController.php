<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PayrollPeriod;
use App\Payroll\PayrollInputsFingerprint;
use App\Payroll\PayrollWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollWorkflowService $workflow,
        private readonly PayrollInputsFingerprint $fingerprint,
    ) {
    }

    public function index(): View
    {
        $periods = PayrollPeriod::orderByDesc('year')->orderByDesc('month')->get();

        $totals = DB::table('payroll_items')
            ->select('period_id', DB::raw('COUNT(*) as employees'), DB::raw('SUM(take_home_pay) as total_thp'))
            ->groupBy('period_id')->get()->keyBy('period_id');

        return view('payroll.index', ['periods' => $periods, 'totals' => $totals]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2024,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
        ], [
            'required' => ':attribute wajib diisi.',
            'integer' => ':attribute tidak valid.',
            'between' => ':attribute tidak valid.',
        ], ['year' => 'Tahun', 'month' => 'Bulan']);

        try {
            $id = $this->workflow->createPeriod($request->user(), (int) $data['year'], (int) $data['month']);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('payroll.show', $id)
            ->with('status', 'Periode dibuat. Isi variabel dan lembur, lalu hitung payroll.');
    }

    public function show(PayrollPeriod $period): View
    {
        $items = DB::table('payroll_items as i')
            ->join('employees as e', 'e.id', '=', 'i.employee_id')
            ->where('i.period_id', $period->id)
            ->orderBy('e.employee_number')
            ->get(['i.*', 'e.name', 'e.employee_number']);

        $userIds = array_values(array_filter([
            $period->created_by, $period->calculated_by, $period->verified_by,
            $period->approved_by, $period->rejected_by, $period->paid_by,
        ]));

        $stale = in_array($period->status, ['draft', 'verified'], true)
            && $period->inputs_fingerprint !== null
            && $this->fingerprint->forPeriod($period->id) !== $period->inputs_fingerprint;

        return view('payroll.show', [
            'period' => $period,
            'items' => $items,
            'users' => DB::table('users')->whereIn('id', $userIds)->pluck('name', 'id'),
            'stale' => $stale,
        ]);
    }

    public function calculate(Request $request, PayrollPeriod $period): RedirectResponse
    {
        try {
            $warnings = $this->workflow->calculate($request->user(), $period->id);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Payroll dihitung.')->with('warnings', $warnings);
    }

    public function verify(Request $request, PayrollPeriod $period): RedirectResponse
    {
        return $this->act(fn () => $this->workflow->verify($request->user(), $period->id), 'Payroll diverifikasi dan diteruskan ke Direksi.');
    }

    public function reject(Request $request, PayrollPeriod $period): RedirectResponse
    {
        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['required' => 'Alasan penolakan wajib diisi.', 'max' => 'Alasan maksimal :max karakter.'],
        );

        return $this->act(fn () => $this->workflow->reject($request->user(), $period->id, $data['reason']), 'Payroll dikembalikan ke Draft.');
    }

    public function approve(Request $request, PayrollPeriod $period): RedirectResponse
    {
        return $this->act(fn () => $this->workflow->approve($request->user(), $period->id), 'Payroll disetujui dan periode dikunci.');
    }

    public function markPaid(Request $request, PayrollPeriod $period): RedirectResponse
    {
        return $this->act(fn () => $this->workflow->markPaid($request->user(), $period->id), 'Periode ditandai Dibayar.');
    }

    /** Pelanggaran peran (AuthorizationException) dibiarkan menjadi 403; kesalahan alur menjadi pesan di layar. */
    private function act(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $success);
    }
}
