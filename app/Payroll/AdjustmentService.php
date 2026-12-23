<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdjustmentService
{
    public const MAX_AMOUNT = 1_000_000_000;
    public const MIN_REASON = 10;
    public const MAX_REASON = 500;

    /** @return Collection<int, PayrollPeriod> */
    public function sourcePeriods(): Collection
    {
        return PayrollPeriod::whereIn('status', ['approved', 'paid'])->orderByDesc('year')->orderByDesc('month')->get();
    }

    /** @return Collection<int, PayrollPeriod> periode Draft yang lebih baru dari periode asal */
    public function targetPeriodsFor(PayrollPeriod $source): Collection
    {
        return PayrollPeriod::where('status', 'draft')->orderBy('year')->orderBy('month')->get()
            ->filter(fn (PayrollPeriod $p) => $this->index($p) > $this->index($source))
            ->values();
    }

    /** @return Collection<int, Employee> karyawan yang punya hasil payroll pada periode asal */
    public function employeesInSource(PayrollPeriod $source): Collection
    {
        return Employee::whereIn('id', DB::table('payroll_items')->where('period_id', $source->id)->select('employee_id'))
            ->orderBy('employee_number')->get();
    }

    /** @return array<int, string> pesan galat; kosong berarti valid */
    public function validate(?PayrollPeriod $source, ?PayrollPeriod $target, ?Employee $employee, int $signedAmount, string $reason): array
    {
        $errors = [];

        if ($source === null || ! in_array($source->status, ['approved', 'paid'], true)) {
            $errors[] = 'Periode asal harus sudah terkunci (Disetujui atau Dibayar).';
        }

        if ($target === null || $target->status !== 'draft') {
            $errors[] = 'Periode tujuan harus berstatus Draft.';
        }

        if ($source !== null && $target !== null && $this->index($target) <= $this->index($source)) {
            $errors[] = 'Periode tujuan harus lebih baru dari periode asal.';
        }

        if ($employee === null) {
            $errors[] = 'Pilih karyawan.';
        } elseif ($source !== null && ! DB::table('payroll_items')->where('period_id', $source->id)->where('employee_id', $employee->id)->exists()) {
            $errors[] = "{$employee->name}: tidak punya hasil payroll pada periode asal.";
        } elseif ($target !== null && $target->status === 'draft' && ! $this->activeIn($employee, $target)) {
            $errors[] = "{$employee->name}: tidak masuk payroll pada periode tujuan (misalnya sudah berhenti bekerja), koreksinya perlu diurus di luar sistem.";
        }

        if ($signedAmount === 0 || abs($signedAmount) > self::MAX_AMOUNT) {
            $errors[] = 'Jumlah koreksi harus angka bulat rupiah antara 1 dan ' . number_format(self::MAX_AMOUNT, 0, ',', '.') . '.';
        }

        $length = mb_strlen(trim($reason));
        if ($length < self::MIN_REASON || $length > self::MAX_REASON) {
            $errors[] = 'Alasan koreksi wajib diisi, ' . self::MIN_REASON . ' sampai ' . self::MAX_REASON . ' karakter.';
        }

        return $errors;
    }

    public function create(PayrollPeriod $source, PayrollPeriod $target, Employee $employee, int $signedAmount, string $reason, ?int $userId): PayrollAdjustment
    {
        return PayrollAdjustment::create([
            'period_id' => $source->id,
            'target_period_id' => $target->id,
            'employee_id' => $employee->id,
            'amount' => $signedAmount,
            'reason' => trim($reason),
            'created_by' => $userId,
        ]);
    }

    private function activeIn(Employee $employee, PayrollPeriod $period): bool
    {
        $first = Carbon::create((int) $period->year, (int) $period->month, 1)->startOfDay();

        return EmployeeScope::query($first, $first->copy()->endOfMonth())->whereKey($employee->id)->exists();
    }

    private function index(PayrollPeriod $period): int
    {
        return (int) $period->year * 12 + (int) $period->month;
    }
}
