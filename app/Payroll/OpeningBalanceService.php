<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Models\Employee;
use App\Models\TaxOpeningBalance;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Saldo awal pajak: total akumulasi per karyawan untuk bulan-bulan sebelum aplikasi ini dipakai,
 * dipakai oleh PPh 21 masa pajak terakhir.
 */
final class OpeningBalanceService
{
    public const MIN_YEAR = 2024;
    public const MAX_YEAR = 2100;
    private const MAX_AMOUNT = 1_000_000_000_000; // batas kewajaran per karyawan

    public const AMOUNT_LABELS = [
        'gross_tax_total' => 'Bruto pajak',
        'pension_total' => 'Iuran JHT dan JP',
        'pph21_withheld_total' => 'PPh 21 yang sudah dipotong',
    ];

    /** @return Collection<int, Employee> karyawan yang bekerja pada sebagian atau seluruh tahun itu */
    public function activeEmployees(int $year): Collection
    {
        return Employee::query()
            ->whereYear('join_date', '<=', $year)
            ->where(function ($q) use ($year) {
                $q->whereNull('end_date')->orWhereYear('end_date', '>=', $year);
            })
            ->orderBy('employee_number')
            ->get();
    }

    public function startMonth(Employee $employee, int $year): int
    {
        return $employee->join_date->year === $year ? $employee->join_date->month : 1;
    }

    /**
     * @param array<string, int|null> $data
     * @return array<string, int>
     */
    public function withDerivedMonths(Employee $employee, int $year, array $data): array
    {
        $through = (int) $data['through_month'];

        return [
            'through_month' => $through,
            'months' => $data['months'] ?? ($through - $this->startMonth($employee, $year) + 1),
            'gross_tax_total' => (int) $data['gross_tax_total'],
            'pension_total' => (int) $data['pension_total'],
            'pph21_withheld_total' => (int) $data['pph21_withheld_total'],
        ];
    }

    /**
     * @param array<string, int|null> $data
     * @return array<int, string> pesan galat; kosong berarti valid
     */
    public function validate(Employee $employee, int $year, array $data): array
    {
        $name = $employee->name;

        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) {
            return ['Tahun tidak valid.'];
        }

        if ($employee->join_date->year > $year || ($employee->end_date !== null && $employee->end_date->year < $year)) {
            return ["{$name}: tidak bekerja pada tahun {$year}."];
        }

        $through = $data['through_month'] ?? null;

        if (! is_int($through) || $through < 1 || $through > 11) {
            return ["{$name}: 'Sampai bulan' harus antara Januari dan November (Desember dihitung oleh sistem)."];
        }

        $start = $this->startMonth($employee, $year);

        if ($through < $start) {
            return ["{$name}: baru bekerja mulai bulan {$this->monthName($start)}, jadi 'Sampai bulan' tidak boleh lebih awal."];
        }

        $errors = [];
        $maxMonths = $through - $start + 1;
        $months = $data['months'] ?? null;

        if ($months !== null && (! is_int($months) || $months < 1 || $months > $maxMonths)) {
            $errors[] = "{$name}: jumlah bulan harus antara 1 dan {$maxMonths}.";
        }

        $amountsOk = true;
        foreach (self::AMOUNT_LABELS as $key => $label) {
            $value = $data[$key] ?? null;

            if (! is_int($value) || $value < 0 || $value > self::MAX_AMOUNT) {
                $errors[] = "{$name}: {$label} harus angka bulat rupiah antara 0 dan " . number_format(self::MAX_AMOUNT, 0, ',', '.') . '.';
                $amountsOk = false;
            }
        }

        if ($amountsOk) {
            if ($data['pension_total'] > $data['gross_tax_total']) {
                $errors[] = "{$name}: iuran JHT dan JP tidak mungkin lebih besar dari bruto pajak.";
            }
            if ($data['pph21_withheld_total'] > $data['gross_tax_total']) {
                $errors[] = "{$name}: PPh 21 yang sudah dipotong tidak mungkin lebih besar dari bruto pajak.";
            }
        }

        $overlap = DB::table('payroll_items as i')
            ->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('i.employee_id', $employee->id)
            ->where('p.year', $year)
            ->where('p.month', '<=', $through)
            ->orderBy('p.month')
            ->pluck('p.month')
            ->map(fn ($m) => $this->monthName((int) $m))
            ->all();

        if ($overlap !== []) {
            $errors[] = "{$name}: sudah punya payroll di aplikasi ini untuk bulan " . implode(', ', $overlap)
                . ', jadi saldo awal tidak boleh mencakup bulan itu (akan terhitung ganda).';
        }

        if ($this->isUsed($employee->id, $year)) {
            $errors[] = "{$name}: saldo awal sudah dipakai oleh periode terkunci dan tidak dapat diubah.";
        }

        return $errors;
    }

    /** Saldo awal terkunci bila PPh 21 masa pajak terakhir karyawan itu pada tahun tersebut sudah disetujui. */
    public function isUsed(int $employeeId, int $year): bool
    {
        return DB::table('payroll_items as i')
            ->join('payroll_periods as p', 'p.id', '=', 'i.period_id')
            ->where('i.employee_id', $employeeId)
            ->where('p.year', $year)
            ->whereIn('p.status', ['approved', 'paid'])
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(i.params_snapshot, '\$.pph21_method')) = 'annual'")
            ->exists();
    }

    /** @param array<string, int|null> $data sudah divalidasi */
    public function save(Employee $employee, int $year, array $data, ?int $userId): TaxOpeningBalance
    {
        $values = $this->withDerivedMonths($employee, $year, $data);

        $balance = TaxOpeningBalance::firstOrNew(['employee_id' => $employee->id, 'year' => $year]);

        if (! $balance->exists) {
            $balance->created_by = $userId;
        }

        $balance->fill($values)->save(); // lewat model, supaya tercatat di audit log

        return $balance;
    }

    public function remove(Employee $employee, int $year): void
    {
        if ($this->isUsed($employee->id, $year)) {
            throw new \DomainException("{$employee->name}: saldo awal sudah dipakai oleh periode terkunci dan tidak dapat dihapus.");
        }

        TaxOpeningBalance::where('employee_id', $employee->id)->where('year', $year)->get()
            ->each(fn (TaxOpeningBalance $balance) => $balance->delete());
    }

    private function monthName(int $month): string
    {
        return Carbon::create(2000, $month, 1)->locale('id')->translatedFormat('F');
    }
}
