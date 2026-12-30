@php
    $rp = fn (int $n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
    $month = $report->monthLabel($year, $row['last_month']);
    $b = $row['breakdown'];
    $coretax = 'isi di Coretax';
    $co = fn (string $key) => ($company[$key] ?? '') !== '' ? $company[$key] : '(isi di .env atau Coretax)';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Lembar kerja BPA1 {{ $year }} - {{ $row['employee_number'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 14px; margin: 0 0 4px 0; }
        h2 { font-size: 11px; margin: 14px 0 4px 0; background: #e5e7eb; padding: 3px 6px; }
        .notice { border: 1px solid #b45309; background: #fffbeb; padding: 6px 8px; margin: 6px 0 10px 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #d1d5db; padding: 3px 6px; vertical-align: top; }
        th { background: #f3f4f6; text-align: left; }
        .r { text-align: right; }
        .n { width: 34px; text-align: center; color: #6b7280; }
        .muted { color: #6b7280; }
        .total td { font-weight: bold; background: #f9fafb; }
        ul { margin: 2px 0 0 14px; padding: 0; }
    </style>
</head>
<body>
    <h1>LEMBAR KERJA BUKTI PEMOTONGAN PPh PASAL 21 (BPA1)</h1>
    <div>Tahun pajak {{ $year }} &middot; Masa pajak terakhir {{ $month }} &middot; {{ $row['kind'] }}</div>

    <div class="notice">
        <strong>Bukan bukti potong resmi.</strong> Bukti pemotongan yang sah hanya diterbitkan lewat Coretax (e-Bupot), lengkap dengan nomor dan kode QR dari sistem DJP.
        Dokumen ini hanya membantu mengisi bagian B formulir BPA1 di Coretax. Periksa kembali setiap angka sebelum dipakai.
    </div>

    <h2>A. Identitas penerima penghasilan</h2>
    <table>
        <tr><td style="width:38%">NIK (disamarkan)</td><td>{{ $row['nik_masked'] }} <span class="muted">(gunakan NIK lengkap dari arsip HR)</span></td></tr>
        <tr><td>NPWP (disamarkan)</td><td>{{ $row['npwp_masked'] }}{{ $row['has_tax_id'] ? '' : ' (tidak memiliki NPWP)' }}</td></tr>
        <tr><td>Nama</td><td>{{ $row['name'] }} ({{ $row['employee_number'] }})</td></tr>
        <tr><td>Status PTKP</td><td>{{ $row['ptkp_status'] }} - {{ $row['ptkp_label'] }}</td></tr>
        <tr><td>Jabatan</td><td>{{ $row['position'] }}</td></tr>
        <tr><td>Jenis kelamin, alamat, kewarganegaraan, dan keterangan lain</td><td class="muted">{{ $coretax }}</td></tr>
    </table>

    <h2>B. Rincian penghasilan dan penghitungan PPh Pasal 21</h2>
    <table>
        <tr><td style="width:38%">Jenis pemotongan</td><td>{{ $row['kind'] }}</td></tr>
        <tr><td>Jumlah masa pajak berpenghasilan</td><td>{{ $row['months'] }} bulan</td></tr>
    </table>

    <table style="margin-top:6px">
        <tr><th colspan="2">Rincian penghasilan bruto (angka 1 sampai 7 pada formulir)</th></tr>
        <tr><td>Gaji pokok</td><td class="r">{{ $rp($b['gaji']) }}</td></tr>
        <tr><td>Tunjangan tetap</td><td class="r">{{ $rp($b['tunjangan']) }}</td></tr>
        <tr><td>Uang lembur</td><td class="r">{{ $rp($b['lembur']) }}</td></tr>
        <tr><td>Premi asuransi yang dibayar pemberi kerja (JKK dan JKM)</td><td class="r">{{ $rp($b['premi']) }}</td></tr>
        <tr><td>Bonus dan insentif</td><td class="r">{{ $rp($b['bonus']) }}</td></tr>
        <tr><td>Tunjangan Hari Raya (THR)</td><td class="r">{{ $rp($b['thr']) }}</td></tr>
        <tr><td>Koreksi kurang bayar</td><td class="r">{{ $rp($b['koreksi']) }}</td></tr>
        @if ($b['saldo_awal'] > 0)
            <tr><td>Bulan sebelum aplikasi dipakai (saldo awal, tanpa rincian)</td><td class="r">{{ $rp($b['saldo_awal']) }}</td></tr>
        @endif
    </table>
    <div class="muted">Kelompokkan baris di atas ke angka 1 sampai 7 sesuai baris pada formulir Coretax (gaji, tunjangan lain dan lembur, premi asuransi, bonus dan THR).</div>

    <div style="page-break-before: always;"></div>
    <h2>B (lanjutan). Penghitungan PPh Pasal 21 setahun (angka 8 sampai 23)</h2>
    <table>
        <tr><th class="n">No.</th><th>Uraian</th><th class="r" style="width:110px">Jumlah</th></tr>
        <tr><td class="n">8</td><td>Jumlah penghasilan bruto</td><td class="r">{{ $rp($row['gross_year']) }}</td></tr>
        <tr><td class="n">9</td><td>Biaya jabatan</td><td class="r">{{ $rp($row['job_cost']) }}</td></tr>
        <tr><td class="n">10</td><td>Iuran pensiun atau JHT/THT dan JP (porsi karyawan)</td><td class="r">{{ $rp($row['pension']) }}</td></tr>
        <tr><td class="n">11</td><td>Zakat atau sumbangan keagamaan yang bersifat wajib</td><td class="r">{{ $rp($row['zakat']) }}</td></tr>
        <tr><td class="n">12</td><td>Jumlah pengurangan (9 + 10 + 11)</td><td class="r">{{ $rp($row['total_deductions']) }}</td></tr>
        <tr><td class="n">13</td><td>Penghasilan neto (8 - 12)</td><td class="r">{{ $rp($row['net_income']) }}</td></tr>
        <tr><td class="n">14</td><td>Penghasilan neto masa sebelumnya (pemberi kerja sebelumnya)</td><td class="r">{{ $rp(0) }} <span class="muted">(belum didukung)</span></td></tr>
        <tr><td class="n">15</td><td>Penghasilan neto untuk penghitungan PPh 21 setahun</td><td class="r">{{ $rp($row['net_income']) }}</td></tr>
        <tr><td class="n">16</td><td>Penghasilan tidak kena pajak (PTKP)</td><td class="r">{{ $rp($row['ptkp']) }}</td></tr>
        <tr><td class="n">17</td><td>Penghasilan kena pajak setahun (PKP)</td><td class="r">{{ $rp($row['pkp']) }}</td></tr>
        <tr><td class="n">18</td><td>PPh 21 atas PKP setahun</td><td class="r">{{ $rp($row['annual_tax']) }}</td></tr>
        <tr><td class="n">19</td><td>PPh 21 terutang</td><td class="r">{{ $rp($row['annual_tax']) }}</td></tr>
        <tr><td class="n">20</td><td>PPh 21 yang telah dipotong pemberi kerja sebelumnya</td><td class="r">{{ $rp(0) }} <span class="muted">(belum didukung)</span></td></tr>
        <tr><td class="n">21</td><td>PPh 21 terutang yang dikreditkan pada SPT (19 - 20)</td><td class="r">{{ $rp($row['annual_tax']) }}</td></tr>
        <tr><td class="n">22</td><td>PPh 21 yang telah dipotong pada masa pajak sebelumnya</td><td class="r">{{ $rp($row['withheld_before']) }}</td></tr>
        <tr class="total"><td class="n">23</td><td>PPh 21 yang dipotong pada masa pajak terakhir ({{ $month }})</td><td class="r">{{ $rp($row['tax_this_period']) }}</td></tr>
    </table>

    <h2>C. Identitas pemotong</h2>
    <table>
        <tr><td style="width:38%">Nama pemotong</td><td>{{ $co('name') }}</td></tr>
        <tr><td>NPWP pemotong</td><td>{{ $co('npwp') }}</td></tr>
        <tr><td>NITKU (nomor identitas tempat kegiatan usaha)</td><td>{{ $co('nitku') }}</td></tr>
        <tr><td>Penandatangan</td><td>{{ $co('signer') }}</td></tr>
        <tr><td>Nomor bukti potong, tanggal, dan tanda tangan</td><td class="muted">dibuat oleh Coretax</td></tr>
    </table>

    @if ($row['warnings'] !== [])
        <h2>Catatan untuk diperiksa</h2>
        <ul>
            @foreach ($row['warnings'] as $warning)
                <li>{{ $warning }}</li>
            @endforeach
        </ul>
    @endif

    <div class="muted" style="margin-top:10px">Dibuat otomatis oleh sistem pada {{ now()->format('d/m/Y H:i') }}. Hanya untuk keperluan internal HR.</div>
</body>
</html>
