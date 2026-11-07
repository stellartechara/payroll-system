@extends('layouts.app')

@section('title', 'Data Jabatan')

@section('content')
    <section class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Struktur organisasi</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Data Jabatan</h1>
            <p class="mt-2 text-sm text-slate-500">Kelola jabatan dan komponen gaji yang berlaku untuk payroll.</p>
        </div>
        <a href="{{ route('positions.create') }}" class="button-primary self-start sm:self-auto">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
            </svg>
            Tambah jabatan
        </a>
    </section>

    <section class="surface-card mt-7 overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4 sm:px-6">
            <div>
                <h2 class="font-semibold text-slate-900">Daftar jabatan</h2>
                <p class="mt-1 text-sm text-slate-500">{{ number_format($positions->count()) }} jabatan ditampilkan</p>
            </div>
            <span class="flex size-10 items-center justify-center rounded-xl bg-brand-50 text-brand-800" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 20V8l8-4 8 4v12M8 20v-6h8v6M4 10h16" />
                </svg>
            </span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50/80 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="table-cell">Jabatan</th>
                        <th scope="col" class="table-cell text-right">Gaji pokok</th>
                        <th scope="col" class="table-cell text-right">Tunjangan tetap</th>
                        <th scope="col" class="table-cell text-right">Karyawan</th>
                        <th scope="col" class="table-cell text-right"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($positions as $position)
                        <tr class="table-row">
                            <td class="table-cell font-semibold text-slate-900">{{ $position->name }}</td>
                            <td class="table-cell text-right tabular-nums text-slate-700">Rp {{ number_format($position->base_salary, 0, ',', '.') }}</td>
                            <td class="table-cell text-right tabular-nums text-slate-700">Rp {{ number_format($position->fixed_allowance, 0, ',', '.') }}</td>
                            <td class="table-cell text-right">
                                <span class="inline-flex min-w-8 justify-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{ $position->employees_count }}</span>
                            </td>
                            <td class="table-cell">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('positions.edit', $position) }}" class="button-secondary min-h-9 px-3 py-1.5">Ubah</a>
                                    <form method="POST" action="{{ route('positions.destroy', $position) }}"
                                          onsubmit="return confirm('Hapus jabatan {{ e($position->name) }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="button-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-14 text-center">
                                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-500" aria-hidden="true">
                                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 20V8l8-4 8 4v12M8 20v-6h8v6M4 10h16" />
                                    </svg>
                                </span>
                                <p class="mt-4 font-semibold text-slate-900">Belum ada data jabatan</p>
                                <p class="mt-1 text-sm text-slate-500">Tambahkan jabatan beserta komponen gaji untuk mulai mengelola struktur organisasi.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
