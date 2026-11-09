@extends('layouts.app')

@php
    $statusLabel = ['current' => 'Berlaku', 'scheduled' => 'Terjadwal', 'history' => 'Riwayat'];
    $statusClass = [
        'current' => 'bg-emerald-50 text-emerald-700',
        'scheduled' => 'bg-blue-50 text-blue-800',
        'history' => 'bg-slate-100 text-slate-600',
    ];
    $fmt = fn ($date) => \Illuminate\Support\Carbon::parse($date)->format('d/m/Y');
@endphp

@section('title', 'Parameter Regulasi')

@section('content')
    <div>
        <p class="page-eyebrow">Pengaturan payroll</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Parameter regulasi</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">
            Tarif iuran, batas upah, dan tabel TER disimpan sebagai versi. Nilai lama tidak pernah diubah; perubahan berlaku mulai tanggal yang dipilih,
            sehingga slip periode terdahulu tetap dapat ditelusuri dengan aturan saat itu. Semua perubahan tercatat di Audit Log.
        </p>
    </div>

    <section class="mt-6 flex gap-3 rounded-2xl border border-brand-100 bg-brand-50 p-4 sm:p-5" role="note">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white text-brand-700 shadow-sm" aria-hidden="true">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13.1a2 2 0 0 0-3.4 0z" />
            </svg>
        </span>
        <div class="text-sm leading-6 text-brand-900">
            <p class="font-semibold">Tanggal berlaku paling awal: {{ $earliest->format('d/m/Y') }}</p>
            @if ($lockedUntil)
                <p class="text-brand-800">Periode sampai {{ $lockedUntil->format('d/m/Y') }} sudah terkunci.</p>
            @endif
            <p class="text-brand-800">Setelah ada perubahan, periode Draft otomatis ditandai perlu dihitung ulang.</p>
        </div>
    </section>

    @if (session('status'))
        <p class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="notice-error mt-5" role="alert">{{ session('error') }}</p>
    @endif

    @if ($errors->any())
        <ul class="notice-error mt-5 space-y-1" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <section class="surface-card mt-7 overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <p class="page-eyebrow">Versi baru</p>
            <h2 class="mt-1 font-semibold text-slate-900">Tambah versi parameter</h2>
            <p class="mt-1 text-sm text-slate-500">Parameter yang diubah akan berlaku mulai tanggal 1 pada bulan yang dipilih.</p>
        </div>
        <form method="POST" action="{{ route('regulation.store') }}" class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
            @csrf
            <div class="sm:col-span-2">
                <label for="key" class="field-label">Parameter</label>
                <select id="key" name="key" required class="form-input">
                    <option value="">Pilih parameter</option>
                    @foreach ($groups as $group => $items)
                        <optgroup label="{{ $group }}">
                            @foreach ($items as $key => $item)
                                <option value="{{ $key }}" @selected(old('key') === $key)>
                                    {{ $item['label'] }} ({{ $catalog[$key]['type'] === 'percent' ? 'persen' : 'rupiah' }})
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="value" class="field-label">Nilai baru</label>
                <input id="value" name="value" type="text" required maxlength="20" autocomplete="off" value="{{ old('value') }}"
                       class="form-input" placeholder="Misalnya: 2 atau 12.000.000">
            </div>
            <div>
                <label for="effective_from" class="field-label">Berlaku mulai</label>
                <input id="effective_from" name="effective_from" type="date" required min="{{ $earliest->toDateString() }}"
                       value="{{ old('effective_from') }}" class="form-input">
                <p class="mt-2 text-xs text-slate-500">Pilih tanggal 1 pada bulan mulai berlaku.</p>
            </div>
            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-4 sm:col-span-2 sm:flex-row sm:justify-end">
                <button type="submit" class="button-primary">Tambah versi parameter</button>
            </div>
        </form>
    </section>

    <section class="mt-9" aria-labelledby="parameter-heading">
        <div class="mb-4">
            <p class="page-eyebrow">Riwayat nilai</p>
            <h2 id="parameter-heading" class="mt-1 text-xl font-bold tracking-tight text-ink-950">Nilai parameter</h2>
            <p class="mt-1 text-sm text-slate-500">Versi terbaru ditampilkan lebih dahulu untuk setiap parameter.</p>
        </div>

        <div class="space-y-6">
            @foreach ($groups as $group => $items)
                <section class="surface-card overflow-hidden">
                    <div class="border-b border-slate-100 px-5 py-3.5 sm:px-6">
                        <h3 class="font-semibold text-slate-900">{{ $group }}</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="table-heading">
                                <tr>
                                    <th scope="col" class="table-cell">Parameter</th>
                                    <th scope="col" class="table-cell text-right">Nilai</th>
                                    <th scope="col" class="table-cell">Berlaku mulai</th>
                                    <th scope="col" class="table-cell">Status</th>
                                    <th scope="col" class="table-cell text-right"><span class="sr-only">Aksi</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($items as $key => $item)
                                    @forelse ($item['versions'] as $i => $version)
                                        <tr class="table-row">
                                            <td class="table-cell {{ $i === 0 ? 'font-semibold text-slate-900' : 'text-slate-500' }}">
                                                {{ $i === 0 ? $item['label'] : 'Riwayat ' . $item['label'] }}
                                            </td>
                                            <td class="table-cell text-right font-medium text-ink-950">{{ $version['value'] }}</td>
                                            <td class="table-cell whitespace-nowrap text-slate-600">{{ $fmt($version['effective_from']) }}</td>
                                            <td class="table-cell">
                                                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass[$version['status']] }}">
                                                    {{ $statusLabel[$version['status']] }}
                                                </span>
                                            </td>
                                            <td class="table-cell text-right">
                                                @if ($version['deletable'])
                                                    <form method="POST" action="{{ route('regulation.destroy', $version['id']) }}"
                                                          onsubmit="return confirm('Hapus versi ini? Gunakan hanya untuk mengoreksi salah input.')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="button-danger">Hapus versi</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td class="table-cell font-semibold text-slate-900">{{ $item['label'] }}</td>
                                            <td colspan="4" class="table-cell whitespace-normal text-amber-800">
                                                <span class="inline-flex items-center gap-2">
                                                    <span class="size-1.5 rounded-full bg-amber-500"></span>
                                                    Belum ada nilai. Payroll tidak dapat dihitung sebelum parameter ini diisi.
                                                </span>
                                            </td>
                                        </tr>
                                    @endforelse
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>
    </section>

    <section class="mt-10" aria-labelledby="ter-heading">
        <div class="mb-4">
            <p class="page-eyebrow">Pajak penghasilan</p>
            <h2 id="ter-heading" class="mt-1 text-xl font-bold tracking-tight text-ink-950">Tabel TER</h2>
            <p class="mt-1 text-sm text-slate-500">Tarif Efektif Rata-rata untuk perhitungan PPh 21 bulanan.</p>
        </div>

        <section class="surface-card overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <h3 class="font-semibold text-slate-900">Versi tabel TER</h3>
                <p class="mt-1 text-sm text-slate-500">Setiap versi memuat rentang tarif untuk kategori A, B, dan C.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="table-heading">
                        <tr>
                            <th scope="col" class="table-cell">Berlaku mulai</th>
                            <th scope="col" class="table-cell text-right">Kategori A</th>
                            <th scope="col" class="table-cell text-right">Kategori B</th>
                            <th scope="col" class="table-cell text-right">Kategori C</th>
                            <th scope="col" class="table-cell">Status</th>
                            <th scope="col" class="table-cell text-right"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($terVersions as $version)
                            <tr class="table-row">
                                <td class="table-cell whitespace-nowrap font-semibold text-slate-900">{{ $fmt($version->effective_from) }}</td>
                                <td class="table-cell text-right text-slate-600">{{ $version->cat_a }} rentang</td>
                                <td class="table-cell text-right text-slate-600">{{ $version->cat_b }} rentang</td>
                                <td class="table-cell text-right text-slate-600">{{ $version->cat_c }} rentang</td>
                                <td class="table-cell">
                                    <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass[$version->status] }}">
                                        {{ $statusLabel[$version->status] }}
                                    </span>
                                </td>
                                <td class="table-cell text-right">
                                    @if ($version->deletable)
                                        <form method="POST" action="{{ route('regulation.ter.destroy', $version->effective_from) }}"
                                              onsubmit="return confirm('Hapus seluruh versi tabel TER ini? Gunakan hanya untuk mengoreksi salah unggah.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="button-danger">Hapus versi</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center">
                                    <p class="font-semibold text-amber-800">Belum ada tabel TER</p>
                                    <p class="mt-1 text-sm text-slate-500">Payroll tidak dapat dihitung sebelum tabel TER tersedia.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="surface-card mt-5 overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <h3 class="font-semibold text-slate-900">Unggah versi tabel TER baru</h3>
                <p class="mt-1 text-sm text-slate-500">Unggah CSV untuk memvalidasi tarif dan melihat perbandingan sebelum menyimpan.</p>
            </div>
            <form method="POST" action="{{ route('regulation.ter.preview') }}" enctype="multipart/form-data" class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                @csrf
                <div>
                    <label for="csv" class="field-label">Berkas CSV</label>
                    <input id="csv" name="csv" type="file" accept=".csv,text/csv,text/plain" required class="form-input file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-800">
                    <p class="mt-2 text-xs text-slate-500">Format CSV, ukuran maksimal 200 KB.</p>
                </div>
                <div>
                    <label for="ter_effective_from" class="field-label">Berlaku mulai</label>
                    <input id="ter_effective_from" name="effective_from" type="date" required min="{{ $earliest->toDateString() }}" class="form-input">
                    <p class="mt-2 text-xs text-slate-500">Pilih tanggal 1 pada bulan mulai berlaku.</p>
                </div>
                <div class="rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-600 sm:col-span-2">
                    <p class="font-semibold text-slate-800">Format berkas</p>
                    <p class="mt-1">
                        Kolom wajib: <code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs text-slate-800">category,min_gross,max_gross,rate_bps</code>.
                        Satu berkas harus memuat <strong>seluruh</strong> rentang kategori A, B, dan C.
                        <code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs text-slate-800">rate_bps</code> = persen × 100 (13% ditulis 1300);
                        <code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs text-slate-800">max_gross</code> dikosongkan pada rentang terakhir.
                        Kolom <code class="rounded bg-white px-1.5 py-0.5 font-mono text-xs text-slate-800">effective_from</code> di berkas diabaikan; tanggal diambil dari formulir.
                        Anda akan melihat pratinjau sebelum menyimpan.
                    </p>
                </div>
                <div class="flex justify-end border-t border-slate-100 pt-4 sm:col-span-2">
                    <button type="submit" class="button-primary">Periksa dan lihat pratinjau</button>
                </div>
            </form>
        </section>
    </section>
@endsection
