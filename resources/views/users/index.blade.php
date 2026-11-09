@extends('layouts.app')

@section('title', 'Manajemen Pengguna')

@section('content')
    <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="page-eyebrow">Akses sistem</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Manajemen pengguna</h1>
            <p class="mt-2 text-sm text-slate-500">Atur akun, peran, dan keterkaitan pengguna dengan data karyawan.</p>
        </div>
        <a href="{{ route('users.create') }}" class="button-primary self-start sm:self-auto">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
            </svg>
            Tambah pengguna
        </a>
    </div>

    <section class="surface-card mt-7 overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h2 class="font-semibold text-slate-900">Daftar akun</h2>
            <p class="mt-1 text-sm text-slate-500">{{ number_format($users->count()) }} pengguna ditampilkan.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="table-heading">
                    <tr>
                        <th scope="col" class="table-cell">Pengguna</th>
                        <th scope="col" class="table-cell">Peran</th>
                        <th scope="col" class="table-cell">Karyawan tertaut</th>
                        <th scope="col" class="table-cell">Status</th>
                        <th scope="col" class="table-cell text-right"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $user)
                        @php
                            $self = $user->id === auth()->id();
                            $employee = $employees->get($user->employee_id);
                        @endphp
                        <tr class="table-row">
                            <td class="table-cell">
                                <span class="block font-semibold text-slate-900">{{ $user->name }}@if ($self) <span class="font-normal text-slate-500">(Anda)</span>@endif</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ $user->email }}</span>
                            </td>
                            <td class="table-cell text-slate-700">
                                {{ $user->roles->map(fn ($role) => config("modules.role_labels.{$role->name}", $role->name))->implode(', ') ?: '-' }}
                            </td>
                            <td class="table-cell text-slate-600">
                                @if ($employee)
                                    <span class="block font-medium text-slate-700">{{ $employee->name }}</span>
                                    <span class="mt-1 block text-xs text-slate-500">{{ $employee->employee_number }}</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="table-cell">
                                <div class="flex flex-wrap gap-1.5">
                                    @if ($user->is_active)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                            <span class="size-1.5 rounded-full bg-emerald-500"></span>Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                                            <span class="size-1.5 rounded-full bg-slate-400"></span>Nonaktif
                                        </span>
                                    @endif
                                    @if ($user->must_change_password)
                                        <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">Sandi sementara</span>
                                    @endif
                                </div>
                            </td>
                            <td class="table-cell">
                                <div class="flex flex-wrap justify-end gap-1">
                                    <a href="{{ route('users.edit', $user) }}" class="button-secondary min-h-9 px-3 py-1.5">Ubah</a>
                                    @unless ($self)
                                        <form method="POST" action="{{ route('users.status', $user) }}"
                                              onsubmit="return confirm('{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }} akun {{ e($user->name) }}?')">
                                            @csrf
                                            <input type="hidden" name="active" value="{{ $user->is_active ? 0 : 1 }}">
                                            <button type="submit" class="{{ $user->is_active ? 'button-danger' : 'button-secondary min-h-9 px-3 py-1.5 text-emerald-700' }}">
                                                {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('users.reset-password', $user) }}"
                                              onsubmit="return confirm('Reset kata sandi {{ e($user->name) }}? Semua sesinya akan diakhiri.')">
                                            @csrf
                                            <button type="submit" class="button-secondary min-h-9 px-3 py-1.5">Reset sandi</button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-14 text-center text-sm text-slate-500">Belum ada akun pengguna.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
