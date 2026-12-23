<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Koreksi atas periode yang sudah terkunci. Periode asalnya tidak pernah diubah:
 * koreksi dibayarkan (amount positif) atau dipotong (amount negatif) pada periode Draft berikutnya.
 */
class PayrollAdjustment extends Model
{
    use Auditable;

    protected $fillable = [
        'period_id', 'target_period_id', 'employee_id', 'reason', 'amount', 'created_by', 'approved_by',
    ];
}
