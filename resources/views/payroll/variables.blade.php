@extends('layouts.app')

@section('title', 'Variabel Bulanan ' . $period->label())

@section('content')
    <div class="mb-6">
        <a href="{{ route('payroll.show', $period) }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6M9 12h11" />
            </svg>
            Payroll {{ $period->label() }}
        </a>
        <p class="page-eyebrow mt-5">Input penggajian</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Variabel bulanan</h1>
        <p class="mt-2 text-sm text-slate-500">Periode {{ $period->label() }} · Bonus/insentif menambah penghasilan; denda dan kasbon mengurangi take home pay.</p>
    </div>

    <p class="mb-5 rounded-xl border border-brand-100 bg-brand-50 px-4 py-3 text-sm leading-6 text-brand-900">
        Nilai kosong dianggap 0. Lembur diisi per hari di halaman
        <a href="{{ route('payroll.overtime', $period) }}" class="font-semibold underline underline-offset-2">Lembur per hari</a>.
    </p>

    @unless ($editable)
        <p class="notice-warning mb-5" role="status">Periode tidak berstatus Draft, data hanya dapat dilihat.</p>
    @endunless

    @if ($errors->any())
        <ul class="notice-error mb-5 space-y-1" role="alert">
            @foreach (array_unique($errors->all()) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('payroll.variables.save', $period) }}">
        @csrf
        @method('PUT')

        <section class="surface-card overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <h2 class="font-semibold text-slate-900">Variabel per karyawan</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $employees->count() }} karyawan pada periode ini.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="table-heading">
                        <tr>
                            <th scope="col" class="table-cell">Karyawan</th>
                            <th scope="col" class="table-cell text-right">Bonus / insentif (Rp)</th>
                            <th scope="col" class="table-cell text-right">Denda (Rp)</th>
                            <th scope="col" class="table-cell text-right">Kasbon (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($employees as $employee)
                            @php $row = $existing->get($employee->id); @endphp
                            <tr class="table-row">
                                <td class="table-cell">
                                    <span class="block font-semibold text-slate-900">{{ $employee->name }}</span>
                                    <span class="mt-1 block text-xs text-slate-500">{{ $employee->employee_number }}</span>
                                </td>
                                @foreach (['bonus', 'penalty', 'cash_advance'] as $field)
                                    <td class="table-cell text-right">
                                        <label class="sr-only" for="{{ $field }}-{{ $employee->id }}">
                                            {{ ['bonus' => 'Bonus atau insentif', 'penalty' => 'Denda', 'cash_advance' => 'Kasbon'][$field] }} untuk {{ $employee->name }}
                                        </label>
                                        <input id="{{ $field }}-{{ $employee->id }}" type="number" min="0" step="1" name="{{ $field }}[{{ $employee->id }}]"
                                               value="{{ old($field . '.' . $employee->id, $row->{$field} ?? 0) }}"
                                               class="w-36 rounded-lg border border-slate-200 px-3 py-2 text-right text-sm tabular-nums shadow-sm focus:border-brand-600 focus:outline-none focus:ring-4 focus:ring-brand-100 disabled:bg-slate-50 disabled:text-slate-500"
                                               @disabled(! $editable)>
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-14 text-center text-sm text-slate-500">Tidak ada karyawan aktif pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if ($editable && $employees->isNotEmpty())
            <div class="mt-5 flex justify-end">
                <button type="submit" class="button-primary">Simpan variabel</button>
            </div>
        @endif
    </form>
@endsection
