@extends('layouts.app')

@section('title', 'Slip Gaji Saya')

@section('content')
    <div>
        <p class="page-eyebrow">Penghasilan Anda</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Slip gaji saya</h1>
        <p class="mt-2 text-sm text-slate-500">Slip tersedia setelah gaji periode tersebut dinyatakan dibayar.</p>
    </div>

    @unless ($linked)
        <p class="notice-warning mt-5" role="status">
            Akun Anda belum tertaut dengan data karyawan. Hubungi HRD.
        </p>
    @endunless

    <section class="surface-card mt-7 overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-slate-900">Riwayat slip gaji</h2>
            <p class="mt-1 text-sm text-slate-500">Unduh rincian penghasilan dan potongan per periode.</p>
        </div>
        <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="table-heading text-left">
                <tr>
                    <th scope="col" class="table-cell">Periode</th>
                    <th scope="col" class="table-cell">Tanggal dibayar</th>
                    <th scope="col" class="table-cell text-right">Take home pay</th>
                    <th scope="col" class="table-cell text-right"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($periods as $period)
                    <tr class="table-row">
                        <td class="table-cell font-semibold text-slate-900">
                            {{ \Illuminate\Support\Carbon::create((int) $period->year, (int) $period->month, 1)->locale('id')->translatedFormat('F Y') }}
                        </td>
                        <td class="table-cell text-slate-600">
                            {{ $period->paid_at ? \Illuminate\Support\Carbon::parse($period->paid_at)->format('d/m/Y') : '-' }}
                        </td>
                        <td class="table-cell text-right font-semibold text-ink-950">Rp {{ number_format((int) $period->take_home_pay, 0, ',', '.') }}</td>
                        <td class="table-cell text-right">
                            <a href="{{ route('slips.download', $period->id) }}" class="button-secondary min-h-9 px-3 py-1.5">Unduh PDF</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-6 py-14 text-center">
                        <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-500" aria-hidden="true">
                            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 3.75h8.5L19 8.25v12A.75.75 0 0 1 18.25 21h-12a.75.75 0 0 1-.75-.75v-16.5A.75.75 0 0 1 6.25 3zm8.25.5v4.5h4.5M8 13h8m-8 4h8" />
                            </svg>
                        </span>
                        <p class="mt-4 font-semibold text-slate-900">Belum ada slip gaji</p>
                        <p class="mt-1 text-sm text-slate-500">Slip akan muncul di sini setelah periode payroll dibayar.</p>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </section>
@endsection
