<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Saldo awal pajak per karyawan per tahun, untuk bulan-bulan sebelum aplikasi ini dipakai. */
class TaxOpeningBalance extends Model
{
    use Auditable;

    protected $fillable = [
        'employee_id', 'year', 'through_month', 'months',
        'gross_tax_total', 'pension_total', 'pph21_withheld_total', 'created_by',
    ];
}
