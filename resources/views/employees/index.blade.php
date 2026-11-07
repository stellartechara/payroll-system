@extends('layouts.app')

@section('title', 'Data Karyawan')

@section('content')
    <section class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Data perusahaan</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">Data Karyawan</h1>
            <p class="mt-2 text-sm text-slate-500">{{ number_format($employees->total()) }} karyawan terdaftar</p>
        </div>
        <a href="{{ route('employees.create') }}" class="button-primary self-start sm:self-auto">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
            </svg>
            Tambah karyawan
        </a>
    </section>

    <section class="surface-card mt-7 overflow-hidden">
        <form method="GET" action="{{ route('employees.index') }}" class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center sm:p-5">
            <label for="employee-search" class="sr-only">Cari karyawan</label>
            <div class="relative w-full sm:max-w-md">
                <svg class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <circle cx="10.8" cy="10.8" r="6.8" />
                    <path stroke-linecap="round" d="m16 16 4 4" />
                </svg>
                <input id="employee-search" type="search" name="q" value="{{ request('q') }}" autocomplete="off"
                       placeholder="Cari nama, no. karyawan, atau NIK"
                       class="block min-h-10 w-full rounded-lg border border-slate-200 bg-white py-2.5 pl-10 pr-3.5 text-sm shadow-sm placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-4 focus:ring-brand-100">
            </div>
            <button type="submit" class="button-secondary">Cari karyawan</button>
            @if (request()->filled('q'))
                <a href="{{ route('employees.index') }}" class="px-2 py-2 text-sm font-medium text-slate-500 hover:text-slate-800">Hapus pencarian</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50/80 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="table-cell">Karyawan</th>
                        <th scope="col" class="table-cell">Jabatan / PTKP</th>
                        <th scope="col" class="table-cell">Identitas</th>
                        <th scope="col" class="table-cell">Rekening bank</th>
                        <th scope="col" class="table-cell">Status</th>
                        <th scope="col" class="table-cell text-right"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($employees as $employee)
                        <tr class="table-row">
                            <td class="table-cell">
                                <span class="block font-semibold text-slate-900">{{ $employee->name }}</span>
                                <span class="mt-1 block text-xs text-slate-500">No. {{ $employee->employee_number }}</span>
                            </td>
                            <td class="table-cell">
                                <span class="block font-medium text-slate-700">{{ $employee->position?->name ?? '—' }}</span>
                                <span class="mt-1 block text-xs text-slate-500">PTKP {{ $employee->ptkp_status }}</span>
                            </td>
                            <td class="table-cell">
                                <span class="block font-mono text-xs text-slate-700">NIK {{ \App\Support\Mask::nik($employee->nik_ktp) }}</span>
                                <span class="mt-1 block font-mono text-xs text-slate-500">
                                    NPWP
                                    @if ($employee->hasTaxId())
                                        {{ \App\Support\Mask::npwp($employee->npwp) }}
                                    @else
                                        <span class="font-sans text-amber-700">Belum ada</span>
                                    @endif
                                </span>
                            </td>
                            <td class="table-cell">
                                <span class="block text-slate-700">{{ $employee->bank_name }}</span>
                                <span class="mt-1 block font-mono text-xs text-slate-500">{{ \App\Support\Mask::account($employee->bank_account) }}</span>
                            </td>
                            <td class="table-cell">
                                @if ($employee->end_date && $employee->end_date->isPast())
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                                        <span class="size-1.5 rounded-full bg-slate-400"></span>
                                        Keluar {{ $employee->end_date->format('d/m/Y') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                        Aktif
                                    </span>
                                @endif
                            </td>
                            <td class="table-cell">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('employees.edit', $employee) }}" class="button-secondary min-h-9 px-3 py-1.5">Ubah</a>
                                    <form method="POST" action="{{ route('employees.destroy', $employee) }}"
                                          onsubmit="return confirm('Hapus karyawan {{ e($employee->name) }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="button-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-14 text-center">
                                <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-500" aria-hidden="true">
                                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 20v-1.5a4.5 4.5 0 0 0-4.5-4.5h-3A4.5 4.5 0 0 0 4 18.5V20m14-8a3.5 3.5 0 0 1 3 3.5V20M10 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zm8-1a3 3 0 0 0-2-5.7" />
                                    </svg>
                                </span>
                                <p class="mt-4 font-semibold text-slate-900">{{ request()->filled('q') ? 'Karyawan tidak ditemukan' : 'Belum ada data karyawan' }}</p>
                                <p class="mt-1 text-sm text-slate-500">
                                    {{ request()->filled('q') ? 'Coba ubah kata kunci pencarian Anda.' : 'Tambahkan data karyawan untuk mulai mengelola informasi tim.' }}
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($employees->hasPages())
            <div class="border-t border-slate-100 px-4 py-4 sm:px-5">{{ $employees->links() }}</div>
        @endif
    </section>
@endsection
