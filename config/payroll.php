<?php

return [
    // Pola hari kerja per minggu: '5' atau '6' (dipakai untuk pengali lembur hari libur).
    'work_pattern' => env('PAYROLL_WORK_PATTERN', '5'),

    // true: orang yang memverifikasi tidak boleh menjadi approver periode yang sama.
    // Perusahaan kecil boleh mematikannya (SRS FR-14).
    'require_distinct_approver' => true,

    // Cara menghitung gaji karyawan yang masuk atau berhenti di tengah bulan:
    // 'calendar'     : hari bekerja / hari kalender bulan itu.
    // 'working_days' : hari kerja / pembagi PP 36/2021 Pasal 17 (21 untuk pola 5 hari, 25 untuk pola 6 hari).
    'prorate_method' => env('PAYROLL_PRORATE_METHOD', 'calendar'),

    // Identitas pemotong pada lembar kerja BPA1 (isi lewat .env). Yang kosong ditandai di lembar kerja.
    'company' => [
        'name' => env('PAYROLL_COMPANY_NAME', ''),
        'npwp' => env('PAYROLL_COMPANY_NPWP', ''),
        'nitku' => env('PAYROLL_COMPANY_NITKU', ''),
        'signer' => env('PAYROLL_SIGNER_NAME', ''),
    ],
];