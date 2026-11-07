@extends('layouts.app')

@php
    $statusLabel = ['draft' => 'Draft', 'verified' => 'Terverifikasi', 'approved' => 'Disetujui (terkunci)', 'paid' => 'Dibayar'];
    $statusClass = [
        'draft' => 'bg-slate-100 text-slate-700',
        'verified' => 'bg-blue-50 text-blue-800',
        'approved' => 'bg-amber-50 text-amber-800',
        'paid' => 'bg-green-50 text-green-800',
    ];
    $input = 'rounded border border-slate-300 px-3 py-2 focus:border-slate-500 focus:outline-none';
@endphp

@section('title', 'Payroll Bulanan')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Payroll Bulanan</h1>

    @if ($errors->any())
        <ul class="mt-4 list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @role('hr_admin')
        <form method="POST" action="{{ route('payroll.store') }}" class="mt-4 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4">
            @csrf
            <div>
                <label for="month" class="block text-sm font-medium text-slate-700">Bulan</label>
                <select id="month" name="month" class="{{ $input }}">
                    @foreach (range(1, 12) as $m)
                        <option value="{{ $m }}" @selected((int) old('month', now()->month) === $m)>
                            {{ \Illuminate\Support\Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="year" class="block text-sm font-medium text-slate-700">Tahun</label>
                <input id="year" name="year" type="number" min="2024" max="2100" value="{{ old('year', now()->year) }}" class="w-28 {{ $input }}">
            </div>
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 font-medium text-white hover:bg-slate-700">Buat periode</button>
        </form>
    @endrole

    <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-4 py-2">Periode</th>
                    <th class="px-4 py-2">Status</th>
                    <th class="px-4 py-2 text-right">Karyawan</th>
                    <th class="px-4 py-2 text-right">Total take home pay</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($periods as $period)
                    @php $total = $totals->get($period->id); @endphp
                    <tr>
                        <td class="px-4 py-2 font-medium text-slate-900">{{ $period->label() }}</td>
                        <td class="px-4 py-2">
                            <span class="rounded px-2 py-0.5 text-xs {{ $statusClass[$period->status] ?? '' }}">
                                {{ $statusLabel[$period->status] ?? $period->status }}
                            </span>
                        </td>
                        <td class="px-4 py-2 text-right">{{ $total->employees ?? '-' }}</td>
                        <td class="px-4 py-2 text-right">{{ $total ? 'Rp ' . number_format((int) $total->total_thp, 0, ',', '.') : '-' }}</td>
                        <td class="px-4 py-2 text-right">
                            <a href="{{ route('payroll.show', $period) }}" class="text-slate-700 underline">Buka</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">Belum ada periode payroll.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
