<?php

namespace App\Models;

use App\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use Auditable, SoftDeletes;

    /** Kolom ini tidak pernah ditulis ke audit log, hanya penanda bahwa kolom berubah. */
    protected array $auditMasked = ['nik_ktp', 'nik_ktp_hash', 'npwp', 'bank_account'];

    protected $fillable = [
        'position_id', 'employee_number', 'name', 'join_date', 'end_date',
        'ptkp_status', 'nik_ktp', 'npwp', 'bank_name', 'bank_account', 'bank_holder',
    ];

    protected $hidden = ['nik_ktp_hash'];

    protected function casts(): array
    {
        return [
            'join_date' => 'date',
            'end_date' => 'date',
            'nik_ktp' => 'encrypted',
            'npwp' => 'encrypted',
            'bank_account' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Employee $employee) {
            if ($employee->isDirty('nik_ktp')) {
                $employee->nik_ktp_hash = self::hashNik($employee->nik_ktp);
            }
        });
    }

    /** HMAC dengan kunci aplikasi, bukan hash polos: NIK berpola dan mudah ditebak jika hash-nya bocor. */
    public static function hashNik(string $nik): string
    {
        return hash_hmac('sha256', preg_replace('/\D/', '', $nik), config('app.key'));
    }

    public function hasTaxId(): bool
    {
        return filled($this->npwp);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }
}
