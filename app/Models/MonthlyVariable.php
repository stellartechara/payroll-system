<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

class MonthlyVariable extends Model
{
    use Auditable;

    protected $fillable = ['period_id', 'employee_id', 'bonus', 'penalty', 'cash_advance'];
}
