@extends('layouts.app')

@php
    $label = fn ($year, $month) => \Illuminate\Support\Carbon::create((int) $year, (int) $month, 1)->locale('id')->translatedFormat('F Y');
    $rupiah = fn (int $n) => 'Rp ' . number_format(abs($n), 0, ',', '.');
    $field = 'w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none';
@endphp

@section('title', 'Koreksi')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Koreksi Periode Terkunci</h1>
    <p class="mt-1 max-w-3xl text-sm text-slate-600">
        Periode yang sudah disetujui atau dibayar <strong>tidak pernah diubah</strong>. Bila ada kekeliruan, catat koreksinya di sini:
        koreksi akan dibayarkan atau dipotong pada <strong>periode Draft berikutnya</strong>, lengkap dengan alasan dan jejak audit.
    </p>

    <details class="mt-3 max-w-3xl rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-700">
        <summary class="cursor-pointer font-medium text-slate-900">Perlakuan gaji dan pajak</summary>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            <li><strong>Kurang bayar</strong> (karyawan seharusnya menerima lebih): ditambahkan ke penghasilan bulan pembayaran seperti bonus. PPh 21 bulan itu naik mengikuti tarif TER dari total bruto, dan iuran BPJS tidak berubah.</li>
            <li><strong>Lebih bayar</strong> (karyawan terlanjur menerima lebih): dipotong dari take home pay bulan pembayaran seperti potongan lain. Pajaknya tidak diubah (asumsi sistem ini, perlu diverifikasi ke praktisi pajak).</li>
            <li>Koreksi muncul sebagai baris tersendiri di slip dan sebagai catatan "Perlu ditinjau" saat payroll dihitung, supaya pemeriksa melihatnya.</li>
            <li>Koreksi untuk karyawan yang sudah berhenti (tidak masuk periode tujuan) belum didukung dan perlu diurus di luar sistem.</li>
        </ul>
    </details>

    @if ($errors->any())
        <ul class="mt-4 max-w-4xl list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach (array_unique($errors->all()) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($sources->isEmpty())
        <p class="mt-6 text-sm text-slate-600">Belum ada periode yang terkunci (Disetujui atau Dibayar), jadi belum ada yang perlu dikoreksi.</p>
    @else
        <form method="GET" action="{{ route('adjustments.index') }}" class="mt-4 flex items-end gap-3">
            <div>
                <label for="source" class="block text-sm font-medium text-slate-700">Periode yang dikoreksi</label>
                <select id="source" name="source" class="rounded border border-slate-300 px-3 py-2 text-sm" onchange="this.form.submit()">
                    <option value="">Pilih periode</option>
                    @foreach ($sources as $s)
                        <option value="{{ $s->id }}" @selected($source && $source->id === $s->id)>{{ $label($s->year, $s->month) }} ({{ $s->status === 'paid' ? 'Dibayar' : 'Disetujui' }})</option>
                    @endforeach
                </select>
            </div>
            <noscript><button type="submit" class="rounded border border-slate-300 px-3 py-2 text-sm">Pilih</button></noscript>
        </form>
    @endif

    @if ($source)
        @if ($targets->isEmpty())
            <p class="mt-4 max-w-3xl rounded bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Belum ada periode Draft yang lebih baru dari {{ $label($source->year, $source->month) }}. Buat periode payroll berikutnya terlebih dahulu di menu Payroll Bulanan.
            </p>
        @else
            <form method="POST" action="{{ route('adjustments.store') }}" class="mt-4 max-w-3xl space-y-4 rounded-lg border border-slate-200 bg-white p-5">
                @csrf
                <input type="hidden" name="source" value="{{ $source->id }}">

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="employee" class="block text-sm font-medium text-slate-700">Karyawan</label>
                        <select id="employee" name="employee" required class="{{ $field }}">
                            <option value="">Pilih karyawan</option>
                            @foreach ($employees as $employee)
                                <option value="{{ $employee->id }}" @selected((int) old('employee') === $employee->id)>{{ $employee->name }} ({{ $employee->employee_number }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="target" class="block text-sm font-medium text-slate-700">Dibayarkan atau dipotong pada periode</label>
                        <select id="target" name="target" required class="{{ $field }}">
                            @foreach ($targets as $t)
                                <option value="{{ $t->id }}" @selected((int) old('target') === $t->id)>{{ $label($t->year, $t->month) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <fieldset>
                    <legend class="block text-sm font-medium text-slate-700">Jenis koreksi</legend>
                    <label class="mt-1 flex items-center gap-2 text-sm">
                        <input type="radio" name="kind" value="kurang" @checked(old('kind', 'kurang') === 'kurang')>
                        Kurang bayar (ditambahkan ke gaji)
                    </label>
                    <label class="mt-1 flex items-center gap-2 text-sm">
                        <input type="radio" name="kind" value="lebih" @checked(old('kind') === 'lebih')>
                        Lebih bayar (dipotong dari gaji)
                    </label>
                </fieldset>

                <div>
                    <label for="amount" class="block text-sm font-medium text-slate-700">Jumlah (Rp)</label>
                    <input id="amount" type="text" inputmode="numeric" name="amount" value="{{ old('amount') }}" required autocomplete="off" placeholder="500.000" class="{{ $field }} sm:w-60 text-right">
                </div>

                <div>
                    <label for="reason" class="block text-sm font-medium text-slate-700">Alasan (wajib, minimal 10 karakter)</label>
                    <textarea id="reason" name="reason" rows="2" required maxlength="500" class="{{ $field }}" placeholder="Contoh: lembur akhir bulan belum terinput">{{ old('reason') }}</textarea>
                </div>

                <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Simpan koreksi</button>
            </form>
        @endif
    @endif

    <h2 class="mt-8 text-lg font-semibold text-slate-900">Riwayat koreksi</h2>
    <div class="mt-2 overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-3 py-2">Periode asal</th>
                    <th class="px-3 py-2">Karyawan</th>
                    <th class="px-3 py-2 text-right">Jumlah</th>
                    <th class="px-3 py-2">Alasan</th>
                    <th class="px-3 py-2">Periode tujuan</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($history as $row)
                    <tr>
                        <td class="px-3 py-2">{{ $label($row->source_year, $row->source_month) }}</td>
                        <td class="px-3 py-2">
                            <div class="font-medium text-slate-900">{{ $row->name }}</div>
                            <div class="text-xs text-slate-500">{{ $row->employee_number }}</div>
                        </td>
                        <td class="px-3 py-2 text-right {{ $row->amount >= 0 ? 'text-slate-900' : 'text-red-700' }}">
                            {{ $row->amount >= 0 ? '+' : '-' }}{{ $rupiah((int) $row->amount) }}
                            <div class="text-xs text-slate-500">{{ $row->amount >= 0 ? 'kurang bayar' : 'lebih bayar' }}</div>
                        </td>
                        <td class="px-3 py-2">{{ $row->reason }}</td>
                        <td class="px-3 py-2">
                            @if ($row->target_year)
                                {{ $label($row->target_year, $row->target_month) }}
                                <div class="text-xs text-slate-500">{{ $row->target_status === 'draft' ? 'Menunggu dihitung' : 'Sudah dipakai' }}</div>
                            @else
                                <span class="text-slate-500">Belum ditetapkan</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 text-right">
                            @if ($row->target_status === 'draft')
                                <form method="POST" action="{{ route('adjustments.destroy', $row->id) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs text-red-700 hover:underline">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-6 text-center text-slate-500">Belum ada koreksi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
