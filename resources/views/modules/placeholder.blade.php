@extends('layouts.app')

@section('title', $title)

@section('content')
    <div class="mb-6">
        <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6M9 12h11" />
            </svg>
            Kembali ke beranda
        </a>
    </div>

    <section class="surface-card relative isolate mx-auto max-w-3xl overflow-hidden px-6 py-12 text-center sm:px-12 sm:py-16">
        <div class="absolute -right-20 -top-24 -z-10 size-64 rounded-full bg-brand-50"></div>
        <span class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-800" aria-hidden="true">
            <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18.5zm0 4h16M9 4v5.5m6-5.5v5.5" />
            </svg>
        </span>
        <p class="mt-5 text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Modul berikutnya</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">{{ $title }}</h1>
        <p class="mx-auto mt-3 max-w-lg text-sm leading-6 text-slate-500">
            Modul ini sedang disiapkan. Saat tersedia, Anda dapat mengakses proses dan informasi terkait dari halaman ini.
        </p>
        <a href="{{ route('dashboard') }}" class="button-primary mt-7">Kembali ke beranda</a>
    </section>
@endsection
