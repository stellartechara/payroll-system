@extends('layouts.app')

@section('title', $title)

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">{{ $title }}</h1>

    <div class="mt-4 max-w-xl rounded-lg border border-amber-300 bg-amber-50 p-6">
        <p class="text-sm text-amber-900">
            Kata sandi sementara untuk <strong>{{ $targetName }}</strong> ({{ $targetEmail }}).
            <strong>Catat dan sampaikan sekarang, kata sandi ini tidak akan ditampilkan lagi.</strong>
            Pengguna wajib menggantinya saat login pertama.
        </p>

        <p class="mt-4 select-all rounded border border-amber-300 bg-white px-4 py-3 text-center font-mono text-lg tracking-wider text-slate-900">{{ $temporaryPassword }}</p>

        <p class="mt-4 text-xs text-amber-900">
            Sampaikan lewat saluran yang aman, jangan lewat chat grup atau email biasa.
            Menyegarkan halaman ini akan mengulang permintaan, jadi gunakan tombol di bawah.
        </p>
    </div>

    <a href="{{ route('users.index') }}" class="mt-4 inline-block rounded border border-slate-300 px-4 py-2 hover:bg-slate-100">Kembali ke daftar pengguna</a>
@endsection
