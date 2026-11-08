@extends('layouts.app')

@php $field = 'mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none'; @endphp

@section('title', 'Audit Log')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Audit Log</h1>
    <p class="mt-1 text-sm text-slate-600">
        Catatan perubahan data dan aktivitas sensitif. Hanya dapat dibaca, tidak dapat diubah atau dihapus.
        NIK, NPWP, dan nomor rekening tidak pernah dicatat, hanya penanda bahwa kolom tersebut berubah (***).
    </p>

    @if ($filterErrors)
        <ul class="mt-4 list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach ($filterErrors as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="GET" action="{{ route('audit-log.index') }}"
          class="mt-4 grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3">
        <div>
            <label for="from" class="block text-sm font-medium text-slate-700">Dari tanggal</label>
            <input id="from" name="from" type="date" value="{{ request('from') }}" class="{{ $field }}">
        </div>
        <div>
            <label for="to" class="block text-sm font-medium text-slate-700">Sampai tanggal</label>
            <input id="to" name="to" type="date" value="{{ request('to') }}" class="{{ $field }}">
        </div>
        <div>
            <label for="user_id" class="block text-sm font-medium text-slate-700">Pengguna</label>
            <select id="user_id" name="user_id" class="{{ $field }}">
                <option value="">Semua</option>
                @foreach ($users as $id => $name)
                    <option value="{{ $id }}" @selected((string) request('user_id') === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="action" class="block text-sm font-medium text-slate-700">Aksi</label>
            <select id="action" name="action" class="{{ $field }}">
                <option value="">Semua</option>
                @foreach ($actions as $action)
                    <option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="entity" class="block text-sm font-medium text-slate-700">Objek</label>
            <select id="entity" name="entity" class="{{ $field }}">
                <option value="">Semua</option>
                @foreach ($entities as $entity)
                    <option value="{{ $entity }}" @selected(request('entity') === $entity)>{{ $entity }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="entity_id" class="block text-sm font-medium text-slate-700">ID objek</label>
            <input id="entity_id" name="entity_id" type="text" maxlength="64" value="{{ request('entity_id') }}" class="{{ $field }}">
        </div>
        <div class="flex gap-3 sm:col-span-2 lg:col-span-3">
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Terapkan</button>
            <a href="{{ route('audit-log.index') }}" class="rounded border border-slate-300 px-4 py-2 text-sm hover:bg-slate-100">Reset</a>
        </div>
    </form>

    <p class="mt-4 text-sm text-slate-600">{{ number_format($logs->total(), 0, ',', '.') }} catatan ditemukan.</p>

    <div class="mt-2 overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-4 py-2">Waktu</th>
                    <th class="px-4 py-2">Pengguna</th>
                    <th class="px-4 py-2">Aksi</th>
                    <th class="px-4 py-2">Objek</th>
                    <th class="px-4 py-2">IP</th>
                    <th class="px-4 py-2">Perubahan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 align-top">
                @forelse ($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-2">{{ \Illuminate\Support\Carbon::parse($log->created_at)->format('d/m/Y H:i:s') }}</td>
                        <td class="px-4 py-2">{{ $log->user_name ?? 'Tidak dikenal / sistem' }}</td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $log->action }}</td>
                        <td class="px-4 py-2">{{ $log->entity }}@if ($log->entity_id !== null) <span class="text-slate-500">#{{ $log->entity_id }}</span>@endif</td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $log->ip ?? '-' }}</td>
                        <td class="px-4 py-2">
                            @if ($log->changes)
                                <details>
                                    <summary class="cursor-pointer text-slate-700 underline">{{ count($log->changes) }} kolom</summary>
                                    <table class="mt-2 text-xs">
                                        <thead class="text-slate-500">
                                            <tr><th class="pr-3 text-left">Kolom</th><th class="pr-3 text-left">Lama</th><th class="text-left">Baru</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($log->changes as [$column, $before, $after])
                                                <tr>
                                                    <td class="pr-3 font-mono">{{ $column }}</td>
                                                    <td class="pr-3 text-red-700">{{ $before !== '' ? $before : '-' }}</td>
                                                    <td class="text-green-700">{{ $after !== '' ? $after : '-' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </details>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">Tidak ada catatan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $logs->links() }}</div>
@endsection
