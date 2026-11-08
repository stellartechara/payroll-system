@extends('layouts.app')

@php $input = 'mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:border-slate-500 focus:outline-none'; @endphp

@section('title', 'Ganti Kata Sandi')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Ganti Kata Sandi</h1>

    @if ($forced)
        <p class="mt-4 max-w-xl rounded bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Anda memakai kata sandi sementara. Ganti dengan kata sandi pribadi sebelum melanjutkan.
        </p>
    @endif

    @if ($errors->any())
        <ul class="mt-4 max-w-xl list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('password.update') }}"
          class="mt-6 max-w-xl space-y-4 rounded-lg border border-slate-200 bg-white p-6">
        @csrf
        @method('PUT')

        <div>
            <label for="current_password" class="block text-sm font-medium text-slate-700">Kata sandi saat ini</label>
            <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="{{ $input }}">
        </div>
        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Kata sandi baru (minimal 12 karakter)</label>
            <input id="password" name="password" type="password" required minlength="12" autocomplete="new-password" class="{{ $input }}">
        </div>
        <div>
            <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Ulangi kata sandi baru</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="{{ $input }}">
        </div>

        <p class="text-xs text-slate-500">Setelah diganti, sesi Anda di perangkat lain akan diakhiri.</p>

        <button type="submit" class="rounded bg-slate-900 px-4 py-2 font-medium text-white hover:bg-slate-700">Simpan</button>
    </form>
@endsection
