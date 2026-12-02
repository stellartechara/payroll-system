@extends('layouts.app')

@php
    $input = 'w-full rounded border border-slate-300 px-2 py-1 text-sm focus:border-slate-500 focus:outline-none disabled:bg-slate-50 disabled:text-slate-500';
    $monthName = fn (int $m) => \Illuminate\Support\Carbon::create(2000, $m, 1)->locale('id')->translatedFormat('F');
@endphp

@section('title', 'Saldo Awal Pajak')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Saldo Awal Pajak</h1>
    <p class="mt-1 max-w-3xl text-sm text-slate-600">
        Isi bagian ini <strong>hanya jika perusahaan baru memakai aplikasi ini setelah bulan Januari</strong>.
        PPh 21 bulan terakhir (Desember, atau bulan karyawan berhenti) dihitung dari penghasilan dan pajak
        <em>setahun penuh</em>, sehingga sistem perlu tahu total bulan-bulan sebelum aplikasi ini dipakai.
        Cukup masukkan <strong>total akumulasi per karyawan</strong> dari sistem atau laporan bulanan yang lama, bukan per bulan.
    </p>

    <details class="mt-3 max-w-3xl rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-700">
        <summary class="cursor-pointer font-medium text-slate-900">Cara mengisi</summary>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            <li><strong>Sampai bulan</strong>: bulan terakhir yang sudah diproses di sistem lama (misalnya September jika aplikasi ini mulai dipakai bulan Oktober).</li>
            <li><strong>Jumlah bulan</strong>: boleh dikosongkan. Sistem menghitungnya otomatis dari tanggal masuk karyawan sampai bulan terakhir tadi. Isi hanya jika ada bulan tanpa penghasilan.</li>
            <li><strong>Bruto pajak</strong>: jumlah penghasilan bruto untuk pajak semua bulan itu (gaji, tunjangan, bonus, lembur, ditambah premi JKK dan JKM yang dibayar perusahaan).</li>
            <li><strong>Iuran JHT dan JP</strong>: jumlah potongan JHT dan JP milik karyawan semua bulan itu.</li>
            <li><strong>PPh 21 yang sudah dipotong</strong>: jumlah PPh 21 yang dipotong dan disetor semua bulan itu.</li>
            <li>Bulan yang sudah dihitung di aplikasi ini <strong>tidak boleh</strong> dicakup lagi di sini, supaya tidak terhitung dua kali.</li>
            <li>Mengosongkan seluruh isian satu karyawan akan menghapus saldo awalnya. Setelah PPh 21 bulan terakhir karyawan itu disetujui, saldonya <strong>terkunci</strong>.</li>
        </ul>
    </details>

    @if ($errors->any())
        <ul class="mt-4 max-w-4xl list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach (array_unique($errors->all()) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <div class="mt-4 flex flex-wrap items-end gap-6">
        <form method="GET" action="{{ route('opening.index') }}" class="flex items-end gap-2">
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

        <a href="{{ route('opening.template', ['year' => $year]) }}"
           class="rounded border border-slate-300 px-4 py-2 text-sm hover:bg-slate-100">Unduh templat CSV</a>

        <form method="POST" action="{{ route('opening.import') }}" enctype="multipart/form-data" class="flex items-end gap-2">
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <div>
                <label for="csv" class="block text-sm font-medium text-slate-700">Impor dari CSV</label>
                <input id="csv" name="csv" type="file" accept=".csv,text/csv,text/plain" required class="text-sm">
            </div>
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Impor</button>
        </form>
    </div>
    <p class="mt-1 max-w-3xl text-xs text-slate-500">
        Templat CSV sudah berisi daftar karyawan. Isi kolomnya dari Excel (pemisah koma atau titik koma, nominal boleh memakai titik ribuan),
        lalu impor. Jika ada satu baris yang salah, tidak ada yang tersimpan dan baris yang bermasalah ditunjukkan.
    </p>

    <form method="POST" action="{{ route('opening.save') }}" class="mt-6">
        @csrf
        <input type="hidden" name="year" value="{{ $year }}">

        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th class="px-3 py-2">Karyawan</th>
                        <th class="px-3 py-2">Sampai bulan</th>
                        <th class="px-3 py-2">Jumlah bulan</th>
                        <th class="px-3 py-2 text-right">Bruto pajak (Rp)</th>
                        <th class="px-3 py-2 text-right">Iuran JHT dan JP (Rp)</th>
                        <th class="px-3 py-2 text-right">PPh 21 dipotong (Rp)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($employees as $employee)
                        @php
                            $balance = $balances->get($employee->id);
                            $locked = $balance !== null && $used->get($employee->id, false);
                            $name = "rows.{$employee->id}";
                        @endphp
                        <tr>
                            <td class="px-3 py-2">
                                <div class="font-medium text-slate-900">{{ $employee->name }}</div>
                                <div class="text-xs text-slate-500">
                                    {{ $employee->employee_number }}
                                    @if ($locked)
                                        <span class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-amber-800">Terkunci</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-2">
                                <select name="rows[{{ $employee->id }}][through_month]" class="{{ $input }}" @disabled($locked)>
                                    <option value="">-</option>
                                    @foreach (range(1, 11) as $m)
                                        <option value="{{ $m }}" @selected((string) old("{$name}.through_month", $balance->through_month ?? '') === (string) $m)>{{ $monthName($m) }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-3 py-2">
                                <input type="text" inputmode="numeric" name="rows[{{ $employee->id }}][months]" placeholder="otomatis"
                                       value="{{ old("{$name}.months", $balance->months ?? '') }}" class="{{ $input }} w-24" @disabled($locked)>
                            </td>
                            @foreach (['gross_tax_total', 'pension_total', 'pph21_withheld_total'] as $field)
                                <td class="px-3 py-2">
                                    <input type="text" inputmode="numeric" name="rows[{{ $employee->id }}][{{ $field }}]" autocomplete="off"
                                           value="{{ old("{$name}.{$field}", $balance->{$field} ?? '') }}" class="{{ $input }} text-right" @disabled($locked)>
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-slate-500">Tidak ada karyawan yang bekerja pada tahun {{ $year }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($employees->isNotEmpty())
            <button type="submit" class="mt-4 rounded bg-slate-900 px-4 py-2 font-medium text-white hover:bg-slate-700">Simpan saldo awal</button>
        @endif
    </form>
@endsection
