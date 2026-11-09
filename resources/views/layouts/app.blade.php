<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173f3e">
    <title>@yield('title', 'Beranda') · Sistem Penggajian</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-shell min-h-screen">
    @php
        $user = auth()->user();
        $navigation = collect(config('modules.items'))
            ->filter(fn (array $item) => $user->hasAnyRole($item['roles']))
            ->map(fn (array $item, string $slug) => [
                'title' => $item['title'],
                'url' => route($item['route'] ?? "modules.{$slug}"),
                'active' => isset($item['route'])
                    ? request()->routeIs(\Illuminate\Support\Str::beforeLast($item['route'], '.') . '.*')
                    : request()->routeIs("modules.{$slug}"),
            ]);
    @endphp

    <header class="border-b border-slate-200/80 bg-white/95 shadow-sm shadow-slate-900/[0.03] backdrop-blur">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-4 sm:px-6 lg:px-8">
            <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3" aria-label="Sistem Penggajian, beranda">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-800 text-white shadow-sm shadow-brand-900/20" aria-hidden="true">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 19.5h16M6.5 16V9.5h3V16m2.5 0V5.5h3V16m2.5 0v-4h3v4" />
                    </svg>
                </span>
                <span class="min-w-0">
                    <span class="block truncate text-sm font-bold tracking-tight text-ink-950 sm:text-base">Sistem Penggajian</span>
                    <span class="hidden text-xs text-slate-500 sm:block">Human Capital &amp; Payroll</span>
                </span>
            </a>

            <div class="flex items-center gap-3 sm:gap-4">
                <div class="hidden text-right sm:block">
                    <p class="max-w-44 truncate text-sm font-semibold text-slate-800">{{ $user->name }}</p>
                    <p class="text-xs text-slate-500">
                        {{ $user->getRoleNames()->map(fn ($role) => config("modules.role_labels.{$role}", $role))->implode(', ') }}
                    </p>
                </div>
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-50 text-sm font-bold text-brand-800" aria-hidden="true">
                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user->name, 0, 1)) }}
                </span>
                <a href="{{ route('password.edit') }}" class="button-secondary min-h-9 px-3 py-1.5">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 10V7a4.5 4.5 0 0 1 9 0v3m-10.25 0h11.5A1.25 1.25 0 0 1 19 11.25v8.5A1.25 1.25 0 0 1 17.75 21h-11.5A1.25 1.25 0 0 1 5 19.75v-8.5A1.25 1.25 0 0 1 6.25 10z" />
                    </svg>
                    <span class="hidden md:inline">Kata sandi</span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="button-secondary min-h-9 px-3 py-1.5">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 17l5-5-5-5m5 5H3m9-9h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6" />
                        </svg>
                        <span class="hidden sm:inline">Keluar</span>
                    </button>
                </form>
            </div>

            <nav class="order-3 -mx-4 flex w-[calc(100%+2rem)] gap-1 overflow-x-auto border-t border-slate-100 px-4 pt-3 sm:order-none sm:mx-0 sm:w-auto sm:gap-2 sm:overflow-visible sm:border-0 sm:p-0" aria-label="Navigasi utama">
                <a href="{{ route('dashboard') }}"
                   @if (request()->routeIs('dashboard')) aria-current="page" @endif
                   @class([
                       'shrink-0 rounded-lg px-3 py-2 text-sm font-semibold transition',
                       'bg-brand-50 text-brand-800' => request()->routeIs('dashboard'),
                       'text-slate-600 hover:bg-slate-50 hover:text-slate-900' => ! request()->routeIs('dashboard'),
                   ])>
                    Beranda
                </a>
                @foreach ($navigation as $item)
                    <a href="{{ $item['url'] }}"
                       @if ($item['active']) aria-current="page" @endif
                       @class([
                           'shrink-0 rounded-lg px-3 py-2 text-sm font-semibold transition',
                           'bg-brand-50 text-brand-800' => $item['active'],
                           'text-slate-600 hover:bg-slate-50 hover:text-slate-900' => ! $item['active'],
                       ])>
                        {{ $item['title'] }}
                    </a>
                @endforeach
            </nav>
        </div>
    </header>

    <main class="mx-auto min-h-[calc(100vh-6rem)] max-w-7xl px-4 py-7 sm:px-6 sm:py-9 lg:px-8">
        @if (session('status') || session('error'))
            <div class="mb-6 space-y-3">
            @if (session('status'))
                <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">{{ session('status') }}</p>
            @endif
            @if (session('error'))
                <p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800" role="alert">{{ session('error') }}</p>
            @endif
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="border-t border-slate-200/80 bg-white/70">
        <div class="mx-auto flex max-w-7xl flex-col gap-1 px-4 py-4 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <span>Sistem Penggajian</span>
            <span>Informasi penggajian dan karyawan dalam satu tempat.</span>
        </div>
    </footer>
</body>
</html>
