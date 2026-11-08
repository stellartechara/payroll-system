@extends('layouts.app')

@section('title', 'Slip Gaji Saya')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Slip Gaji Saya</h1>
    <p class="mt-1 text-sm text-slate-600">Slip tersedia setelah gaji periode tersebut dinyatakan dibayar.</p>

    @unless ($linked)
        <p class="mt-4 rounded bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Akun Anda belum tertaut dengan data karyawan. Hubungi HRD.
        </p>
    @endunless

    <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-4 py-2">Periode</th>
                    <th class="px-4 py-2">Tanggal dibayar</th>
                    <th class="px-4 py-2 text-right">Take home pay</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($periods as $period)
                    <tr>
                        <td class="px-4 py-2 font-medium text-slate-900">
                            {{ \Illuminate\Support\Carbon::create((int) $period->year, (int) $period->month, 1)->locale('id')->translatedFormat('F Y') }}
                        </td>
                        <td class="px-4 py-2">
                            {{ $period->paid_at ? \Illuminate\Support\Carbon::parse($period->paid_at)->format('d/m/Y') : '-' }}
                        </td>
                        <td class="px-4 py-2 text-right">Rp {{ number_format((int) $period->take_home_pay, 0, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right">
                            <a href="{{ route('slips.download', $period->id) }}" class="text-slate-700 underline">Unduh PDF</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">Belum ada slip gaji.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
