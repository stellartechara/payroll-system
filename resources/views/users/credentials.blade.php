@extends('layouts.app')

@section('title', $title)

@section('content')
    <div class="mb-6">
        <p class="page-eyebrow">Akses sistem</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">{{ $title }}</h1>
    </div>

    <section class="relative isolate max-w-2xl overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm shadow-slate-900/5">
        <div class="absolute inset-x-0 top-0 -z-10 h-1 bg-amber-400"></div>
        <div class="p-5 sm:p-7">
            <span class="flex size-11 items-center justify-center rounded-xl bg-amber-50 text-amber-700" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 10V7a4.5 4.5 0 0 1 9 0v3m-10.25 0h11.5A1.25 1.25 0 0 1 19 11.25v8.5A1.25 1.25 0 0 1 17.75 21h-11.5A1.25 1.25 0 0 1 5 19.75v-8.5A1.25 1.25 0 0 1 6.25 10zM12 14v3" />
                </svg>
            </span>
            <p class="mt-4 text-sm leading-6 text-slate-700">
                Kata sandi sementara untuk <strong>{{ $targetName }}</strong> ({{ $targetEmail }}).
                <strong>Catat dan sampaikan sekarang; kata sandi ini tidak akan ditampilkan lagi.</strong>
                Pengguna wajib menggantinya saat login pertama.
            </p>

            <p class="mt-5 select-all break-all rounded-xl border border-slate-200 bg-slate-50 px-4 py-4 text-center font-mono text-lg font-semibold tracking-wider text-ink-950" aria-label="Kata sandi sementara">
                {{ $temporaryPassword }}
            </p>

            <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-xs leading-5 text-amber-900">
                Sampaikan lewat saluran yang aman, jangan lewat chat grup atau email biasa.
                Menyegarkan halaman ini akan mengulang permintaan, jadi gunakan tombol di bawah.
            </p>
        </div>
        <div class="flex justify-end border-t border-slate-100 bg-slate-50/70 px-5 py-4 sm:px-7">
            <a href="{{ route('users.index') }}" class="button-primary">Kembali ke daftar pengguna</a>
        </div>
    </section>
@endsection
