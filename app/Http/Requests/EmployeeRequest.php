<?php

namespace App\Http\Requests;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeRequest extends FormRequest
{
    public const PTKP = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    public function authorize(): bool
    {
        return $this->user()?->hasRole('hr_admin') ?? false;
    }

    /** NIK, NPWP, dan rekening yang diketik dengan titik/spasi dinormalkan menjadi angka saja. */
    protected function prepareForValidation(): void
    {
        foreach (['nik_ktp', 'npwp', 'bank_account'] as $field) {
            $value = $this->input($field);

            if ($value !== null) {
                $this->merge([$field => preg_replace('/\D/', '', (string) $value)]);
            }
        }
    }

    public function rules(): array
    {
        $employee = $this->route('employee');
        $isUpdate = $employee !== null;

        return [
            'position_id' => ['required', 'exists:positions,id'],
            'employee_number' => ['required', 'string', 'max:30', Rule::unique('employees', 'employee_number')->ignore($employee?->id)],
            'name' => ['required', 'string', 'max:255'],
            'join_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:join_date'],
            'ptkp_status' => ['required', Rule::in(self::PTKP)],
            'nik_ktp' => [
                $isUpdate ? 'nullable' : 'required',
                'digits:16',
                function (string $attribute, mixed $value, \Closure $fail) use ($employee) {
                    $exists = Employee::withTrashed()
                        ->where('nik_ktp_hash', Employee::hashNik((string) $value))
                        ->when($employee, fn ($q) => $q->where('id', '!=', $employee->id))
                        ->exists();

                    if ($exists) {
                        $fail('NIK KTP sudah terdaftar pada karyawan lain.');
                    }
                },
            ],
            'npwp' => ['nullable', 'digits_between:15,16'],
            'clear_npwp' => ['nullable', 'boolean'],
            'bank_name' => ['required', 'string', 'max:100'],
            'bank_account' => [$isUpdate ? 'nullable' : 'required', 'regex:/^\d{5,30}$/'],
            'bank_holder' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'position_id' => 'Jabatan',
            'employee_number' => 'No. karyawan',
            'name' => 'Nama lengkap',
            'join_date' => 'Tanggal masuk',
            'end_date' => 'Tanggal keluar',
            'ptkp_status' => 'Status PTKP',
            'nik_ktp' => 'NIK KTP',
            'npwp' => 'NPWP',
            'bank_name' => 'Nama bank',
            'bank_account' => 'Nomor rekening',
            'bank_holder' => 'Nama pemilik rekening',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'digits' => ':attribute harus :digits digit angka.',
            'digits_between' => ':attribute harus :min sampai :max digit angka.',
            'unique' => ':attribute sudah dipakai.',
            'exists' => ':attribute tidak valid.',
            'in' => ':attribute tidak valid.',
            'date' => ':attribute bukan tanggal yang valid.',
            'after_or_equal' => ':attribute tidak boleh sebelum tanggal masuk.',
            'max.string' => ':attribute maksimal :max karakter.',
            'regex' => ':attribute harus 5 sampai 30 digit angka.',
        ];
    }
}
