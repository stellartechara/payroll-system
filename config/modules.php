<?php

return [
    'role_labels' => [
        'super_admin' => 'Super Admin',
        'hr_admin' => 'HR Admin',
        'manager' => 'HR/Finance Manager',
        'director' => 'Direksi',
        'employee' => 'Karyawan',
    ],

    // slug => judul, peran yang berhak (SRS bab 2), dan 'route' bila modulnya sudah dibangun.
    // Tanpa 'route', modul memakai halaman placeholder.
    'items' => [
        'karyawan' => ['title' => 'Data Karyawan', 'roles' => ['hr_admin'], 'route' => 'employees.index'],
        'jabatan' => ['title' => 'Data Jabatan', 'roles' => ['hr_admin'], 'route' => 'positions.index'],
        'payroll' => ['title' => 'Payroll Bulanan', 'roles' => ['hr_admin', 'manager', 'director'], 'route' => 'payroll.index'],
        'saldo-awal' => ['title' => 'Saldo Awal Pajak', 'roles' => ['hr_admin'], 'route' => 'opening.index'],
        'thr' => ['title' => 'THR', 'roles' => ['hr_admin'], 'route' => 'thr.index'],
        'impor-lembur' => ['title' => 'Impor Lembur', 'roles' => ['hr_admin'], 'route' => 'overtime-import.index'],
        'koreksi' => ['title' => 'Koreksi', 'roles' => ['hr_admin'], 'route' => 'adjustments.index'],
        'rekap-bpa1' => ['title' => 'Rekap BPA1', 'roles' => ['hr_admin'], 'route' => 'bpa1.index'],
        'berkas-bank' => ['title' => 'Berkas Pembayaran Bank', 'roles' => ['director']],
        'audit-log' => ['title' => 'Audit Log', 'roles' => ['manager', 'super_admin'], 'route' => 'audit-log.index'],
        'parameter-regulasi' => ['title' => 'Parameter Regulasi', 'roles' => ['super_admin'], 'route' => 'regulation.index'],
        'pengguna' => ['title' => 'Manajemen Pengguna', 'roles' => ['super_admin'], 'route' => 'users.index'],
        'slip-gaji' => ['title' => 'Slip Gaji Saya', 'roles' => ['employee'], 'route' => 'slips.index'],
    ],
];
