@extends('layouts.app')

@section('title', 'Ganti Kata Sandi')

@section('content')
    <div class="mb-6">
        <p class="page-eyebrow">Keamanan akun</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Ganti kata sandi</h1>
        <p class="mt-2 text-sm text-slate-500">Gunakan kata sandi yang kuat untuk menjaga keamanan akun Anda.</p>
    </div>

    @if ($forced)
        <p class="notice-warning mb-5 max-w-2xl" role="status">
            Anda memakai kata sandi sementara. Ganti dengan kata sandi pribadi sebelum melanjutkan.
        </p>
    @endif

    @if ($errors->any())
        <ul class="notice-error mb-5 max-w-2xl space-y-1" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('password.update') }}"
          class="surface-card max-w-2xl divide-y divide-slate-100">
        @csrf
        @method('PUT')

        <section class="space-y-5 p-5 sm:p-7" aria-label="Formulir kata sandi">
            <div>
                <label for="current_password" class="field-label">Kata sandi saat ini</label>
                <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="form-input">
            </div>
            <div>
                <label for="password" class="field-label">Kata sandi baru <span class="font-normal text-slate-400">(minimal 12 karakter)</span></label>
                <input id="password" name="password" type="password" required minlength="12" autocomplete="new-password" class="form-input">
            </div>
            <div>
                <label for="password_confirmation" class="field-label">Ulangi kata sandi baru</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="form-input">
            </div>
            <p class="rounded-lg bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-600">Setelah diganti, sesi Anda di perangkat lain akan diakhiri.</p>
        </section>

        <div class="flex flex-col-reverse gap-3 bg-slate-50/70 px-5 py-4 sm:flex-row sm:justify-end sm:px-7">
            <a href="{{ route('dashboard') }}" class="button-secondary">Batal</a>
            <button type="submit" class="button-primary">Simpan kata sandi</button>
        </div>
    </form>
@endsection
