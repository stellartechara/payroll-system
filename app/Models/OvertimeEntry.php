<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

class OvertimeEntry extends Model
{
    use Auditable;

    protected $fillable = ['period_id', 'employee_id', 'work_date', 'day_type', 'minutes'];

    protected function casts(): array
    {
        return ['work_date' => 'date'];
    }
}
