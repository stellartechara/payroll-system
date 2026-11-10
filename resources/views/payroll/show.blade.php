@extends('layouts.app')

@php
    $statusLabel = ['draft' => 'Draft', 'verified' => 'Terverifikasi', 'approved' => 'Disetujui (terkunci)', 'paid' => 'Dibayar'];
    $statusClass = [
        'draft' => 'bg-slate-100 text-slate-700',
        'verified' => 'bg-blue-50 text-blue-800',
        'approved' => 'bg-amber-50 text-amber-800',
        'paid' => 'bg-emerald-50 text-emerald-800',
    ];
    $rupiah = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
    $name = fn ($id) => $users[$id] ?? '-';
    $user = auth()->user();
    $isHr = $user->hasRole('hr_admin');
    $isManager = $user->hasRole('manager');
    $isDirector = $user->hasRole('director');
    $hasItems = $items->isNotEmpty();
@endphp

@section('title', 'Payroll ' . $period->label())

@section('content')
    <div class="mb-6">
        <a href="{{ route('payroll.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6M9 12h11" />
            </svg>
            Semua periode payroll
        </a>
        <div class="mt-5 flex flex-wrap items-center gap-3">
            <div>
                <p class="page-eyebrow">Rincian penggajian</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Payroll {{ $period->label() }}</h1>
            </div>
            <span class="inline-flex rounded-full px-3 py-1.5 text-xs font-semibold {{ $statusClass[$period->status] ?? 'bg-slate-100 text-slate-700' }}">
                {{ $statusLabel[$period->status] ?? $period->status }}
            </span>
        </div>
    </div>

    @if ($errors->any())
        <ul class="notice-error mb-5 space-y-1" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($stale)
        <p class="notice-warning mb-4" role="alert">
            Data masukan berubah sejak perhitungan terakhir (karyawan, jabatan, variabel, lembur, atau regulasi).
            Hasil di bawah sudah tidak mutakhir, dan periode tidak dapat diverifikasi atau disetujui sebelum dihitung ulang.
        </p>
    @endif

    @if (session('warnings'))
        <div class="notice-warning mb-4" role="alert">
            <p class="font-semibold">Perlu ditinjau:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach (session('warnings') as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($period->status === 'draft' && $period->reject_reason)
        <p class="notice-error mb-4">
            Dikembalikan oleh {{ $name($period->rejected_by) }}: {{ $period->reject_reason }}
        </p>
    @endif

    <section class="surface-card overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-slate-900">Jejak proses</h2>
            <p class="mt-1 text-sm text-slate-500">Riwayat pembuatan, pemeriksaan, dan pembayaran periode.</p>
        </div>
        <dl class="grid gap-x-6 gap-y-4 p-5 text-sm sm:grid-cols-2 sm:p-6 lg:grid-cols-3">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Dibuat oleh</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ $name($period->created_by) }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Dihitung oleh</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ $name($period->calculated_by) }}{{ $period->calculated_at ? ' (' . \Illuminate\Support\Carbon::parse($period->calculated_at)->format('d/m/Y H:i') . ')' : '' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Diverifikasi oleh</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ $name($period->verified_by) }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Disetujui oleh</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ $name($period->approved_by) }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Dikunci</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ $period->locked_at ? \Illuminate\Support\Carbon::parse($period->locked_at)->format('d/m/Y H:i') : '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Dibayar oleh</dt>
                <dd class="mt-1 font-medium text-slate-800">{{ $name($period->paid_by) }}</dd>
            </div>
        </dl>
    </section>

    {{-- Aksi per peran. Server tetap memeriksa peran dan status pada setiap aksi. --}}
    @if (($isHr && $period->status === 'draft') || ($isManager && $period->status === 'draft' && $hasItems) || ($isDirector && in_array($period->status, ['verified', 'approved'], true)) || (($isManager || $isDirector) && $period->status === 'verified'))
        <section class="surface-card mt-5 p-4 sm:p-5">
            <div class="mb-4">
                <h2 class="font-semibold text-slate-900">Tindakan periode</h2>
                <p class="mt-1 text-sm text-slate-500">Tindakan yang tersedia bergantung pada peran dan status periode.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($isHr && $period->status === 'draft')
                    <a href="{{ route('payroll.variables', $period) }}" class="button-secondary">Variabel bulanan</a>
                    <a href="{{ route('payroll.overtime', $period) }}" class="button-secondary">Lembur per hari</a>
                    <form method="POST" action="{{ route('payroll.calculate', $period) }}"
                          onsubmit="return confirm('Hitung payroll? Hasil sebelumnya akan diganti.')">
                        @csrf
                        <button type="submit" class="button-primary">{{ $hasItems ? 'Hitung ulang payroll' : 'Hitung payroll' }}</button>
                    </form>
                @endif

                @if ($isManager && $period->status === 'draft' && $hasItems)
                    <form method="POST" action="{{ route('payroll.verify', $period) }}"
                          onsubmit="return confirm('Verifikasi payroll ini dan teruskan ke Direksi?')">
                        @csrf
                        <button type="submit" class="button-primary" @disabled($stale)>Verifikasi payroll</button>
                    </form>
                @endif

                @if ($isDirector && $period->status === 'verified')
                    <form method="POST" action="{{ route('payroll.approve', $period) }}"
                          onsubmit="return confirm('Setujui payroll ini? Periode akan terkunci dan tidak dapat diubah.')">
                        @csrf
                        <button type="submit" class="button-primary" @disabled($stale)>Setujui &amp; kunci</button>
                    </form>
                @endif

                @if ($isDirector && $period->status === 'approved')
                    <form method="POST" action="{{ route('payroll.paid', $period) }}"
                          onsubmit="return confirm('Tandai periode ini sudah dibayar?')">
                        @csrf
                        <button type="submit" class="button-primary">Tandai dibayar</button>
                    </form>
                @endif

                @if (($isManager && $period->status === 'draft' && $hasItems) || (($isManager || $isDirector) && $period->status === 'verified'))
                    <form method="POST" action="{{ route('payroll.reject', $period) }}" class="flex w-full flex-col gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:items-end">
                        @csrf
                        <div class="w-full sm:max-w-md">
                            <label for="reason" class="field-label">Alasan pengembalian</label>
                            <input id="reason" type="text" name="reason" placeholder="Jelaskan perubahan yang diperlukan" required maxlength="500" class="form-input">
                        </div>
                        <button type="submit" class="button-secondary border-red-200 text-red-700 hover:bg-red-50">{{ $period->status === 'draft' ? 'Kembalikan ke HR dengan catatan' : 'Kembalikan ke Draft' }}</button>
                    </form>
                @endif
            </div>
        </section>
    @endif

    <section class="surface-card mt-5 overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-slate-900">Rincian pembayaran</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $items->count() }} karyawan pada periode ini.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="table-heading">
                    <tr>
                        <th scope="col" class="table-cell">Karyawan</th>
                        <th scope="col" class="table-cell text-right">Penghasilan tunai</th>
                        <th scope="col" class="table-cell text-right">BPJS karyawan</th>
                        <th scope="col" class="table-cell text-right">PPh 21</th>
                        <th scope="col" class="table-cell text-right">Potongan lain</th>
                        <th scope="col" class="table-cell text-right">Take home pay</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($items as $item)
                        <tr class="table-row">
                            <td class="table-cell">
                                <span class="block font-semibold text-slate-900">{{ $item->name }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ $item->employee_number }}</span>
                            </td>
                            <td class="table-cell text-right text-slate-700">{{ $rupiah($item->gross_cash) }}</td>
                            <td class="table-cell text-right text-slate-700">{{ $rupiah($item->bpjs_employee) }}</td>
                            <td class="table-cell text-right text-slate-700">{{ $rupiah($item->pph21) }}</td>
                            <td class="table-cell text-right text-slate-700">{{ $rupiah($item->other_deductions) }}</td>
                            <td class="table-cell text-right font-semibold text-ink-950">{{ $rupiah($item->take_home_pay) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-14 text-center text-sm text-slate-500">Payroll belum dihitung.</td></tr>
                    @endforelse
                </tbody>
                @if ($hasItems)
                    <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold text-slate-900">
                        <tr>
                            <td class="table-cell">Total ({{ $items->count() }} karyawan)</td>
                            <td class="table-cell text-right">{{ $rupiah($items->sum('gross_cash')) }}</td>
                            <td class="table-cell text-right">{{ $rupiah($items->sum('bpjs_employee')) }}</td>
                            <td class="table-cell text-right">{{ $rupiah($items->sum('pph21')) }}</td>
                            <td class="table-cell text-right">{{ $rupiah($items->sum('other_deductions')) }}</td>
                            <td class="table-cell text-right">{{ $rupiah($items->sum('take_home_pay')) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </section>
@endsection
