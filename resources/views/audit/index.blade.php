@extends('layouts.app')

@section('title', 'Audit Log')

@section('content')
    <div>
        <p class="page-eyebrow">Keamanan &amp; kepatuhan</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Audit log</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">
            Catatan perubahan data dan aktivitas sensitif. Log hanya dapat dibaca, tidak dapat diubah atau dihapus.
            NIK, NPWP, dan nomor rekening tidak pernah dicatat, hanya penanda bahwa kolom tersebut berubah (***).
        </p>
    </div>

    @if ($filterErrors)
        <ul class="notice-error mt-5 space-y-1" role="alert">
            @foreach ($filterErrors as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="GET" action="{{ route('audit-log.index') }}" class="surface-card mt-6 p-4 sm:p-5">
        <div class="mb-4">
            <h2 class="font-semibold text-slate-900">Filter aktivitas</h2>
            <p class="mt-1 text-sm text-slate-500">Persempit catatan berdasarkan waktu, pengguna, atau objek.</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label for="from" class="field-label">Dari tanggal</label>
                <input id="from" name="from" type="date" value="{{ request('from') }}" class="form-input">
            </div>
            <div>
                <label for="to" class="field-label">Sampai tanggal</label>
                <input id="to" name="to" type="date" value="{{ request('to') }}" class="form-input">
            </div>
            <div>
                <label for="user_id" class="field-label">Pengguna</label>
                <select id="user_id" name="user_id" class="form-input">
                    <option value="">Semua pengguna</option>
                    @foreach ($users as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('user_id') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="action" class="field-label">Aksi</label>
                <select id="action" name="action" class="form-input">
                    <option value="">Semua aksi</option>
                    @foreach ($actions as $action)
                        <option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="entity" class="field-label">Objek</label>
                <select id="entity" name="entity" class="form-input">
                    <option value="">Semua objek</option>
                    @foreach ($entities as $entity)
                        <option value="{{ $entity }}" @selected(request('entity') === $entity)>{{ $entity }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="entity_id" class="field-label">ID objek</label>
                <input id="entity_id" name="entity_id" type="text" maxlength="64" value="{{ request('entity_id') }}" class="form-input">
            </div>
        </div>
        <div class="mt-5 flex flex-col-reverse gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:justify-end">
            <a href="{{ route('audit-log.index') }}" class="button-secondary">Reset filter</a>
            <button type="submit" class="button-primary">Terapkan filter</button>
        </div>
    </form>

    <section class="surface-card mt-6 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4 sm:px-6">
            <div>
                <h2 class="font-semibold text-slate-900">Riwayat aktivitas</h2>
                <p class="mt-1 text-sm text-slate-500">{{ number_format($logs->total(), 0, ',', '.') }} catatan ditemukan.</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="table-heading">
                    <tr>
                        <th scope="col" class="table-cell">Waktu</th>
                        <th scope="col" class="table-cell">Pengguna</th>
                        <th scope="col" class="table-cell">Aksi</th>
                        <th scope="col" class="table-cell">Objek</th>
                        <th scope="col" class="table-cell">IP</th>
                        <th scope="col" class="table-cell">Perubahan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr class="table-row align-top">
                            <td class="table-cell whitespace-nowrap text-slate-600">{{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d/m/Y H:i:s') }}</td>
                            <td class="table-cell text-slate-700">{{ $log->user_name ?? 'Tidak dikenal / sistem' }}</td>
                            <td class="table-cell"><span class="rounded-md bg-slate-100 px-2 py-1 font-mono text-xs text-slate-700">{{ $log->action }}</span></td>
                            <td class="table-cell text-slate-700">{{ $log->entity }}@if ($log->entity_id !== null) <span class="text-slate-500">#{{ $log->entity_id }}</span>@endif</td>
                            <td class="table-cell font-mono text-xs text-slate-500">{{ $log->ip ?? '-' }}</td>
                            <td class="table-cell">
                                @if ($log->changes)
                                    <details class="min-w-32">
                                        <summary class="cursor-pointer font-medium text-brand-700 hover:text-brand-900">{{ count($log->changes) }} kolom berubah</summary>
                                        <div class="mt-3 overflow-x-auto rounded-lg border border-slate-100 bg-slate-50 p-3">
                                            <table class="min-w-full text-xs">
                                                <thead class="text-slate-500">
                                                    <tr><th class="pr-3 pb-2 text-left">Kolom</th><th class="pr-3 pb-2 text-left">Lama</th><th class="pb-2 text-left">Baru</th></tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-200">
                                                    @foreach ($log->changes as [$column, $before, $after])
                                                        <tr>
                                                            <td class="whitespace-nowrap py-1.5 pr-3 font-mono">{{ $column }}</td>
                                                            <td class="max-w-40 break-all py-1.5 pr-3 text-red-700">{{ $before !== '' ? $before : '-' }}</td>
                                                            <td class="max-w-40 break-all py-1.5 text-emerald-700">{{ $after !== '' ? $after : '-' }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </details>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-14 text-center">
                                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-500" aria-hidden="true">
                                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 2.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z" />
                                    </svg>
                                </span>
                                <p class="mt-4 font-semibold text-slate-900">Tidak ada catatan aktivitas</p>
                                <p class="mt-1 text-sm text-slate-500">Coba sesuaikan filter untuk melihat aktivitas lainnya.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())
            <div class="border-t border-slate-100 px-4 py-4 sm:px-5">{{ $logs->links() }}</div>
        @endif
    </section>
@endsection
