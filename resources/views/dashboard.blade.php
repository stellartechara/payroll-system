@extends('layouts.app')

@section('title', 'Beranda')

@section('content')
    <section class="relative isolate overflow-hidden rounded-3xl bg-ink-950 px-6 py-7 text-white shadow-lg shadow-slate-900/10 sm:px-8 sm:py-9">
        <div class="absolute -right-10 -top-32 -z-10 size-80 rounded-full border border-white/10"></div>
        <div class="absolute -right-2 -top-24 -z-10 size-64 rounded-full border border-white/10"></div>
        <div class="absolute -bottom-24 right-1/4 -z-10 size-64 rounded-full bg-brand-700/30 blur-3xl"></div>

        <p class="text-sm font-medium text-teal-200">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</p>
        <h1 class="mt-3 text-2xl font-semibold tracking-tight sm:text-3xl">
            Selamat datang, {{ auth()->user()->name }}
        </h1>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300 sm:text-base">
            Akses alat kerja dan informasi pengelolaan karyawan sesuai dengan peran akun Anda.
        </p>
    </section>

    <section class="mt-9" aria-labelledby="module-heading">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Ruang kerja</p>
                <h2 id="module-heading" class="mt-1 text-xl font-bold tracking-tight text-ink-950">Modul yang tersedia</h2>
            </div>
            <p class="text-sm text-slate-500">{{ $menu->count() }} modul</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($menu as $item)
                <a href="{{ $item['url'] }}" class="surface-card group flex min-h-40 flex-col justify-between p-5 transition duration-200 hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-md hover:shadow-brand-900/5">
                    <span class="flex items-start justify-between gap-3">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-brand-50 text-brand-800 transition group-hover:bg-brand-100" aria-hidden="true">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18.5zm0 4h16M9 4v5.5m6-5.5v5.5" />
                            </svg>
                        </span>
                        <span class="rounded-full bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-500">Buka modul</span>
                    </span>
                    <span class="mt-6 flex items-center justify-between gap-4">
                        <span class="text-base font-semibold text-slate-900">{{ $item['title'] }}</span>
                        <svg class="size-5 shrink-0 text-slate-400 transition group-hover:translate-x-1 group-hover:text-brand-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6" />
                        </svg>
                    </span>
                </a>
            @empty
                <div class="surface-card col-span-full px-6 py-10 text-center">
                    <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-amber-50 text-amber-700" aria-hidden="true">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13.1a2 2 0 0 0-3.4 0z" />
                        </svg>
                    </span>
                    <h2 class="mt-4 font-semibold text-slate-900">Belum ada modul yang tersedia</h2>
                    <p class="mt-1 text-sm text-slate-500">Akun Anda belum memiliki peran. Hubungi administrator untuk mendapatkan akses.</p>
                </div>
            @endforelse
        </div>
    </section>
@endsection
