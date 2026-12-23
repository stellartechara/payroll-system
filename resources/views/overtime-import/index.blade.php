@extends('layouts.app')

@php
    $periodLabel = fn ($p) => \Illuminate\Support\Carbon::create((int) $p->year, (int) $p->month, 1)->locale('id')->translatedFormat('F Y');
@endphp

@section('title', 'Impor Lembur')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Impor Lembur</h1>
    <p class="mt-1 max-w-3xl text-sm text-slate-600">
        Unggah lembur per hari dari berkas CSV (misalnya hasil ekspor Excel atau mesin absensi) ke periode payroll yang masih <strong>Draft</strong>.
        Aturannya sama dengan layar <em>Lembur per hari</em>: pengali dan batas jam mengikuti parameter regulasi.
    </p>

    <details class="mt-3 max-w-3xl rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-700">
        <summary class="cursor-pointer font-medium text-slate-900">Format berkas</summary>
        <div class="mt-2 space-y-2">
            <p>Satu baris per karyawan per hari, dengan kolom berikut (judul kolom di baris pertama):</p>
            <table class="min-w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600">
                    <tr><th class="px-2 py-1">Kolom</th><th class="px-2 py-1">Isi</th><th class="px-2 py-1">Contoh</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr><td class="px-2 py-1 font-mono">employee_number</td><td class="px-2 py-1">Nomor karyawan</td><td class="px-2 py-1 font-mono">DEMO-001</td></tr>
                    <tr><td class="px-2 py-1 font-mono">work_date</td><td class="px-2 py-1">Tanggal lembur, harus di bulan periode</td><td class="px-2 py-1 font-mono">2026-03-10 atau 10/03/2026</td></tr>
                    <tr><td class="px-2 py-1 font-mono">day_type</td><td class="px-2 py-1"><span class="font-mono">hari_kerja</span> atau <span class="font-mono">libur</span></td><td class="px-2 py-1 font-mono">hari_kerja</td></tr>
                    <tr><td class="px-2 py-1 font-mono">minutes</td><td class="px-2 py-1">Durasi dalam menit (jam dikali 60)</td><td class="px-2 py-1 font-mono">90</td></tr>
                </tbody>
            </table>
            <ul class="list-disc space-y-1 pl-5">
                <li>Pemisah koma atau titik koma (hasil Excel Indonesia) sama-sama diterima. Judul kolom dalam bahasa Indonesia (<span class="font-mono">nomor_karyawan, tanggal, jenis_hari, menit</span>) juga boleh.</li>
                <li>Kolom <span class="font-mono">name</span> hanya penjelas dan diabaikan. Baris yang tanggal, jenis hari, dan durasinya kosong dilewati.</li>
                <li>Untuk satu karyawan di beberapa hari, buat beberapa baris. Satu catatan per karyawan per hari: mengunggah ulang hari yang sama memperbarui catatannya.</li>
                <li>Jika ada satu baris yang salah, <strong>tidak ada yang tersimpan</strong> dan baris yang bermasalah ditunjukkan. Lembur hari kerja maksimal 4 jam per hari.</li>
            </ul>
        </div>
    </details>

    @if ($errors->any())
        <ul class="mt-4 max-w-4xl list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach (array_unique($errors->all()) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($periods->isEmpty())
        <p class="mt-6 text-sm text-slate-600">Belum ada periode berstatus Draft. Buat periode payroll terlebih dahulu di menu Payroll Bulanan.</p>
    @else
        <form method="GET" action="{{ route('overtime-import.index') }}" class="mt-4 flex items-end gap-3">
            <div>
                <label for="period" class="block text-sm font-medium text-slate-700">Periode</label>
                <select id="period" name="period" class="rounded border border-slate-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                    <option value="">Pilih periode</option>
                    @foreach ($periods as $p)
                        <option value="{{ $p->id }}" @selected($period && $period->id === $p->id)>{{ $periodLabel($p) }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><button type="submit" class="rounded border border-slate-300 px-3 py-2 text-sm">Pilih</button></noscript>
        </form>
    @endif

    @if ($period)
        <div class="mt-6 flex flex-wrap items-end gap-6">
            <a href="{{ route('overtime-import.template', ['period' => $period->id]) }}"
               class="rounded border border-slate-300 px-4 py-2 text-sm hover:bg-slate-100">Unduh templat CSV</a>

            <form method="POST" action="{{ route('overtime-import.import') }}" enctype="multipart/form-data" class="flex items-end gap-2">
                @csrf
                <input type="hidden" name="period" value="{{ $period->id }}">
                <div>
                    <label for="csv" class="block text-sm font-medium text-slate-700">Berkas CSV lembur {{ $periodLabel($period) }}</label>
                    <input id="csv" name="csv" type="file" accept=".csv,text/csv,text/plain" required class="text-sm">
                </div>
                <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Impor</button>
            </form>
        </div>
        <p class="mt-2 max-w-3xl text-xs text-slate-500">
            Templat berisi satu baris per karyawan di periode ini dengan kolom lembur kosong. Salin barisnya bila satu karyawan lembur di beberapa hari.
            Setelah impor, hasilnya terlihat di layar <em>Lembur per hari</em> pada periode itu dan payroll perlu dihitung ulang.
        </p>
    @endif
@endsection
