<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Satu definisi tunggal "karyawan yang ikut payroll bulan ini". */
final class EmployeeScope
{
    /** @return Builder<Employee> */
    public static function query(Carbon $first, Carbon $last): Builder
    {
        return Employee::query()
            ->whereDate('join_date', '<=', $last->toDateString())
            ->where(function ($q) use ($first) {
                $q->whereNull('end_date')->orWhereDate('end_date', '>=', $first->toDateString());
            });
    }
}
