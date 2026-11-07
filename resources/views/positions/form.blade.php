@extends('layouts.app')

@php
    $isEdit = $position->exists;
@endphp

@section('title', $isEdit ? 'Ubah Jabatan' : 'Tambah Jabatan')

@section('content')
    <div class="mb-6">
        <a href="{{ route('positions.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6M9 12h11" />
            </svg>
            Kembali ke data jabatan
        </a>
        <p class="mt-5 text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Struktur organisasi</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">{{ $isEdit ? 'Ubah jabatan' : 'Tambah jabatan' }}</h1>
        <p class="mt-2 text-sm text-slate-500">Atur informasi jabatan dan komponen gaji yang digunakan untuk payroll.</p>
    </div>

    @if ($errors->any())
        <ul class="mb-5 space-y-1 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ $isEdit ? route('positions.update', $position) : route('positions.store') }}"
          class="surface-card max-w-2xl divide-y divide-slate-100">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <section class="space-y-5 p-5 sm:p-7">
            <div>
                <label for="name" class="field-label">Nama jabatan</label>
                <input id="name" name="name" type="text" value="{{ old('name', $position->name) }}" required
                       class="form-input" placeholder="Contoh: Staf Keuangan">
            </div>

            <div>
                <label for="base_salary" class="field-label">Gaji pokok <span class="font-normal text-slate-400">(Rp)</span></label>
                <div class="relative">
                    <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-medium text-slate-500">Rp</span>
                    <input id="base_salary" name="base_salary" type="number" min="0" step="1"
                           value="{{ old('base_salary', $position->base_salary) }}" required
                           class="form-input pl-10 tabular-nums" placeholder="0">
                </div>
            </div>

            <div>
                <label for="fixed_allowance" class="field-label">Tunjangan tetap <span class="font-normal text-slate-400">(Rp)</span></label>
                <div class="relative">
                    <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-medium text-slate-500">Rp</span>
                    <input id="fixed_allowance" name="fixed_allowance" type="number" min="0" step="1"
                           value="{{ old('fixed_allowance', $position->fixed_allowance ?? 0) }}" required
                           class="form-input pl-10 tabular-nums" placeholder="0">
                </div>
            </div>

            @if ($isEdit)
                <p class="rounded-lg bg-brand-50 px-4 py-3 text-sm leading-6 text-brand-800">
                    Perubahan berlaku pada perhitungan payroll berikutnya. Periode yang sudah Approved tidak berubah.
                </p>
            @endif
        </section>

        <div class="flex flex-col-reverse gap-3 bg-slate-50/70 px-5 py-4 sm:flex-row sm:justify-end sm:px-7">
            <a href="{{ route('positions.index') }}" class="button-secondary">Batal</a>
            <button type="submit" class="button-primary">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5 9.5 17 19 7.5" />
                </svg>
                {{ $isEdit ? 'Simpan perubahan' : 'Simpan jabatan' }}
            </button>
        </div>
    </form>
@endsection
