@extends('layouts.app')

@php
    $statusLabel = ['draft' => 'Draft', 'verified' => 'Terverifikasi', 'approved' => 'Disetujui (terkunci)', 'paid' => 'Dibayar'];
    $statusClass = [
        'draft' => 'bg-slate-100 text-slate-700',
        'verified' => 'bg-blue-50 text-blue-800',
        'approved' => 'bg-amber-50 text-amber-800',
        'paid' => 'bg-green-50 text-green-800',
    ];
    $rupiah = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
    $name = fn ($id) => $users[$id] ?? '-';
    $user = auth()->user();
    $isHr = $user->hasRole('hr_admin');
    $isManager = $user->hasRole('manager');
    $isDirector = $user->hasRole('director');
    $hasItems = $items->isNotEmpty();
    $btn = 'rounded px-4 py-2 text-sm font-medium';
@endphp

@section('title', 'Payroll ' . $period->label())

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('payroll.index') }}" class="text-sm text-slate-600 underline">&larr; Semua periode</a>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">
                Payroll {{ $period->label() }}
                <span class="ml-2 rounded px-2 py-0.5 align-middle text-sm {{ $statusClass[$period->status] ?? '' }}">
                    {{ $statusLabel[$period->status] ?? $period->status }}
                </span>
            </h1>
        </div>
    </div>

    @if ($errors->any())
        <ul class="mt-4 list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($stale)
        <p class="mt-4 rounded bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
            Data masukan berubah sejak perhitungan terakhir (karyawan, jabatan, variabel, lembur, atau regulasi).
            Hasil di bawah sudah tidak mutakhir, dan periode tidak dapat diverifikasi atau disetujui sebelum dihitung ulang.
        </p>
    @endif

    @if (session('warnings'))
        <div class="mt-4 rounded bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
            <p class="font-medium">Perlu ditinjau:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach (session('warnings') as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($period->status === 'draft' && $period->reject_reason)
        <p class="mt-4 rounded bg-red-50 px-4 py-3 text-sm text-red-800">
            Dikembalikan oleh {{ $name($period->rejected_by) }}: {{ $period->reject_reason }}
        </p>
    @endif

    <dl class="mt-4 grid gap-x-6 gap-y-1 rounded-lg border border-slate-200 bg-white p-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <div><dt class="inline text-slate-500">Dibuat oleh:</dt> <dd class="inline">{{ $name($period->created_by) }}</dd></div>
        <div><dt class="inline text-slate-500">Dihitung oleh:</dt> <dd class="inline">{{ $name($period->calculated_by) }}{{ $period->calculated_at ? ' (' . \Illuminate\Support\Carbon::parse($period->calculated_at)->format('d/m/Y H:i') . ')' : '' }}</dd></div>
        <div><dt class="inline text-slate-500">Diverifikasi oleh:</dt> <dd class="inline">{{ $name($period->verified_by) }}</dd></div>
        <div><dt class="inline text-slate-500">Disetujui oleh:</dt> <dd class="inline">{{ $name($period->approved_by) }}</dd></div>
        <div><dt class="inline text-slate-500">Dikunci:</dt> <dd class="inline">{{ $period->locked_at ? \Illuminate\Support\Carbon::parse($period->locked_at)->format('d/m/Y H:i') : '-' }}</dd></div>
        <div><dt class="inline text-slate-500">Dibayar oleh:</dt> <dd class="inline">{{ $name($period->paid_by) }}</dd></div>
    </dl>

    {{-- Aksi per peran. Server tetap memeriksa peran dan status pada setiap aksi. --}}
    <div class="mt-4 flex flex-wrap items-start gap-3">
        @if ($isHr && $period->status === 'draft')
            <a href="{{ route('payroll.variables', $period) }}" class="{{ $btn }} border border-slate-300 hover:bg-slate-100">Variabel bulanan</a>
            <a href="{{ route('payroll.overtime', $period) }}" class="{{ $btn }} border border-slate-300 hover:bg-slate-100">Lembur per hari</a>
            <form method="POST" action="{{ route('payroll.calculate', $period) }}"
                  onsubmit="return confirm('Hitung payroll? Hasil sebelumnya akan diganti.')">
                @csrf
                <button type="submit" class="{{ $btn }} bg-slate-900 text-white hover:bg-slate-700">
                    {{ $hasItems ? 'Hitung ulang payroll' : 'Hitung payroll' }}
                </button>
            </form>
        @endif

        @if ($isManager && $period->status === 'draft' && $hasItems)
            <form method="POST" action="{{ route('payroll.verify', $period) }}"
                  onsubmit="return confirm('Verifikasi payroll ini dan teruskan ke Direksi?')">
                @csrf
                <button type="submit" class="{{ $btn }} bg-blue-700 text-white hover:bg-blue-600" @disabled($stale)>Verifikasi</button>
            </form>
        @endif

        @if ($isDirector && $period->status === 'verified')
            <form method="POST" action="{{ route('payroll.approve', $period) }}"
                  onsubmit="return confirm('Setujui payroll ini? Periode akan terkunci dan tidak dapat diubah.')">
                @csrf
                <button type="submit" class="{{ $btn }} bg-green-700 text-white hover:bg-green-600" @disabled($stale)>Setujui &amp; kunci</button>
            </form>
        @endif

        @if ($isDirector && $period->status === 'approved')
            <form method="POST" action="{{ route('payroll.paid', $period) }}"
                  onsubmit="return confirm('Tandai periode ini sudah dibayar?')">
                @csrf
                <button type="submit" class="{{ $btn }} bg-green-700 text-white hover:bg-green-600">Tandai dibayar</button>
            </form>
        @endif

        @if (($isManager || $isDirector) && $period->status === 'verified')
            <form method="POST" action="{{ route('payroll.reject', $period) }}" class="flex flex-wrap items-start gap-2">
                @csrf
                <input type="text" name="reason" placeholder="Alasan pengembalian (wajib)" required maxlength="500"
                       class="w-72 rounded border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none">
                <button type="submit" class="{{ $btn }} border border-red-300 text-red-700 hover:bg-red-50">Kembalikan ke Draft</button>
            </form>
        @endif
    </div>

    <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-4 py-2">No.</th>
                    <th class="px-4 py-2">Nama</th>
                    <th class="px-4 py-2 text-right">Penghasilan tunai</th>
                    <th class="px-4 py-2 text-right">BPJS karyawan</th>
                    <th class="px-4 py-2 text-right">PPh 21</th>
                    <th class="px-4 py-2 text-right">Potongan lain</th>
                    <th class="px-4 py-2 text-right">Take home pay</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($items as $item)
                    <tr>
                        <td class="px-4 py-2">{{ $item->employee_number }}</td>
                        <td class="px-4 py-2 font-medium text-slate-900">{{ $item->name }}</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($item->gross_cash) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($item->bpjs_employee) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($item->pph21) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($item->other_deductions) }}</td>
                        <td class="px-4 py-2 text-right font-medium text-slate-900">{{ $rupiah($item->take_home_pay) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Payroll belum dihitung.</td></tr>
                @endforelse
            </tbody>
            @if ($hasItems)
                <tfoot class="bg-slate-50 font-medium text-slate-900">
                    <tr>
                        <td colspan="2" class="px-4 py-2">Total ({{ $items->count() }} karyawan)</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($items->sum('gross_cash')) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($items->sum('bpjs_employee')) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($items->sum('pph21')) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($items->sum('other_deductions')) }}</td>
                        <td class="px-4 py-2 text-right">{{ $rupiah($items->sum('take_home_pay')) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
@endsection
