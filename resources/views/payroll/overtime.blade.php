@extends('layouts.app')

@php
    $input = 'mt-1 rounded border border-slate-300 px-3 py-2 focus:border-slate-500 focus:outline-none';
    $typeLabel = ['weekday' => 'Hari kerja', 'holiday' => 'Hari libur'];
@endphp

@section('title', 'Lembur ' . $period->label())

@section('content')
    <a href="{{ route('payroll.show', $period) }}" class="text-sm text-slate-600 underline">&larr; Payroll {{ $period->label() }}</a>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">Lembur per Hari {{ $period->label() }}</h1>
    <p class="mt-1 text-sm text-slate-600">
        Satu catatan per karyawan per hari. Pengali lembur dan batas 4 jam per hari (hari kerja) berlaku per hari.
        Durasi diisi dalam menit (60 = 1 jam).
    </p>

    @unless ($editable)
        <p class="mt-4 rounded bg-amber-50 px-4 py-3 text-sm text-amber-900">Periode tidak berstatus Draft, data hanya dapat dilihat.</p>
    @endunless

    @if ($errors->any())
        <ul class="mt-4 list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($editable)
        <form method="POST" action="{{ route('payroll.overtime.store', $period) }}"
              class="mt-4 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4">
            @csrf
            <div>
                <label for="employee_id" class="block text-sm font-medium text-slate-700">Karyawan</label>
                <select id="employee_id" name="employee_id" required class="{{ $input }}">
                    <option value="">Pilih karyawan</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((int) old('employee_id') === $employee->id)>
                            {{ $employee->employee_number }} - {{ $employee->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="work_date" class="block text-sm font-medium text-slate-700">Tanggal</label>
                <input id="work_date" name="work_date" type="date" required value="{{ old('work_date') }}"
                       min="{{ $first->toDateString() }}" max="{{ $last->toDateString() }}" class="{{ $input }}">
            </div>
            <div>
                <label for="day_type" class="block text-sm font-medium text-slate-700">Jenis hari</label>
                <select id="day_type" name="day_type" required class="{{ $input }}">
                    @foreach ($typeLabel as $value => $label)
                        <option value="{{ $value }}" @selected(old('day_type', 'weekday') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="minutes" class="block text-sm font-medium text-slate-700">Durasi (menit)</label>
                <input id="minutes" name="minutes" type="number" min="1" max="720" required value="{{ old('minutes') }}" class="w-28 {{ $input }}">
            </div>
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 font-medium text-white hover:bg-slate-700">Tambah</button>
        </form>
    @endif

    <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-4 py-2">Tanggal</th>
                    <th class="px-4 py-2">Karyawan</th>
                    <th class="px-4 py-2">Jenis hari</th>
                    <th class="px-4 py-2 text-right">Durasi</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($entries as $entry)
                    <tr>
                        <td class="px-4 py-2">{{ $entry->work_date->format('d/m/Y') }}</td>
                        <td class="px-4 py-2 font-medium text-slate-900">{{ $names[$entry->employee_id] ?? '-' }}</td>
                        <td class="px-4 py-2">{{ $typeLabel[$entry->day_type] ?? $entry->day_type }}</td>
                        <td class="px-4 py-2 text-right">{{ intdiv($entry->minutes, 60) }} jam {{ $entry->minutes % 60 }} menit</td>
                        <td class="px-4 py-2 text-right">
                            @if ($editable)
                                <form method="POST" action="{{ route('payroll.overtime.destroy', [$period, $entry]) }}"
                                      onsubmit="return confirm('Hapus catatan lembur ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Belum ada catatan lembur.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
