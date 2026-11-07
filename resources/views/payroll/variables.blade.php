@extends('layouts.app')

@php $input = 'w-32 rounded border border-slate-300 px-2 py-1 text-right focus:border-slate-500 focus:outline-none disabled:bg-slate-50'; @endphp

@section('title', 'Variabel Bulanan ' . $period->label())

@section('content')
    <a href="{{ route('payroll.show', $period) }}" class="text-sm text-slate-600 underline">&larr; Payroll {{ $period->label() }}</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Variabel Bulanan {{ $period->label() }}</h1>
    <p class="mt-1 text-sm text-slate-600">
        Bonus/insentif menambah penghasilan. Denda dan kasbon dipotong dari take home pay. Kosong dianggap 0.
        Lembur diisi per hari di halaman <a href="{{ route('payroll.overtime', $period) }}" class="underline">Lembur per hari</a>.
    </p>

    @unless ($editable)
        <p class="mt-4 rounded bg-amber-50 px-4 py-3 text-sm text-amber-900">Periode tidak berstatus Draft, data hanya dapat dilihat.</p>
    @endunless

    @if ($errors->any())
        <ul class="mt-4 list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach (array_unique($errors->all()) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('payroll.variables.save', $period) }}" class="mt-4">
        @csrf
        @method('PUT')

        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th class="px-4 py-2">No.</th>
                        <th class="px-4 py-2">Nama</th>
                        <th class="px-4 py-2 text-right">Bonus/insentif (Rp)</th>
                        <th class="px-4 py-2 text-right">Denda (Rp)</th>
                        <th class="px-4 py-2 text-right">Kasbon (Rp)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($employees as $employee)
                        @php $row = $existing->get($employee->id); @endphp
                        <tr>
                            <td class="px-4 py-2">{{ $employee->employee_number }}</td>
                            <td class="px-4 py-2 font-medium text-slate-900">{{ $employee->name }}</td>
                            @foreach (['bonus', 'penalty', 'cash_advance'] as $field)
                                <td class="px-4 py-2 text-right">
                                    <input type="number" min="0" step="1" name="{{ $field }}[{{ $employee->id }}]"
                                           value="{{ old($field . '.' . $employee->id, $row->{$field} ?? 0) }}"
                                           class="{{ $input }}" @disabled(! $editable)>
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Tidak ada karyawan aktif pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($editable && $employees->isNotEmpty())
            <button type="submit" class="mt-4 rounded bg-slate-900 px-4 py-2 font-medium text-white hover:bg-slate-700">Simpan</button>
        @endif
    </form>
@endsection
