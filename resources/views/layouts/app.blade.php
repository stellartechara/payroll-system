<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') · Sistem Penggajian</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-800">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
            <a href="{{ route('dashboard') }}" class="font-semibold text-slate-900">Sistem Penggajian</a>
            <div class="flex items-center gap-4 text-sm">
                <span class="text-slate-600">
                    {{ auth()->user()->name }}
                    <span class="ml-1 rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700">
                        {{ auth()->user()->getRoleNames()->map(fn ($r) => config("modules.role_labels.{$r}", $r))->implode(', ') }}
                    </span>
                </span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded border border-slate-300 px-3 py-1 hover:bg-slate-100">Keluar</button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-8">
        @yield('content')
    </main>
</body>
</html>
