<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Audit\AuditLogger;
use App\Payroll\PayslipBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class SlipController extends Controller
{
    public function index(Request $request): View
    {
        $employeeId = $request->user()->employee_id;

        $periods = $employeeId === null ? collect() : DB::table('payroll_items as i')
            ->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('i.employee_id', $employeeId)
            ->where('p.status', 'paid')
            ->orderByDesc('p.year')->orderByDesc('p.month')
            ->get(['p.id', 'p.year', 'p.month', 'p.paid_at', 'i.take_home_pay']);

        return view('slips.index', ['periods' => $periods, 'linked' => $employeeId !== null]);
    }

    /**
     * Identitas karyawan selalu diambil dari akun yang login, tidak pernah dari URL atau input,
     * jadi slip milik orang lain tidak dapat dibuka dengan mengubah parameter (IDOR).
     */
    public function download(Request $request, AuditLogger $audit, PayslipBuilder $builder, int $period): Response
    {
        $employeeId = $request->user()->employee_id;
        abort_if($employeeId === null, 404);

        $slip = $builder->build($period, (int) $employeeId);
        abort_if($slip === null, 404);

        $pdf = Pdf::loadView('slips.pdf', ['slip' => $slip])->setPaper('a4');

        $audit->log($request->user()->id, 'slip.download', 'payroll_item', $slip['item_id'], null, ['period_id' => $period]);

        $file = 'slip-gaji-' . $slip['period_key'] . '-' . preg_replace('/[^A-Za-z0-9_-]/', '', $slip['employee']['number']) . '.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $file . '"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
