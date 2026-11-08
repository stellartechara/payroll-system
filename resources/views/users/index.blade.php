@extends('layouts.app')

@section('title', 'Manajemen Pengguna')

@section('content')
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-semibold text-slate-900">Manajemen Pengguna</h1>
        <a href="{{ route('users.create') }}"
           class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">Tambah pengguna</a>
    </div>

    <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600">
                <tr>
                    <th class="px-4 py-2">Nama</th>
                    <th class="px-4 py-2">Email</th>
                    <th class="px-4 py-2">Peran</th>
                    <th class="px-4 py-2">Karyawan tertaut</th>
                    <th class="px-4 py-2">Status</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 align-top">
                @foreach ($users as $user)
                    @php
                        $self = $user->id === auth()->id();
                        $employee = $employees->get($user->employee_id);
                    @endphp
                    <tr>
                        <td class="px-4 py-2 font-medium text-slate-900">
                            {{ $user->name }}@if ($self) <span class="text-xs text-slate-500">(Anda)</span>@endif
                        </td>
                        <td class="px-4 py-2">{{ $user->email }}</td>
                        <td class="px-4 py-2">
                            {{ $user->roles->map(fn ($r) => config("modules.role_labels.{$r->name}", $r->name))->implode(', ') ?: '-' }}
                        </td>
                        <td class="px-4 py-2">{{ $employee ? $employee->employee_number . ' - ' . $employee->name : '-' }}</td>
                        <td class="px-4 py-2">
                            @if ($user->is_active)
                                <span class="rounded bg-green-50 px-2 py-0.5 text-xs text-green-800">Aktif</span>
                            @else
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600">Nonaktif</span>
                            @endif
                            @if ($user->must_change_password)
                                <span class="ml-1 rounded bg-amber-50 px-2 py-0.5 text-xs text-amber-800">Sandi sementara</span>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            <div class="flex flex-wrap justify-end gap-3">
                                <a href="{{ route('users.edit', $user) }}" class="text-slate-700 underline">Ubah</a>

                                @unless ($self)
                                    <form method="POST" action="{{ route('users.status', $user) }}"
                                          onsubmit="return confirm('{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ e($user->name) }}?')">
                                        @csrf
                                        <input type="hidden" name="active" value="{{ $user->is_active ? 0 : 1 }}">
                                        <button type="submit" class="{{ $user->is_active ? 'text-red-700' : 'text-green-700' }} underline">
                                            {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('users.reset-password', $user) }}"
                                          onsubmit="return confirm('Reset kata sandi {{ e($user->name) }}? Semua sesinya akan diakhiri.')">
                                        @csrf
                                        <button type="submit" class="text-slate-700 underline">Reset sandi</button>
                                    </form>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
