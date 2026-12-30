@extends('layouts.app')

@php
    $rupiah = fn (int $n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
@endphp

@section('title', 'Rekap BPA1')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Rekap BPA1 (bukti pemotongan PPh 21 pegawai tetap)</h1>
    <p class="mt-1 max-w-3xl rounded bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <strong>Ini lembar kerja, bukan bukti potong resmi.</strong> Bukti pemotongan yang sah hanya diterbitkan lewat Coretax (e-Bupot), lengkap dengan nomor
        dan kode QR dari sistem DJP. Rekap ini menyiapkan angka-angka bagian B formulir BPA1 dari data payroll yang sudah terkunci,
        supaya HR tinggal menyalinnya ke Coretax.
    </p>

    <details class="mt-3 max-w-3xl rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-700">
        <summary class="cursor-pointer font-medium text-slate-900">Yang perlu diketahui</summary>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            <li>Hanya karyawan yang <strong>masa pajak terakhirnya</strong> (Desember, atau bulan berhenti bekerja) sudah <strong>Disetujui atau Dibayar</strong> yang muncul.</li>
            <li>NIK dan NPWP sengaja <strong>disamarkan</strong> seperti di slip. Pakai NIK atau NPWP lengkap dari arsip HR saat mengisi Coretax.</li>
            <li>Data yang belum ada di sistem (alamat, jenis kelamin, nama penandatangan) ditandai "isi di Coretax". Identitas perusahaan diambil dari pengaturan <span class="font-mono">PAYROLL_COMPANY_*</span> di berkas .env.</li>
            <li>Bulan yang berasal dari <strong>saldo awal</strong> hanya punya total, tanpa rincian gaji, tunjangan, atau lembur. Penghasilan dari pemberi kerja sebelumnya belum didukung.</li>
            <li>Kolom <strong>Catatan</strong> menandai hal yang perlu diperiksa sebelum angkanya dipakai.</li>
        </ul>
    </details>

    @if ($years === [])
        <p class="mt-6 text-sm text-slate-600">Belum ada periode yang terkunci, jadi belum ada rekap.</p>
    @else
        <div class="mt-4 flex flex-wrap items-end gap-6">
            <form method="GET" action="{{ route('bpa1.index') }}" class="flex items-end gap-2">
                <div>
                    <label for="year" class="block text-sm font-medium text-slate-700">Tahun pajak</label>
                    <select id="year" name="year" class="rounded border border-slate-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                        @foreach ($years as $y)
                            <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button type="submit" class="rounded border border-slate-300 px-3 py-2 text-sm">Tampilkan</button></noscript>
            </form>

            @if ($rows->isNotEmpty())
                <a href="{{ route('bpa1.csv', ['year' => $year]) }}" class="rounded border border-slate-300 px-4 py-2 text-sm hover:bg-slate-100">Unduh CSV semua karyawan</a>
            @endif
        </div>

        <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th class="px-3 py-2">Karyawan</th>
                        <th class="px-3 py-2">Masa pajak terakhir</th>
                        <th class="px-3 py-2 text-right">Bruto setahun</th>
                        <th class="px-3 py-2 text-right">PPh 21 setahun</th>
                        <th class="px-3 py-2 text-right">Dipotong sebelumnya</th>
                        <th class="px-3 py-2 text-right">PPh masa terakhir</th>
                        <th class="px-3 py-2">Catatan</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        <tr>
                            <td class="px-3 py-2">
                                <div class="font-medium text-slate-900">{{ $row['name'] }}</div>
                                <div class="text-xs text-slate-500">{{ $row['employee_number'] }}</div>
                            </td>
                            <td class="px-3 py-2">
                                {{ $report->monthLabel($year, $row['last_month']) }}
                                <div class="text-xs text-slate-500">{{ $row['kind'] }} ({{ $row['months'] }} bulan)</div>
                            </td>
                            <td class="px-3 py-2 text-right">{{ $rupiah($row['gross_year']) }}</td>
                            <td class="px-3 py-2 text-right">{{ $rupiah($row['annual_tax']) }}</td>
                            <td class="px-3 py-2 text-right">{{ $rupiah($row['withheld_before']) }}</td>
                            <td class="px-3 py-2 text-right {{ $row['tax_this_period'] < 0 ? 'text-red-700' : '' }}">{{ $rupiah($row['tax_this_period']) }}</td>
                            <td class="px-3 py-2 text-xs text-amber-800">
                                @foreach ($row['warnings'] as $warning)
                                    <div>{{ $warning }}</div>
                                @endforeach
                            </td>
                            <td class="px-3 py-2 text-right">
                                <a href="{{ route('bpa1.worksheet', ['employee' => $row['employee_id'], 'year' => $year]) }}" class="text-xs text-slate-900 underline">Lembar kerja PDF</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">Belum ada karyawan dengan masa pajak terakhir yang sudah disetujui pada tahun {{ $year }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
@endsection
