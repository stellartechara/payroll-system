@extends('layouts.app')

@php
    $isEdit = $user->exists;
    $input = 'mt-1 w-full rounded border border-slate-300 px-3 py-2 focus:border-slate-500 focus:outline-none';
    $selectedRole = old('role', $role);
    $self = $isEdit && $user->id === auth()->id();
@endphp

@section('title', $isEdit ? 'Ubah Pengguna' : 'Tambah Pengguna')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">{{ $isEdit ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</h1>

    @if ($errors->any())
        <ul class="mt-4 list-disc rounded bg-red-50 px-8 py-3 text-sm text-red-700" role="alert">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ $isEdit ? route('users.update', $user) : route('users.store') }}"
          autocomplete="off" class="mt-6 max-w-xl space-y-4 rounded-lg border border-slate-200 bg-white p-6">
        @csrf
        @if ($isEdit) @method('PUT') @endif

        <div>
            <label for="name" class="block text-sm font-medium text-slate-700">Nama</label>
            <input id="name" name="name" type="text" required class="{{ $input }}" value="{{ old('name', $user->name) }}">
        </div>

        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email (untuk login)</label>
            <input id="email" name="email" type="email" required class="{{ $input }}" value="{{ old('email', $user->email) }}">
        </div>

        <div>
            <label for="role" class="block text-sm font-medium text-slate-700">Peran</label>
            <select id="role" name="role" required class="{{ $input }}" onchange="toggleEmployee(this.value)">
                <option value="">Pilih peran</option>
                @foreach (config('modules.role_labels') as $value => $label)
                    <option value="{{ $value }}" @selected($selectedRole === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @if ($self)
                <p class="mt-1 text-xs text-slate-500">Peran akun sendiri tidak dapat diubah.</p>
            @endif
        </div>

        <div id="employee-field" class="{{ $selectedRole === 'employee' ? '' : 'hidden' }}">
            <label for="employee_id" class="block text-sm font-medium text-slate-700">Karyawan yang ditautkan</label>
            <select id="employee_id" name="employee_id" class="{{ $input }}">
                <option value="">Pilih karyawan</option>
                @foreach ($employees as $employee)
                    <option value="{{ $employee->id }}" @selected((int) old('employee_id', $user->employee_id) === $employee->id)>
                        {{ $employee->employee_number }} - {{ $employee->name }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-slate-500">Hanya karyawan yang belum memiliki akun yang ditampilkan.</p>
        </div>

        @unless ($isEdit)
            <p class="rounded bg-slate-50 px-3 py-2 text-xs text-slate-600">
                Sistem membuat kata sandi sementara dan menampilkannya satu kali setelah akun dibuat.
                Pengguna wajib menggantinya saat login pertama.
            </p>
        @endunless

        <div class="flex gap-3">
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 font-medium text-white hover:bg-slate-700">Simpan</button>
            <a href="{{ route('users.index') }}" class="rounded border border-slate-300 px-4 py-2 hover:bg-slate-100">Batal</a>
        </div>
    </form>

    <script>
        function toggleEmployee(role) {
            document.getElementById('employee-field').classList.toggle('hidden', role !== 'employee');
        }
    </script>
@endsection
