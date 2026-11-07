<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Dipakai untuk route binding dan tampilan. Perubahan status hanya lewat PayrollWorkflowService. */
class PayrollPeriod extends Model
{
    protected $table = 'payroll_periods';

    protected $guarded = ['*'];

    public function label(): string
    {
        return Carbon::create((int) $this->year, (int) $this->month, 1)->locale('id')->translatedFormat('F Y');
    }
}
