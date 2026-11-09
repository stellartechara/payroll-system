@extends('layouts.app')

@php $typeLabel = ['weekday' => 'Hari kerja', 'holiday' => 'Hari libur']; @endphp

@section('title', 'Lembur ' . $period->label())

@section('content')
    <div class="mb-6">
        <a href="{{ route('payroll.show', $period) }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6M9 12h11" />
            </svg>
            Payroll {{ $period->label() }}
        </a>
        <p class="page-eyebrow mt-5">Input penggajian</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Lembur per hari</h1>
        <p class="mt-2 text-sm text-slate-500">Periode {{ $period->label() }} · Satu catatan per karyawan per hari.</p>
    </div>

    <p class="mb-5 rounded-xl border border-brand-100 bg-brand-50 px-4 py-3 text-sm leading-6 text-brand-900">
        Pengali lembur dan batas 4 jam per hari (hari kerja) berlaku per hari. Durasi diisi dalam menit (60 = 1 jam).
    </p>

    @unless ($editable)
        <p class="notice-warning mb-5" role="status">Periode tidak berstatus Draft, data hanya dapat dilihat.</p>
    @endunless

    @if ($errors->any())
        <ul class="notice-error mb-5 space-y-1" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($editable)
        <form method="POST" action="{{ route('payroll.overtime.store', $period) }}" class="surface-card p-4 sm:p-5">
            @csrf
            <div class="mb-4">
                <h2 class="font-semibold text-slate-900">Tambah catatan lembur</h2>
                <p class="mt-1 text-sm text-slate-500">Pilih karyawan dan tanggal, lalu masukkan durasi lembur dalam menit.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(14rem,2fr)_repeat(3,minmax(8rem,1fr))_auto] lg:items-end">
                <div>
                    <label for="employee_id" class="field-label">Karyawan</label>
                    <select id="employee_id" name="employee_id" required class="form-input">
                        <option value="">Pilih karyawan</option>
                        @foreach ($employees as $employee)
                            <option value="{{ $employee->id }}" @selected((int) old('employee_id') === $employee->id)>
                                {{ $employee->employee_number }} - {{ $employee->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="work_date" class="field-label">Tanggal</label>
                    <input id="work_date" name="work_date" type="date" required value="{{ old('work_date') }}"
                           min="{{ $first->toDateString() }}" max="{{ $last->toDateString() }}" class="form-input">
                </div>
                <div>
                    <label for="day_type" class="field-label">Jenis hari</label>
                    <select id="day_type" name="day_type" required class="form-input">
                        @foreach ($typeLabel as $value => $label)
                            <option value="{{ $value }}" @selected(old('day_type', 'weekday') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="minutes" class="field-label">Durasi (menit)</label>
                    <input id="minutes" name="minutes" type="number" min="1" max="720" required value="{{ old('minutes') }}" class="form-input">
                </div>
                <button type="submit" class="button-primary sm:col-span-2 lg:col-span-1">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                    </svg>
                    Tambah
                </button>
            </div>
        </form>
    @endif

    <section class="surface-card mt-6 overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-slate-900">Catatan lembur</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $entries->count() }} catatan pada periode ini.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="table-heading">
                    <tr>
                        <th scope="col" class="table-cell">Tanggal</th>
                        <th scope="col" class="table-cell">Karyawan</th>
                        <th scope="col" class="table-cell">Jenis hari</th>
                        <th scope="col" class="table-cell text-right">Durasi</th>
                        <th scope="col" class="table-cell text-right"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($entries as $entry)
                        <tr class="table-row">
                            <td class="table-cell whitespace-nowrap text-slate-600">{{ $entry->work_date->format('d/m/Y') }}</td>
                            <td class="table-cell font-medium text-slate-800">{{ $names[$entry->employee_id] ?? '-' }}</td>
                            <td class="table-cell">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $entry->day_type === 'holiday' ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $typeLabel[$entry->day_type] ?? $entry->day_type }}
                                </span>
                            </td>
                            <td class="table-cell text-right text-slate-700">{{ intdiv($entry->minutes, 60) }} jam {{ $entry->minutes % 60 }} menit</td>
                            <td class="table-cell text-right">
                                @if ($editable)
                                    <form method="POST" action="{{ route('payroll.overtime.destroy', [$period, $entry]) }}"
                                          onsubmit="return confirm('Hapus catatan lembur ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="button-danger">Hapus</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-14 text-center text-sm text-slate-500">Belum ada catatan lembur.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
