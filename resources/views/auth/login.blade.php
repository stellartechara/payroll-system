<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173f3e">
    <title>Masuk · Sistem Penggajian</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-shell flex min-h-screen items-center justify-center px-4 py-10 sm:px-6">
    <main class="grid w-full max-w-5xl overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-2xl shadow-slate-900/10 lg:grid-cols-[1.05fr_0.95fr]">
        <section class="relative isolate flex min-h-64 flex-col justify-between overflow-hidden bg-ink-950 px-7 py-8 text-white sm:px-10 sm:py-10 lg:min-h-[590px] lg:px-12 lg:py-12">
            <div class="absolute -right-20 -top-20 -z-10 size-72 rounded-full border border-white/10"></div>
            <div class="absolute -right-9 -top-9 -z-10 size-52 rounded-full border border-white/10"></div>
            <div class="absolute -bottom-28 -left-20 -z-10 size-72 rounded-full bg-brand-700/30 blur-3xl"></div>

            <a href="{{ route('login') }}" class="flex items-center gap-3" aria-label="Sistem Penggajian">
                <span class="flex size-11 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/15" aria-hidden="true">
                    <svg class="size-6 text-teal-200" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 19.5h16M6.5 16V9.5h3V16m2.5 0V5.5h3V16m2.5 0v-4h3v4" />
                    </svg>
                </span>
                <span>
                    <span class="block text-sm font-bold tracking-tight">Sistem Penggajian</span>
                    <span class="block text-xs text-slate-300">Human Capital &amp; Payroll</span>
                </span>
            </a>

            <div class="mt-10 max-w-md lg:mt-0">
                <p class="mb-4 inline-flex items-center gap-2 rounded-full border border-teal-200/20 bg-teal-200/10 px-3 py-1.5 text-xs font-semibold tracking-wide text-teal-100">
                    <span class="size-1.5 rounded-full bg-teal-300"></span>
                    PORTAL INTERNAL
                </p>
                <h2 class="text-3xl font-semibold leading-tight tracking-tight sm:text-4xl">Pengelolaan tim, lebih tertata.</h2>
                <p class="mt-4 max-w-sm text-sm leading-6 text-slate-300 sm:text-base">
                    Akses informasi karyawan dan proses penggajian sesuai peran Anda dalam satu portal.
                </p>
            </div>

            <p class="mt-10 text-xs text-slate-400 lg:mt-0">Akses aman untuk kebutuhan operasional perusahaan.</p>
        </section>

        <section class="flex items-center px-7 py-9 sm:px-10 sm:py-12 lg:px-12">
            <div class="mx-auto w-full max-w-sm">
                <p class="text-sm font-semibold text-brand-700">Selamat datang kembali</p>
                <h1 class="mt-2 text-2xl font-bold tracking-tight text-ink-950">Masuk ke akun Anda</h1>
                <p class="mt-2 text-sm leading-6 text-slate-500">Gunakan email kerja dan kata sandi untuk melanjutkan.</p>

                @if (session('status'))
                    <p class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>
                @endif

                <form method="POST" action="{{ route('login') }}" class="mt-7 space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="field-label">Email</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                               autocomplete="username" placeholder="nama@perusahaan.co.id"
                               @class(['form-input', 'border-red-300 focus:border-red-500 focus:ring-red-100' => $errors->has('email')])>
                        @error('email')
                            <p class="mt-1.5 text-sm text-red-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="field-label">Kata sandi</label>
                        <input id="password" name="password" type="password" required
                               autocomplete="current-password" placeholder="Masukkan kata sandi"
                               @class(['form-input', 'border-red-300 focus:border-red-500 focus:ring-red-100' => $errors->has('password')])>
                        @error('password')
                            <p class="mt-1.5 text-sm text-red-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="button-primary w-full">
                        Masuk ke portal
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6" />
                        </svg>
                    </button>
                </form>
                <p class="mt-8 border-t border-slate-100 pt-5 text-xs leading-5 text-slate-500">
                    Mengalami kendala masuk? Hubungi administrator perusahaan Anda.
                </p>
            </div>
        </section>
    </div>
</body>
</html>
