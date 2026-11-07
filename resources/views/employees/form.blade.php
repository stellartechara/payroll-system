@extends('layouts.app')

@php
    $isEdit = $employee->exists;
    $hint = 'mt-1.5 text-xs leading-5 text-slate-500';
@endphp

@section('title', $isEdit ? 'Ubah Karyawan' : 'Tambah Karyawan')

@section('content')
    <div class="mb-6">
        <a href="{{ route('employees.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6M9 12h11" />
            </svg>
            Kembali ke data karyawan
        </a>
        <p class="mt-5 text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Data perusahaan</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">{{ $isEdit ? 'Ubah data karyawan' : 'Tambah karyawan' }}</h1>
        <p class="mt-2 text-sm text-slate-500">Lengkapi informasi karyawan dengan benar. Data identitas dan rekening ditampilkan secara tersamarkan.</p>
    </div>

    @if ($errors->any())
        <ul class="mb-5 space-y-1 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    @if ($positions->isEmpty())
        <p class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm leading-6 text-amber-900">
            Belum ada jabatan untuk dipilih.
            <a href="{{ route('positions.create') }}" class="font-semibold underline decoration-amber-400 underline-offset-2 hover:text-amber-950">Tambah jabatan</a>
            terlebih dahulu.
        </p>
    @endif

    <form method="POST" action="{{ $isEdit ? route('employees.update', $employee) : route('employees.store') }}"
          autocomplete="off" class="surface-card max-w-4xl divide-y divide-slate-100">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <section class="p-5 sm:p-7" aria-labelledby="employment-heading">
            <div class="mb-5">
                <h2 id="employment-heading" class="font-semibold text-ink-950">Informasi pekerjaan</h2>
                <p class="mt-1 text-sm text-slate-500">Identitas internal dan periode kerja karyawan.</p>
            </div>
            <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                <div>
                    <label for="employee_number" class="field-label">No. karyawan</label>
                    <input id="employee_number" name="employee_number" type="text" required class="form-input"
                           value="{{ old('employee_number', $employee->employee_number) }}" placeholder="Contoh: EMP-001">
                </div>

                <div>
                    <label for="position_id" class="field-label">Jabatan</label>
                    <select id="position_id" name="position_id" required class="form-input">
                        <option value="">Pilih jabatan</option>
                        @foreach ($positions as $position)
                            <option value="{{ $position->id }}" @selected((int) old('position_id', $employee->position_id) === $position->id)>
                                {{ $position->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label for="name" class="field-label">Nama lengkap</label>
                    <input id="name" name="name" type="text" required class="form-input"
                           value="{{ old('name', $employee->name) }}" placeholder="Nama sesuai identitas">
                </div>

                <div>
                    <label for="join_date" class="field-label">Tanggal masuk</label>
                    <input id="join_date" name="join_date" type="date" required class="form-input"
                           value="{{ old('join_date', $employee->join_date?->format('Y-m-d')) }}">
                </div>

                <div>
                    <label for="end_date" class="field-label">Tanggal keluar <span class="font-normal text-slate-400">(opsional)</span></label>
                    <input id="end_date" name="end_date" type="date" class="form-input"
                           value="{{ old('end_date', $employee->end_date?->format('Y-m-d')) }}">
                </div>
            </div>
        </section>

        <section class="p-5 sm:p-7" aria-labelledby="tax-heading">
            <div class="mb-5">
                <h2 id="tax-heading" class="font-semibold text-ink-950">Informasi pajak</h2>
                <p class="mt-1 text-sm text-slate-500">Digunakan untuk keperluan administrasi dan perhitungan pajak.</p>
            </div>
            <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                <div>
                    <label for="ptkp_status" class="field-label">Status PTKP</label>
                    <select id="ptkp_status" name="ptkp_status" required class="form-input">
                        <option value="">Pilih status</option>
                        @foreach (\App\Http\Requests\EmployeeRequest::PTKP as $status)
                            <option value="{{ $status }}" @selected(old('ptkp_status', $employee->ptkp_status) === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="nik_ktp" class="field-label">NIK KTP</label>
                    <input id="nik_ktp" name="nik_ktp" type="text" inputmode="numeric" maxlength="19"
                           @if (! $isEdit) required @endif class="form-input" value="{{ old('nik_ktp') }}"
                           placeholder="Masukkan 16 digit NIK">
                    @if ($isEdit)
                        <p class="{{ $hint }}">Tersimpan: {{ \App\Support\Mask::nik($employee->nik_ktp) }}. Kosongkan jika tidak diubah.</p>
                    @endif
                </div>

                <div class="sm:col-span-2">
                    <label for="npwp" class="field-label">NPWP <span class="font-normal text-slate-400">(opsional)</span></label>
                    <input id="npwp" name="npwp" type="text" inputmode="numeric" maxlength="24" class="form-input"
                           value="{{ old('npwp') }}" placeholder="Masukkan nomor NPWP">
                    @if ($isEdit)
                        <p class="{{ $hint }}">
                            Tersimpan: {{ $employee->hasTaxId() ? \App\Support\Mask::npwp($employee->npwp) : 'belum ada' }}. Kosongkan jika tidak diubah.
                        </p>
                        @if ($employee->hasTaxId())
                            <label class="mt-3 inline-flex items-center gap-2 text-sm text-slate-600">
                                <input type="checkbox" name="clear_npwp" value="1" @checked(old('clear_npwp')) class="size-4 rounded border-slate-300 text-brand-700 focus:ring-brand-600">
                                Hapus NPWP yang tersimpan
                            </label>
                        @endif
                    @else
                        <p class="{{ $hint }}">Tanpa NPWP, tarif PPh 21 dikenai pengali sesuai ketentuan.</p>
                    @endif
                </div>
            </div>
        </section>

        <section class="p-5 sm:p-7" aria-labelledby="bank-heading">
            <div class="mb-5">
                <h2 id="bank-heading" class="font-semibold text-ink-950">Informasi rekening</h2>
                <p class="mt-1 text-sm text-slate-500">Pastikan rekening sesuai untuk keperluan pembayaran gaji.</p>
            </div>
            <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                <div>
                    <label for="bank_name" class="field-label">Nama bank</label>
                    <input id="bank_name" name="bank_name" type="text" required class="form-input"
                           value="{{ old('bank_name', $employee->bank_name) }}" placeholder="Contoh: Bank Mandiri">
                </div>

                <div>
                    <label for="bank_account" class="field-label">Nomor rekening</label>
                    <input id="bank_account" name="bank_account" type="text" inputmode="numeric"
                           @if (! $isEdit) required @endif class="form-input" value="{{ old('bank_account') }}"
                           placeholder="Masukkan nomor rekening">
                    @if ($isEdit)
                        <p class="{{ $hint }}">Tersimpan: {{ \App\Support\Mask::account($employee->bank_account) }}. Kosongkan jika tidak diubah.</p>
                    @endif
                </div>

                <div class="sm:col-span-2">
                    <label for="bank_holder" class="field-label">Nama pemilik rekening</label>
                    <input id="bank_holder" name="bank_holder" type="text" required class="form-input"
                           value="{{ old('bank_holder', $employee->bank_holder) }}" placeholder="Nama sesuai rekening bank">
                </div>
            </div>
        </section>

        <div class="flex flex-col-reverse gap-3 bg-slate-50/70 px-5 py-4 sm:flex-row sm:justify-end sm:px-7">
            <a href="{{ route('employees.index') }}" class="button-secondary">Batal</a>
            <button type="submit" class="button-primary">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12.5 9.5 17 19 7.5" />
                </svg>
                {{ $isEdit ? 'Simpan perubahan' : 'Simpan karyawan' }}
            </button>
        </div>
    </form>
@endsection
