<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('hr_admin') ?? false;
    }

    public function rules(): array
    {
        $position = $this->route('position');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('positions', 'name')->ignore($position?->id)],
            'base_salary' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'fixed_allowance' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nama jabatan',
            'base_salary' => 'Gaji pokok',
            'fixed_allowance' => 'Tunjangan tetap',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'unique' => ':attribute sudah dipakai.',
            'integer' => ':attribute harus berupa bilangan bulat (rupiah).',
            'min.numeric' => ':attribute tidak boleh negatif.',
            'max.numeric' => ':attribute melebihi batas wajar.',
            'max.string' => ':attribute maksimal :max karakter.',
        ];
    }
}
