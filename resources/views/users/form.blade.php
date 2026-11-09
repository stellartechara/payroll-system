@extends('layouts.app')

@php
    $isEdit = $user->exists;
    $selectedRole = old('role', $role);
    $self = $isEdit && $user->id === auth()->id();
@endphp

@section('title', $isEdit ? 'Ubah Pengguna' : 'Tambah Pengguna')

@section('content')
    <div class="mb-6">
        <a href="{{ route('users.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-brand-700">
            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6M9 12h11" />
            </svg>
            Kembali ke manajemen pengguna
        </a>
        <p class="page-eyebrow mt-5">Akses sistem</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink-950 sm:text-3xl">{{ $isEdit ? 'Ubah pengguna' : 'Tambah pengguna' }}</h1>
        <p class="mt-2 text-sm text-slate-500">Atur identitas login dan akses yang sesuai dengan tanggung jawab pengguna.</p>
    </div>

    @if ($errors->any())
        <ul class="notice-error mb-5 max-w-3xl space-y-1" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ $isEdit ? route('users.update', $user) : route('users.store') }}"
          autocomplete="off" class="surface-card max-w-3xl divide-y divide-slate-100">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <section class="space-y-5 p-5 sm:p-7" aria-label="Informasi akun pengguna">
            <div>
                <label for="name" class="field-label">Nama</label>
                <input id="name" name="name" type="text" required class="form-input" value="{{ old('name', $user->name) }}" placeholder="Nama lengkap">
            </div>

            <div>
                <label for="email" class="field-label">Email <span class="font-normal text-slate-400">(untuk login)</span></label>
                <input id="email" name="email" type="email" required autocomplete="email" class="form-input"
                       value="{{ old('email', $user->email) }}" placeholder="nama@perusahaan.co.id">
            </div>

            <div>
                <label for="role" class="field-label">Peran</label>
                <select id="role" name="role" required class="form-input" onchange="toggleEmployee(this.value)">
                    <option value="">Pilih peran</option>
                    @foreach (config('modules.role_labels') as $value => $label)
                        <option value="{{ $value }}" @selected($selectedRole === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($self)
                    <p class="mt-2 text-xs text-slate-500">Peran akun sendiri tidak dapat diubah.</p>
                @endif
            </div>

            <div id="employee-field" class="{{ $selectedRole === 'employee' ? '' : 'hidden' }}">
                <label for="employee_id" class="field-label">Karyawan yang ditautkan</label>
                <select id="employee_id" name="employee_id" class="form-input">
                    <option value="">Pilih karyawan</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((int) old('employee_id', $user->employee_id) === $employee->id)>
                            {{ $employee->employee_number }} - {{ $employee->name }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-2 text-xs text-slate-500">Hanya karyawan yang belum memiliki akun yang ditampilkan.</p>
            </div>

            @unless ($isEdit)
                <p class="rounded-xl border border-brand-100 bg-brand-50 px-4 py-3 text-sm leading-6 text-brand-900">
                    Sistem membuat kata sandi sementara dan menampilkannya satu kali setelah akun dibuat.
                    Pengguna wajib menggantinya saat login pertama.
                </p>
            @endunless
        </section>

        <div class="flex flex-col-reverse gap-3 bg-slate-50/70 px-5 py-4 sm:flex-row sm:justify-end sm:px-7">
            <a href="{{ route('users.index') }}" class="button-secondary">Batal</a>
            <button type="submit" class="button-primary">{{ $isEdit ? 'Simpan perubahan' : 'Buat pengguna' }}</button>
        </div>
    </form>

    <script>
        function toggleEmployee(role) {
            document.getElementById('employee-field').classList.toggle('hidden', role !== 'employee');
        }
    </script>
@endsection
