@extends('layouts.app')

@php
    $input = 'w-full rounded border border-slate-300 px-2 py-1 text-sm text-right focus:border-slate-500 focus:outline-none';
    $rupiah = fn (int $n) => 'Rp ' . number_format($n, 0, ',', '.');
    $periodLabel = fn ($p) => \Illuminate\Support\Carbon::create((int) $p->year, (int) $p->month, 1)->locale('id')->translatedFormat('F Y');
@endphp

@section('title', 'THR')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Tunjangan Hari Raya (THR)</h1>
    <p class="mt-1 max-w-3xl text-sm text-slate-600">
        Sistem mengusulkan THR keagamaan menurut Permenaker 6/2016: masa kerja <strong>12 bulan atau lebih</strong> mendapat 1 bulan upah,
        <strong>1 sampai kurang dari 12 bulan</strong> mendapat masa kerja dibagi 12 dikali 1 bulan upah, dan kurang dari 1 bulan belum berhak.
        Upah yang dipakai adalah gaji pokok ditambah tunjangan tetap. Usulan ini dapat Anda ubah sebelum disimpan.
    </p>

    <details class="mt-3 max-w-3xl rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-700">
        <summary class="cursor-pointer font-medium text-slate-900">Hal yang perlu diketahui</summary>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            <li>THR wajib dibayarkan paling lambat 7 hari sebelum hari raya. Pilih periode payroll tempat THR akan dibayarkan.</li>
            <li>Masa kerja dihitung dalam <strong>bulan penuh</strong> sampai tanggal hari raya (sisa hari tidak dibulatkan).</li>
            <li>THR termasuk penghasilan bruto bulan itu: PPh 21 bulan tersebut naik mengikuti tarif TER dari total penghasilan, tetapi THR <strong>tidak</strong> menambah dasar iuran BPJS.</li>
            <li>Hanya untuk pekerja bulanan. Pekerja harian dengan upah rata-rata belum didukung.</li>
            <li>Bonus tahunan atau bonus lain diisi di <strong>Variabel bulanan</strong> pada periode payroll, bukan di sini.</li>
        </ul>
    </details>

    @if ($errors->any())
        <ul class="mt-4 max-w-4xl list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach (array_unique($errors->all()) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($problem)
        <p class="mt-4 max-w-4xl rounded bg-amber-50 px-4 py-3 text-sm text-amber-800">{{ $problem }}</p>
    @endif

    @if ($periods->isEmpty())
        <p class="mt-6 text-sm text-slate-600">Belum ada periode berstatus Draft. Buat periode payroll terlebih dahulu di menu Payroll Bulanan.</p>
    @else
        <form method="GET" action="{{ route('thr.index') }}" class="mt-4 flex flex-wrap items-end gap-4">
            <div>
                <label for="period" class="block text-sm font-medium text-slate-700">Periode pembayaran</label>
                <select id="period" name="period" class="rounded border border-slate-300 px-3 py-2 text-sm" required>
                    <option value="">Pilih periode</option>
                    @foreach ($periods as $p)
                        <option value="{{ $p->id }}" @selected($period && $period->id === $p->id)>{{ $periodLabel($p) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="holiday" class="block text-sm font-medium text-slate-700">Tanggal hari raya</label>
                <input id="holiday" type="date" name="holiday" value="{{ $holiday?->toDateString() }}" required class="rounded border border-slate-300 px-3 py-2 text-sm">
            </div>
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Tampilkan usulan THR</button>
        </form>
    @endif

    @if ($period && $holiday && ! $problem)
        <form method="POST" action="{{ route('thr.save') }}" class="mt-6">
            @csrf
            <input type="hidden" name="period" value="{{ $period->id }}">
            <input type="hidden" name="holiday" value="{{ $holiday->toDateString() }}">

            <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th class="px-3 py-2">Karyawan</th>
                            <th class="px-3 py-2">Tanggal masuk</th>
                            <th class="px-3 py-2 text-right">Masa kerja</th>
                            <th class="px-3 py-2 text-right">Upah dasar</th>
                            <th class="px-3 py-2 text-right">Usulan sistem</th>
                            <th class="px-3 py-2 text-right">THR dibayarkan (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $row)
                            @php
                                $employee = $row['employee'];
                                $value = old("amounts.{$employee->id}", $row['saved'] ?? $row['proposal']);
                                $differs = $row['saved'] !== null && (int) $row['saved'] !== (int) $row['proposal'];
                            @endphp
                            <tr>
                                <td class="px-3 py-2">
                                    <div class="font-medium text-slate-900">{{ $employee->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $employee->employee_number }}</div>
                                    @if ($row['note'] !== '')
                                        <div class="text-xs text-amber-700">{{ $row['note'] }}</div>
                                    @endif
                                    @if ($differs)
                                        <div class="text-xs text-slate-500">Berbeda dari usulan sistem.</div>
                                    @endif
                                </td>
                                <td class="px-3 py-2">{{ $employee->join_date->format('d/m/Y') }}</td>
                                <td class="px-3 py-2 text-right">{{ $row['months'] }} bulan</td>
                                <td class="px-3 py-2 text-right">{{ $rupiah($row['wage']) }}</td>
                                <td class="px-3 py-2 text-right">{{ $rupiah($row['proposal']) }}</td>
                                <td class="px-3 py-2">
                                    <input type="text" inputmode="numeric" name="amounts[{{ $employee->id }}]" autocomplete="off"
                                           value="{{ $value ?: '' }}" placeholder="0" class="{{ $input }}">
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-6 text-center text-slate-500">Tidak ada karyawan pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($rows !== [])
                <p class="mt-2 text-xs text-slate-500">Mengosongkan atau mengisi 0 berarti tidak ada THR (THR yang sudah tersimpan akan dihapus).</p>
                <button type="submit" class="mt-3 rounded bg-slate-900 px-4 py-2 font-medium text-white hover:bg-slate-700">Simpan THR ke periode ini</button>
            @endif
        </form>
    @endif
@endsection
