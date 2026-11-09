@extends('layouts.app')

@php
    $statusLabel = ['draft' => 'Draft', 'verified' => 'Terverifikasi', 'approved' => 'Disetujui (terkunci)', 'paid' => 'Dibayar'];
    $statusClass = [
        'draft' => 'bg-slate-100 text-slate-700',
        'verified' => 'bg-blue-50 text-blue-800',
        'approved' => 'bg-amber-50 text-amber-800',
        'paid' => 'bg-emerald-50 text-emerald-800',
    ];
@endphp

@section('title', 'Payroll Bulanan')

@section('content')
    <div>
        <p class="page-eyebrow">Penggajian</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Payroll bulanan</h1>
        <p class="mt-2 text-sm text-slate-500">Pantau proses penggajian dan status persetujuan tiap periode.</p>
    </div>

    @if ($errors->any())
        <ul class="notice-error mt-5 space-y-1" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @role('hr_admin')
        <form method="POST" action="{{ route('payroll.store') }}" class="surface-card mt-6 flex flex-col gap-4 p-4 sm:flex-row sm:items-end sm:p-5">
            @csrf
            <div class="sm:min-w-48">
                <label for="month" class="field-label">Bulan</label>
                <select id="month" name="month" class="form-input">
                    @foreach (range(1, 12) as $m)
                        <option value="{{ $m }}" @selected((int) old('month', now()->month) === $m)>
                            {{ \Illuminate\Support\Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="sm:w-36">
                <label for="year" class="field-label">Tahun</label>
                <input id="year" name="year" type="number" min="2024" max="2100" value="{{ old('year', now()->year) }}" class="form-input">
            </div>
            <button type="submit" class="button-primary sm:mb-0.5">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                </svg>
                Buat periode
            </button>
        </form>
    @endrole

    <section class="surface-card mt-6 overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-slate-900">Riwayat periode</h2>
            <p class="mt-1 text-sm text-slate-500">Pilih periode untuk melihat rincian dan melanjutkan proses payroll.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="table-heading">
                    <tr>
                        <th scope="col" class="table-cell">Periode</th>
                        <th scope="col" class="table-cell">Status</th>
                        <th scope="col" class="table-cell text-right">Karyawan</th>
                        <th scope="col" class="table-cell text-right">Total take home pay</th>
                        <th scope="col" class="table-cell text-right"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($periods as $period)
                        @php $total = $totals->get($period->id); @endphp
                        <tr class="table-row">
                            <td class="table-cell font-semibold text-slate-900">{{ $period->label() }}</td>
                            <td class="table-cell">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass[$period->status] ?? 'bg-slate-100 text-slate-700' }}">
                                    {{ $statusLabel[$period->status] ?? $period->status }}
                                </span>
                            </td>
                            <td class="table-cell text-right text-slate-600">{{ $total->employees ?? '-' }}</td>
                            <td class="table-cell text-right font-medium text-ink-950">{{ $total ? 'Rp ' . number_format((int) $total->total_thp, 0, ',', '.') : '-' }}</td>
                            <td class="table-cell text-right">
                                <a href="{{ route('payroll.show', $period) }}" class="button-secondary min-h-9 px-3 py-1.5">Lihat detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-14 text-center">
                                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-500" aria-hidden="true">
                                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 3v3m10-3v3M4 9h16M5.5 5h13A1.5 1.5 0 0 1 20 6.5v12a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18.5v-12A1.5 1.5 0 0 1 5.5 5z" />
                                    </svg>
                                </span>
                                <p class="mt-4 font-semibold text-slate-900">Belum ada periode payroll</p>
                                <p class="mt-1 text-sm text-slate-500">Periode yang dibuat akan muncul di daftar ini.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
