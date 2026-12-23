<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PayrollPeriod;
use App\Payroll\OvertimeCsv;
use App\Payroll\OvertimeImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class OvertimeImportController extends Controller
{
    public function __construct(private readonly OvertimeImportService $service)
    {
    }

    public function index(Request $request): View
    {
        $periods = PayrollPeriod::where('status', 'draft')->orderByDesc('year')->orderByDesc('month')->get();

        return view('overtime-import.index', [
            'periods' => $periods,
            'period' => $periods->firstWhere('id', (int) $request->query('period')),
        ]);
    }

    /** Templat CSV: satu baris per karyawan, kolom lembur dikosongkan (baris kosong dilewati saat impor). */
    public function template(Request $request): Response|RedirectResponse
    {
        $period = PayrollPeriod::where('status', 'draft')->find((int) $request->query('period'));

        if ($period === null) {
            return redirect()->route('overtime-import.index')->withErrors(['lembur' => ['Pilih periode Draft terlebih dahulu.']]);
        }

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['employee_number', 'name', 'work_date', 'day_type', 'minutes'], ',', '"', '');

        foreach ($this->service->employeesFor($period) as $employee) {
            fputcsv($handle, [$employee->employee_number, $employee->name, '', '', ''], ',', '"', '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return response("\xEF\xBB\xBF" . $csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="templat-lembur-%04d-%02d.csv"', $period->year, $period->month),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** Semua baris divalidasi dulu; satu baris yang salah membatalkan seluruh impor. */
    public function import(Request $request, OvertimeCsv $parser): RedirectResponse
    {
        $period = PayrollPeriod::find((int) $request->input('period'));

        if ($period === null) {
            return redirect()->route('overtime-import.index')->withErrors(['lembur' => ['Pilih periode terlebih dahulu.']]);
        }

        $back = redirect()->route('overtime-import.index', ['period' => $period->id]);

        if ($period->status !== 'draft') {
            return $back->withErrors(['lembur' => ['Periode ini sudah terkunci, lembur tidak dapat diubah.']]);
        }

        $request->validate([
            'csv' => ['required', 'file', 'max:1024', 'mimes:csv,txt'],
        ], [
            'required' => 'Pilih berkas CSV terlebih dahulu.',
            'file' => 'Berkas CSV tidak valid.',
            'max' => 'Berkas CSV maksimal 1 MB.',
            'mimes' => 'Berkas harus berformat CSV.',
        ]);

        $result = $parser->parse((string) file_get_contents($request->file('csv')->getRealPath()));

        if ($result['errors'] !== []) {
            return $back->withErrors(['lembur' => $result['errors']]);
        }

        if ($result['rows'] === []) {
            return $back->withErrors(['lembur' => ['Tidak ada baris yang terisi di berkas ini.']]);
        }

        $employees = $this->service->employeesFor($period);
        $errors = $this->service->validate($period, $employees, $result['rows']);

        if ($errors !== []) {
            return $back->withErrors(['lembur' => array_slice($errors, 0, 30)]);
        }

        $counts = $this->service->import($period, $employees, $result['rows']);

        return $back->with('status', sprintf(
            'Lembur diimpor: %d baru, %d diperbarui, %d tanpa perubahan. Hitung ulang payroll agar lembur masuk ke hasil gaji.',
            $counts['created'], $counts['updated'], $counts['unchanged']
        ));
    }
}
