<?php

// Katalog parameter yang boleh diubah lewat layar. Nilai disimpan sebagai bilangan bulat:
// 'percent' disimpan dalam basis poin (2% = 200), 'rupiah' dalam rupiah. min/max dalam satuan simpan.
return [
    'parameters' => [
        'bpjs.jht_employee_bps' => ['label' => 'JHT, porsi karyawan', 'group' => 'BPJS Ketenagakerjaan', 'type' => 'percent', 'min' => 0, 'max' => 1000],
        'bpjs.jp_employee_bps' => ['label' => 'JP, porsi karyawan', 'group' => 'BPJS Ketenagakerjaan', 'type' => 'percent', 'min' => 0, 'max' => 1000],
        'bpjs.jp_wage_cap' => ['label' => 'Batas upah iuran JP', 'group' => 'BPJS Ketenagakerjaan', 'type' => 'rupiah', 'min' => 1000000, 'max' => 1000000000],
        'bpjs.jkk_bps' => ['label' => 'JKK, porsi perusahaan (sesuai kelas risiko)', 'group' => 'BPJS Ketenagakerjaan', 'type' => 'percent', 'min' => 0, 'max' => 500],
        'bpjs.jkm_bps' => ['label' => 'JKM, porsi perusahaan', 'group' => 'BPJS Ketenagakerjaan', 'type' => 'percent', 'min' => 0, 'max' => 500],
        'bpjs.health_employee_bps' => ['label' => 'BPJS Kesehatan, porsi karyawan', 'group' => 'BPJS Kesehatan', 'type' => 'percent', 'min' => 0, 'max' => 1000],
        'bpjs.health_wage_cap' => ['label' => 'Batas upah iuran BPJS Kesehatan', 'group' => 'BPJS Kesehatan', 'type' => 'rupiah', 'min' => 1000000, 'max' => 1000000000],
        'tax.no_tax_id_multiplier_bps' => ['label' => 'Pengali tarif PPh 21 tanpa NPWP', 'group' => 'Pajak', 'type' => 'percent', 'min' => 10000, 'max' => 30000],
        'tax.ptkp_self' => ['label' => 'PTKP wajib pajak orang pribadi', 'group' => 'Pajak', 'type' => 'rupiah', 'min' => 10000000, 'max' => 1000000000],
        'tax.ptkp_married_add' => ['label' => 'Tambahan PTKP status kawin', 'group' => 'Pajak', 'type' => 'rupiah', 'min' => 0, 'max' => 500000000],
        'tax.ptkp_dependent_add' => ['label' => 'Tambahan PTKP per tanggungan (maksimal 3)', 'group' => 'Pajak', 'type' => 'rupiah', 'min' => 0, 'max' => 500000000],
        'tax.job_cost_bps' => ['label' => 'Biaya jabatan, persen dari penghasilan bruto', 'group' => 'Pajak', 'type' => 'percent', 'min' => 0, 'max' => 2000],
        'tax.job_cost_monthly_cap' => ['label' => 'Biaya jabatan, batas per bulan', 'group' => 'Pajak', 'type' => 'rupiah', 'min' => 0, 'max' => 100000000],
        'tax.job_cost_yearly_cap' => ['label' => 'Biaya jabatan, batas per tahun', 'group' => 'Pajak', 'type' => 'rupiah', 'min' => 0, 'max' => 1000000000],
    ],
];
