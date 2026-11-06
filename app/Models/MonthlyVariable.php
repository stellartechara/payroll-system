<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

class MonthlyVariable extends Model
{
    use Auditable;

    protected $fillable = [
        'period_id', 'employee_id', 'overtime_weekday_minutes', 'overtime_holiday_minutes',
        'bonus', 'penalty', 'cash_advance',
    ];
}
