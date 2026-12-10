<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PayrollPeriod;
use App\Models\ThrPayment;
use App\Payroll\EmployeeScope;
use App\Payroll\OpeningBalanceCsv;
use App\Payroll\ThrCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class ThrController extends Controller
{
    private const MAX_AMOUNT = 1_000_000_000_000;
    private const MAX_DAYS_FROM_PERIOD = 100;

    public function __construct(private readonly ThrCalculator $calculator)
    {
    }

    public function index(Request $request): View
    {
        $periods = PayrollPeriod::where('status', 'draft')->orderByDesc('year')->orderByDesc('month')->get();
        $period = $periods->firstWhere('id', (int) $request->query('period'));
        $rawHoliday = (string) $request->query('holiday', '');
        $holiday = $this->date($rawHoliday);
        $problem = $this->problem($period, $rawHoliday, $holiday);

        return view('thr.index', [
            'periods' => $periods,
            'period' => $period,
            'holiday' => $holiday,
            'problem' => $problem,
            'rows' => ($period !== null && $holiday !== null && $problem === null) ? $this->rows($period, $holiday) : [],
        ]);
    }

    /** Menyimpan THR seluruh karyawan pada periode itu. Satu isian yang salah membatalkan seluruh penyimpanan. */
    public function save(Request $request): RedirectResponse
    {
        $period = PayrollPeriod::find((int) $request->input('period'));
        $rawHoliday = (string) $request->input('holiday', '');
        $holiday = $this->date($rawHoliday);

        if ($period === null || $holiday === null) {
            return redirect()->route('thr.index')->withErrors(['thr' => ['Pilih periode dan isi tanggal hari raya yang valid.']]);
        }

        $back = redirect()->route('thr.index', ['period' => $period->id, 'holiday' => $holiday->toDateString()]);

        if ($period->status !== 'draft') {
            return $back->withErrors(['thr' => ['Periode ini sudah terkunci, THR tidak dapat diubah.']]);
        }

        if (($problem = $this->problem($period, $rawHoliday, $holiday)) !== null) {
            return $back->withErrors(['thr' => [$problem]]);
        }

        $input = (array) $request->input('amounts', []);
        $errors = [];
        $toSave = [];
        $toDelete = [];

        foreach ($this->rows($period, $holiday) as $row) {
            $employee = $row['employee'];
            $raw = trim((string) ($input[$employee->id] ?? ''));
            $amount = $raw === '' ? 0 : OpeningBalanceCsv::parseAmount($raw);

            if ($amount === null || $amount > self::MAX_AMOUNT) {
                $errors[] = "{$employee->name}: THR harus angka bulat rupiah (tanpa desimal).";
                continue;
            }

            if ($amount === 0) {
                if ($row['saved'] !== null) {
                    $toDelete[] = $employee;
                }
                continue;
            }

            $toSave[] = [$row, $amount];
        }

        if ($errors !== []) {
            return $back->withInput()->withErrors(['thr' => array_values(array_unique($errors))]);
        }

        DB::transaction(function () use ($toSave, $toDelete, $period, $holiday, $request): void {
            foreach ($toDelete as $employee) {
                ThrPayment::where('period_id', $period->id)->where('employee_id', $employee->id)->get()
                    ->each(fn (ThrPayment $payment) => $payment->delete()); // lewat model, supaya tercatat di audit log
            }

            foreach ($toSave as [$row, $amount]) {
                ThrPayment::updateOrCreate(
                    ['period_id' => $period->id, 'employee_id' => $row['employee']->id],
                    [
                        'holiday_date' => $holiday->toDateString(),
                        'service_months' => min($row['months'], 255),
                        'wage_basis' => $row['wage'],
                        'computed_amount' => $row['proposal'],
                        'amount' => $amount,
                        'created_by' => $request->user()->id,
                    ]
                );
            }
        });

        return $back->with('status', sprintf('THR tersimpan: %d karyawan, %d dihapus. Hitung ulang payroll agar THR masuk ke hasil gaji.', count($toSave), count($toDelete)));
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(PayrollPeriod $period, Carbon $holiday): array
    {
        $first = Carbon::create((int) $period->year, (int) $period->month, 1)->startOfDay();
        $last = $first->copy()->endOfMonth();
        $saved = ThrPayment::where('period_id', $period->id)->get()->keyBy('employee_id');
        $rows = [];

        foreach (EmployeeScope::query($first, $last)->with('position')->orderBy('employee_number')->get() as $employee) {
            $wage = (int) $employee->position->base_salary + (int) $employee->position->fixed_allowance;
            $eligible = $this->calculator->eligible($employee->end_date, $holiday);
            $months = $this->calculator->completedMonths($employee->join_date, $holiday);
            $proposal = $eligible ? $this->calculator->amount($wage, $months) : 0;

            $note = '';
            if (! $eligible) {
                $note = 'Hubungan kerja berakhir lebih dari 30 hari sebelum hari raya.';
            } elseif ($months < 1) {
                $note = 'Masa kerja kurang dari 1 bulan (belum berhak).';
            }

            $rows[] = [
                'employee' => $employee,
                'wage' => $wage,
                'months' => $months,
                'proposal' => $proposal,
                'saved' => $saved->get($employee->id)?->amount,
                'note' => $note,
            ];
        }

        return $rows;
    }

    private function date(string $value): ?Carbon
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
    }

    private function problem(?PayrollPeriod $period, string $raw, ?Carbon $holiday): ?string
    {
        if ($raw !== '' && $holiday === null) {
            return 'Tanggal hari raya tidak valid. Gunakan format tahun-bulan-tanggal, misalnya 2026-03-20.';
        }

        if ($period !== null && $holiday !== null) {
            $start = Carbon::create((int) $period->year, (int) $period->month, 1)->startOfDay();

            if (abs((float) $start->diffInDays($holiday, false)) > self::MAX_DAYS_FROM_PERIOD) {
                return 'Tanggal hari raya terlalu jauh dari periode yang dipilih. Periksa tanggal dan tahunnya.';
            }
        }

        return null;
    }
}
