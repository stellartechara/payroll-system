<?php

return [
    // Pola hari kerja per minggu: '5' atau '6' (dipakai untuk pengali lembur hari libur).
    'work_pattern' => env('PAYROLL_WORK_PATTERN', '5'),

    // true: orang yang memverifikasi tidak boleh menjadi approver periode yang sama.
    // Perusahaan kecil boleh mematikannya (SRS FR-14).
    'require_distinct_approver' => true,
];