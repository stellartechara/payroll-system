@extends('layouts.app')

@php
    $fmt = fn ($date) => \Illuminate\Support\Carbon::parse($date)->format('d/m/Y');
    $pct = fn ($bps) => rtrim(rtrim(number_format($bps / 100, 2, ',', '.'), '0'), ',') . '%';
    $byCategory = collect($preview['rows'])->groupBy('category');
@endphp

@section('title', 'Pratinjau Tabel TER')

@section('content')
    <div class="mb-6">
        <a href="{{ route('regulation.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6M9 12h11" />
            </svg>
            Parameter regulasi
        </a>
        <p class="page-eyebrow mt-5">Pemeriksaan tarif pajak</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Pratinjau tabel TER</h1>
        <p class="mt-2 text-sm text-slate-500">Tinjau hasil validasi dan perubahan tarif sebelum menyimpan versi baru.</p>
    </div>

    <section class="surface-card mb-5 grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Berkas yang diperiksa</p>
            <p class="mt-1 break-all font-medium text-slate-900">{{ $preview['filename'] }}</p>
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tanggal mulai berlaku</p>
            <p class="mt-1 font-semibold text-ink-950">{{ $fmt($preview['date']) }}</p>
        </div>
    </section>

    @if (! $preview['valid'])
        <section class="rounded-2xl border border-red-200 bg-white p-5 shadow-sm sm:p-6" role="alert">
            <div class="flex items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700" aria-hidden="true">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13.1a2 2 0 0 0-3.4 0z" />
                    </svg>
                </span>
                <div>
                    <h2 class="font-semibold text-red-900">Berkas ditolak</h2>
                    <p class="mt-1 text-sm text-red-800">Perbaiki masalah berikut pada berkas CSV, lalu unggah ulang.</p>
                </div>
            </div>
            <ul class="mt-4 space-y-2 border-t border-red-100 pt-4 text-sm text-red-800">
                @foreach ($preview['errors'] as $message)
                    <li class="flex gap-2">
                        <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-red-500"></span>
                        <span>{{ $message }}</span>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('regulation.index') }}" class="button-secondary mt-5">Kembali dan unggah ulang</a>
        </section>
    @else
        @if ($errors->any())
            <ul class="notice-error mb-5 space-y-1" role="alert">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        @foreach ($preview['warnings'] as $warning)
            <p class="notice-warning mb-4">{{ $warning }}</p>
        @endforeach

        <section class="surface-card overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <p class="page-eyebrow">Ringkasan perubahan</p>
                <h2 class="mt-1 font-semibold text-slate-900">Hasil pemeriksaan tabel</h2>
            </div>
            <div class="grid gap-4 p-5 sm:grid-cols-3 sm:p-6">
                @foreach (['A', 'B', 'C'] as $category)
                    <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Kategori {{ $category }}</p>
                        <p class="mt-1 text-xl font-bold text-ink-950">{{ $byCategory->get($category, collect())->count() }}</p>
                        <p class="text-sm text-slate-500">rentang tarif</p>
                    </div>
                @endforeach
            </div>

            <div class="border-t border-slate-100 px-5 py-4 sm:px-6">
                @if ($preview['diff']['previous'] === null)
                    <p class="text-sm leading-6 text-slate-600">Tidak ada versi sebelumnya sebagai pembanding.</p>
                @elseif ($preview['diff']['identical'])
                    <p class="notice-warning">Isinya sama persis dengan versi {{ $fmt($preview['diff']['previous']) }}. Pastikan penambahan versi ini memang diperlukan.</p>
                @else
                    <p class="text-sm leading-6 text-slate-600">
                        Dibandingkan versi {{ $fmt($preview['diff']['previous']) }}:
                        <strong class="text-slate-800">{{ $preview['diff']['changed'] }} baris tarif berubah</strong>,
                        {{ $preview['diff']['added'] }} baris baru, {{ $preview['diff']['removed'] }} baris dihapus.
                    </p>
                @endif
            </div>
        </section>

        <section class="mt-6" aria-labelledby="rates-heading">
            <div class="mb-3">
                <p class="page-eyebrow">Rincian tarif</p>
                <h2 id="rates-heading" class="mt-1 text-xl font-bold tracking-tight text-ink-950">Rentang per kategori</h2>
            </div>

            <div class="space-y-3">
                @foreach (['A', 'B', 'C'] as $category)
                    @php $categoryRows = $byCategory->get($category, collect())->sortBy('min'); @endphp
                    <details class="surface-card group overflow-hidden">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 [&::-webkit-details-marker]:hidden">
                            <span>
                                <span class="block font-semibold text-slate-900">Kategori {{ $category }}</span>
                                <span class="mt-1 block text-sm text-slate-500">{{ $categoryRows->count() }} rentang tarif</span>
                            </span>
                            <svg class="size-5 shrink-0 text-slate-400 transition group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                            </svg>
                        </summary>
                        <div class="overflow-x-auto border-t border-slate-100">
                            <table class="min-w-full text-left text-sm">
                                <thead class="table-heading">
                                    <tr>
                                        <th scope="col" class="table-cell">Dari (Rp)</th>
                                        <th scope="col" class="table-cell">Sampai (Rp)</th>
                                        <th scope="col" class="table-cell text-right">Tarif</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($categoryRows as $row)
                                        <tr class="table-row">
                                            <td class="table-cell text-slate-700">{{ number_format($row['min'], 0, ',', '.') }}</td>
                                            <td class="table-cell text-slate-700">{{ $row['max'] === null ? 'Tanpa batas' : number_format($row['max'], 0, ',', '.') }}</td>
                                            <td class="table-cell text-right font-semibold text-ink-950">{{ $pct($row['rate_bps']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            </div>
        </section>

        <section class="surface-card mt-6 overflow-hidden border-amber-200">
            <div class="flex gap-3 border-b border-amber-100 bg-amber-50/70 px-5 py-4 sm:px-6">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white text-amber-700" aria-hidden="true">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13.1a2 2 0 0 0-3.4 0z" />
                    </svg>
                </span>
                <div>
                    <h2 class="font-semibold text-amber-950">Konfirmasi sebelum menyimpan</h2>
                    <p class="mt-1 text-sm leading-6 text-amber-900">Periksa tarif dengan lampiran resmi. Versi ini memengaruhi perhitungan PPh 21 mulai {{ $fmt($preview['date']) }}.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('regulation.ter.store') }}" class="p-5 sm:p-6">
                @csrf
                <label class="flex items-start gap-3 text-sm leading-6 text-slate-700">
                    <input type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) class="mt-1 size-4 shrink-0 rounded border-slate-300 text-brand-700 focus:ring-brand-600">
                    <span>Saya sudah mencocokkan pratinjau ini dengan lampiran resmi peraturan dan yakin isinya benar.</span>
                </label>
                <div class="mt-5 flex flex-col-reverse gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:justify-end">
                    <a href="{{ route('regulation.index') }}" class="button-secondary">Batal</a>
                    <button type="submit" class="button-primary">Simpan versi tabel TER</button>
                </div>
            </form>
        </section>
    @endif
@endsection
