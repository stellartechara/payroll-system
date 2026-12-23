<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Models\OvertimeEntry;
use App\Models\PayrollPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Impor lembur per hari ke satu periode Draft, dengan aturan lembur yang sama seperti layar "Lembur per hari". */
final class OvertimeImportService
{
    public function __construct(private readonly RegulationProvider $regulation)
    {
    }

    /** @return Collection<string, \App\Models\Employee> karyawan yang masuk periode itu, berindeks nomor karyawan */
    public function employeesFor(PayrollPeriod $period): Collection
    {
        [$first, $last] = $this->bounds($period);

        return EmployeeScope::query($first, $last)->orderBy('employee_number')->get()->keyBy('employee_number');
    }

    /**
     * @param Collection<string, \App\Models\Employee> $employees
     * @param array<int, array{line: int, employee_number: string, work_date: string, day_type: string, minutes: int}> $rows
     * @return array<int, string> pesan galat; kosong berarti semua baris valid
     */
    public function validate(PayrollPeriod $period, Collection $employees, array $rows): array
    {
        [$first, $last] = $this->bounds($period);
        $calculator = new OvertimeCalculator($this->regulation->overtimeRules($first));
        $pattern = WorkPattern::from((string) config('payroll.work_pattern', '5'));
        $label = $first->copy()->locale('id')->translatedFormat('F Y');
        $errors = [];

        foreach ($rows as $row) {
            $prefix = "Baris {$row['line']}";
            $employee = $employees->get($row['employee_number']);

            if ($employee === null) {
                $errors[] = "{$prefix}: no. karyawan {$row['employee_number']} tidak ditemukan atau tidak bekerja pada periode {$label}.";
                continue;
            }

            $date = Carbon::parse($row['work_date'])->startOfDay();

            if ($date->lt($first) || $date->gt($last)) {
                $errors[] = "{$prefix} ({$employee->name}): tanggal {$date->format('d/m/Y')} di luar periode {$label}.";
                continue;
            }

            if ($date->lt($employee->join_date) || ($employee->end_date !== null && $date->gt($employee->end_date))) {
                $errors[] = "{$prefix} ({$employee->name}): tanggal {$date->format('d/m/Y')} di luar masa kerja karyawan.";
                continue;
            }

            try {
                $calculator->weightedMinutes(OvertimeDayType::from($row['day_type']), $pattern, $row['minutes']);
            } catch (\DomainException $e) {
                $errors[] = "{$prefix} ({$employee->name}): {$e->getMessage()}";
            }
        }

        return $errors;
    }

    /**
     * Mengisi atau memperbarui satu catatan per karyawan per hari (lewat model, supaya tercatat di audit log).
     *
     * @param Collection<string, \App\Models\Employee> $employees
     * @param array<int, array{line: int, employee_number: string, work_date: string, day_type: string, minutes: int}> $rows
     * @return array{created: int, updated: int, unchanged: int}
     */
    public function import(PayrollPeriod $period, Collection $employees, array $rows): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

        DB::transaction(function () use ($period, $employees, $rows, &$counts): void {
            foreach ($rows as $row) {
                $employee = $employees->get($row['employee_number']);

                $entry = OvertimeEntry::firstOrNew([
                    'period_id' => $period->id,
                    'employee_id' => $employee->id,
                    'work_date' => $row['work_date'],
                ]);

                $existed = $entry->exists;
                $entry->fill(['day_type' => $row['day_type'], 'minutes' => $row['minutes']]);
                $changed = $entry->isDirty();
                $entry->save();

                if (! $existed) {
                    $counts['created']++;
                } elseif ($changed) {
                    $counts['updated']++;
                } else {
                    $counts['unchanged']++;
                }
            }
        });

        return $counts;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function bounds(PayrollPeriod $period): array
    {
        $first = Carbon::create((int) $period->year, (int) $period->month, 1)->startOfDay();

        return [$first, $first->copy()->endOfMonth()];
    }
}
