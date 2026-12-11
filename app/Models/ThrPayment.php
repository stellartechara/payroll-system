<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Tunjangan Hari Raya (THR) keagamaan yang dibayarkan pada satu periode payroll. */
class ThrPayment extends Model
{
    use Auditable;

    protected $fillable = [
        'period_id', 'employee_id', 'holiday_date', 'service_months',
        'wage_basis', 'computed_amount', 'amount', 'created_by',
    ];

    protected $casts = ['holiday_date' => 'date'];
}
