<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\EmployeeRequest;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class EmployeeController extends Controller
{
    private const SENSITIVE = ['nik_ktp', 'npwp', 'bank_account'];

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $digits = preg_replace('/\D/', '', $q);
        $like = '%' . addcslashes($q, '%_\\') . '%';

        $employees = Employee::with('position')
            ->when($q !== '', function ($query) use ($like, $digits) {
                $query->where(function ($w) use ($like, $digits) {
                    $w->where('name', 'like', $like)->orWhere('employee_number', 'like', $like);

                    // NIK dicari lewat blind index (hash), tanpa mendekripsi data.
                    if (strlen($digits) === 16) {
                        $w->orWhere('nik_ktp_hash', Employee::hashNik($digits));
                    }
                });
            })
            ->orderBy('employee_number')
            ->paginate(25)
            ->withQueryString();

        return view('employees.index', ['employees' => $employees]);
    }

    public function create(): View
    {
        return view('employees.form', [
            'employee' => new Employee(),
            'positions' => Position::orderBy('name')->get(),
        ]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('clear_npwp');
        $data['npwp'] = filled($data['npwp'] ?? null) ? $data['npwp'] : null;

        $employee = Employee::create($data);

        return redirect()->route('employees.index')->with('status', "Karyawan {$employee->name} ditambahkan.");
    }

    public function edit(Employee $employee): View
    {
        return view('employees.form', [
            'employee' => $employee,
            'positions' => Position::orderBy('name')->get(),
        ]);
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $data = $request->safe()->except('clear_npwp');

        // Kolom sensitif yang dikosongkan berarti "tidak diubah".
        foreach (self::SENSITIVE as $field) {
            if (! filled($data[$field] ?? null)) {
                unset($data[$field]);
            }
        }

        if ($request->boolean('clear_npwp')) {
            $data['npwp'] = null;
        }

        $employee->update($data);

        return redirect()->route('employees.index')->with('status', "Data {$employee->name} diperbarui.");
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        if (DB::table('payroll_items')->where('employee_id', $employee->id)->exists()) {
            return back()->with('error', 'Karyawan ini sudah memiliki riwayat payroll dan tidak dapat dihapus. Untuk karyawan yang berhenti, isi tanggal keluar pada menu Ubah.');
        }

        $employee->delete();

        return redirect()->route('employees.index')->with('status', "Karyawan {$employee->name} dihapus.");
    }
}
