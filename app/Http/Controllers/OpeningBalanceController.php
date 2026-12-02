<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TaxOpeningBalance;
use App\Payroll\OpeningBalanceCsv;
use App\Payroll\OpeningBalanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class OpeningBalanceController extends Controller
{
    private const FIELDS = ['through_month', 'months', 'gross_tax_total', 'pension_total', 'pph21_withheld_total'];
    private const REQUIRED = ['through_month', 'gross_tax_total', 'pension_total', 'pph21_withheld_total'];

    public function __construct(private readonly OpeningBalanceService $service)
    {
    }

    public function index(Request $request): View
    {
        $year = $this->year($request);
        $balances = TaxOpeningBalance::where('year', $year)->get()->keyBy('employee_id');

        return view('opening.index', [
            'year' => $year,
            'years' => range((int) now()->year, max(OpeningBalanceService::MIN_YEAR, (int) now()->year - 1)),
            'employees' => $this->service->activeEmployees($year),
            'balances' => $balances,
            'used' => $balances->map(fn ($balance) => $this->service->isUsed((int) $balance->employee_id, $year)),
        ]);
    }

    /** Menyimpan isian di tabel. Semua baris divalidasi dulu; satu galat membatalkan seluruh penyimpanan. */
    public function save(Request $request): RedirectResponse
    {
        $year = $this->year($request);
        $input = (array) $request->input('rows', []);
        $employees = $this->service->activeEmployees($year);
        $balances = TaxOpeningBalance::where('year', $year)->get()->keyBy('employee_id');

        $errors = [];
        $toSave = [];
        $toDelete = [];

        foreach ($employees as $employee) {
            $existing = $balances->get($employee->id);

            if ($existing !== null && $this->service->isUsed($employee->id, $year)) {
                continue; // terkunci: tidak ikut diubah
            }

            $raw = (array) ($input[$employee->id] ?? []);
            $values = [];
            foreach (self::FIELDS as $field) {
                $values[$field] = trim((string) ($raw[$field] ?? ''));
            }

            if (implode('', $values) === '') {
                if ($existing !== null) {
                    $toDelete[] = $employee; // dikosongkan = dihapus
                }
                continue;
            }

            $parsed = $this->parse($values);

            if ($parsed === null) {
                $errors[] = "{$employee->name}: isian harus angka bulat tanpa desimal.";
                continue;
            }

            foreach (self::REQUIRED as $field) {
                if ($parsed[$field] === null) {
                    $errors[] = "{$employee->name}: isian belum lengkap (sampai bulan dan ketiga total wajib diisi).";
                    continue 2;
                }
            }

            if ($existing !== null && $this->unchanged($existing, $this->service->withDerivedMonths($employee, $year, $parsed))) {
                continue;
            }

            array_push($errors, ...$this->service->validate($employee, $year, $parsed));
            $toSave[] = [$employee, $parsed];
        }

        $back = redirect()->route('opening.index', ['year' => $year]);

        if ($errors !== []) {
            return $back->withInput()->withErrors(['saldo' => array_values(array_unique($errors))]);
        }

        try {
            DB::transaction(function () use ($toSave, $toDelete, $year, $request): void {
                foreach ($toDelete as $employee) {
                    $this->service->remove($employee, $year);
                }
                foreach ($toSave as [$employee, $data]) {
                    $this->service->save($employee, $year, $data, $request->user()->id);
                }
            });
        } catch (\DomainException $e) {
            return $back->withInput()->withErrors(['saldo' => [$e->getMessage()]]);
        }

        return $back->with('status', sprintf('Saldo awal tersimpan: %d karyawan disimpan atau diubah, %d dihapus. Hitung ulang periode Draft agar hasilnya ikut berubah.', count($toSave), count($toDelete)));
    }

    /** Templat CSV berisi karyawan aktif (beserta saldo yang sudah ada), siap diisi dari sistem lama. */
    public function template(Request $request): Response
    {
        $year = $this->year($request);
        $balances = TaxOpeningBalance::where('year', $year)->get()->keyBy('employee_id');

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['employee_number', 'name', 'through_month', 'months', 'gross_tax_total', 'pension_total', 'pph21_withheld_total'], ',', '"', '');

        foreach ($this->service->activeEmployees($year) as $employee) {
            $b = $balances->get($employee->id);
            fputcsv($handle, [
                $employee->employee_number, $employee->name,
                $b?->through_month, $b?->months, $b?->gross_tax_total, $b?->pension_total, $b?->pph21_withheld_total,
            ], ',', '"', '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return response("\xEF\xBB\xBF" . $csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="saldo-awal-pajak-' . $year . '.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function import(Request $request, OpeningBalanceCsv $parser): RedirectResponse
    {
        $year = $this->year($request);
        $back = redirect()->route('opening.index', ['year' => $year]);

        $request->validate([
            'csv' => ['required', 'file', 'max:512', 'mimes:csv,txt'],
        ], [
            'required' => 'Pilih berkas CSV terlebih dahulu.',
            'file' => 'Berkas CSV tidak valid.',
            'max' => 'Berkas CSV maksimal 512 KB.',
            'mimes' => 'Berkas harus berformat CSV.',
        ]);

        $result = $parser->parse((string) file_get_contents($request->file('csv')->getRealPath()));

        if ($result['errors'] !== []) {
            return $back->withErrors(['saldo' => $result['errors']]);
        }

        if ($result['rows'] === []) {
            return $back->withErrors(['saldo' => ['Tidak ada baris yang terisi di berkas ini.']]);
        }

        $byNumber = $this->service->activeEmployees($year)->keyBy('employee_number');
        $errors = [];
        $toSave = [];

        foreach ($result['rows'] as $row) {
            $employee = $byNumber->get($row['employee_number']);

            if ($employee === null) {
                $errors[] = "Baris {$row['line']}: no. karyawan {$row['employee_number']} tidak ditemukan atau tidak bekerja pada tahun {$year}.";
                continue;
            }

            foreach ($this->service->validate($employee, $year, $row['data']) as $message) {
                $errors[] = "Baris {$row['line']}: {$message}";
            }

            $toSave[] = [$employee, $row['data']];
        }

        if ($errors !== []) {
            return $back->withErrors(['saldo' => array_values(array_unique($errors))]);
        }

        DB::transaction(function () use ($toSave, $year, $request): void {
            foreach ($toSave as [$employee, $data]) {
                $this->service->save($employee, $year, $data, $request->user()->id);
            }
        });

        return $back->with('status', sprintf('%d baris saldo awal diimpor. Hitung ulang periode Draft agar hasilnya ikut berubah.', count($toSave)));
    }

    private function year(Request $request): int
    {
        $year = (int) $request->input('year', now()->year);

        return ($year >= OpeningBalanceService::MIN_YEAR && $year <= OpeningBalanceService::MAX_YEAR) ? $year : (int) now()->year;
    }

    /**
     * @param array<string, string> $values
     * @return array<string, int|null>|null null bila ada isian yang bukan angka bulat
     */
    private function parse(array $values): ?array
    {
        $data = [];

        foreach ($values as $field => $value) {
            if ($value === '') {
                $data[$field] = null;
                continue;
            }

            $parsed = in_array($field, ['through_month', 'months'], true)
                ? (preg_match('/^\d{1,2}$/', $value) === 1 ? (int) $value : null)
                : OpeningBalanceCsv::parseAmount($value);

            if ($parsed === null) {
                return null;
            }

            $data[$field] = $parsed;
        }

        return $data;
    }

    /** @param array<string, int> $values */
    private function unchanged(TaxOpeningBalance $existing, array $values): bool
    {
        foreach ($values as $field => $value) {
            if ((int) $existing->{$field} !== $value) {
                return false;
            }
        }

        return true;
    }
}
