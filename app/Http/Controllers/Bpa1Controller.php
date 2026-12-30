<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Audit\AuditLogger;
use App\Models\Employee;
use App\Payroll\Bpa1Report;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class Bpa1Controller extends Controller
{
    public function __construct(private readonly Bpa1Report $report)
    {
    }

    public function index(Request $request): View
    {
        $years = $this->report->years();
        $year = $this->year($request, $years);

        return view('bpa1.index', [
            'years' => $years,
            'year' => $year,
            'rows' => $this->report->forYear($year),
            'report' => $this->report,
        ]);
    }

    public function csv(Request $request): Response
    {
        $year = $this->year($request, $this->report->years());
        $rows = $this->report->forYear($year);

        app(AuditLogger::class)->log(null, 'bpa1.csv_downloaded', 'bpa1', $year, null, ['year' => $year, 'rows' => $rows->count()]);

        return response($this->report->toCsv($rows, $year), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rekap-bpa1-' . $year . '.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function worksheet(Request $request, Employee $employee): Response
    {
        $year = $this->year($request, $this->report->years());
        $row = $this->report->forEmployee($employee, $year);

        abort_if($row === null, 404);

        app(AuditLogger::class)->log(null, 'bpa1.worksheet_downloaded', 'employee', $employee->id, null, ['year' => $year]);

        $pdf = Pdf::loadView('bpa1.worksheet', [
            'row' => $row,
            'year' => $year,
            'company' => (array) config('payroll.company', []),
            'report' => $this->report,
        ])->setPaper('a4');

        $number = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $employee->employee_number);

        return $pdf->download("lembar-kerja-bpa1-{$year}-{$number}.pdf")->header('Cache-Control', 'no-store, private');
    }

    /** @param array<int, int> $years */
    private function year(Request $request, array $years): int
    {
        $requested = (int) $request->query('year', $years[0] ?? now()->year);

        return in_array($requested, $years, true) ? $requested : ($years[0] ?? (int) now()->year);
    }
}
