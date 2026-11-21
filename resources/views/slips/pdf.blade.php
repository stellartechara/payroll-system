@php
    $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
    $e = $slip['employee'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Slip Gaji {{ $slip['period_label'] }}</title>
    <style>
        @page { margin: 30px 34px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.45; color: #233642; }
        h1 { font-size: 17px; margin: 0 0 3px; letter-spacing: .4px; color: #173f3e; }
        h2 { font-size: 10px; margin: 18px 0 6px; text-transform: uppercase; letter-spacing: .7px; color: #185f5b; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 6px 7px; vertical-align: top; }
        .right { text-align: right; }
        .muted { color: #647782; }
        .head td { padding: 0 0 11px; border-bottom: 2px solid #185f5b; }
        .head .right { color: #185f5b; font-weight: bold; }
        .lines tr:nth-child(even) td { background: #f5f8f8; }
        .lines td { border-bottom: 1px solid #e2e8f0; }
        .total td { font-weight: bold; border-top: 1px solid #9dbbb8; border-bottom: none; background: #eff8f7; }
        .thp { margin-top: 14px; border: 1px solid #185f5b; background: #eff8f7; }
        .thp td { padding: 10px 12px; font-size: 13px; font-weight: bold; color: #173f3e; }
        .note { margin-top: 16px; padding-top: 8px; border-top: 1px solid #e2e8f0; font-size: 8.5px; line-height: 1.5; color: #647782; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <h1>SLIP GAJI</h1>
                <div class="muted">Periode {{ $slip['period_label'] }}</div>
            </td>
            <td class="right">
                <div>{{ $slip['slip_number'] }}</div>
                <div class="muted">Dibayar: {{ $slip['paid_at'] ? $slip['paid_at']->format('d/m/Y') : '-' }}</div>
            </td>
        </tr>
    </table>

    <h2>Data karyawan</h2>
    <table>
        <tr><td width="22%" class="muted">Nama</td><td width="28%">{{ $e['name'] }}</td><td width="22%" class="muted">Status PTKP</td><td>{{ $e['ptkp'] }}</td></tr>
        <tr><td class="muted">No. karyawan</td><td>{{ $e['number'] }}</td><td class="muted">NPWP</td><td>{{ $e['npwp'] ?? 'Belum ada' }}</td></tr>
        <tr><td class="muted">Jabatan</td><td>{{ $e['position'] ?? '-' }}</td><td class="muted">Rekening</td><td>{{ $e['bank'] }} {{ $e['account'] }}</td></tr>
    </table>

    <h2>Penghasilan</h2>
    <table class="lines">
        @foreach ($slip['earnings'] as $line)
            <tr><td>{{ $line['label'] }}</td><td class="right">{{ $rp($line['amount']) }}</td></tr>
        @endforeach
        <tr class="total"><td>Total penghasilan</td><td class="right">{{ $rp($slip['gross_cash']) }}</td></tr>
    </table>

    <h2>Potongan</h2>
    <table class="lines">
        @forelse ($slip['deductions'] as $line)
            <tr><td>{{ $line['label'] }}</td><td class="right">{{ $rp($line['amount']) }}</td></tr>
        @empty
            <tr><td class="muted">Tidak ada potongan</td><td class="right">{{ $rp(0) }}</td></tr>
        @endforelse
        <tr class="total"><td>Total potongan</td><td class="right">{{ $rp($slip['total_deductions']) }}</td></tr>
    </table>

    <table class="thp">
        <tr><td>TAKE HOME PAY</td><td class="right">{{ $rp($slip['take_home_pay']) }}</td></tr>
    </table>

    <h2>Informasi pajak dan iuran</h2>
    <table class="lines">
        <tr><td>Dasar penghitungan PPh 21 (bruto)</td><td class="right">{{ $rp($slip['tax']['gross_tax']) }}</td></tr>
        @unless ($slip['annual'])
        <tr><td>Kategori TER / tarif</td><td class="right">{{ $slip['tax']['category'] }} / {{ $slip['tax']['rate_percent'] }}%</td></tr>
        @endunless
        @if ($slip['tax']['no_tax_id_penalty'])
            <tr><td colspan="2" class="muted">Tarif dikenakan ketentuan untuk karyawan yang belum memiliki NPWP.</td></tr>
        @endif
        <tr><td>JKK &amp; JKM (dibayar perusahaan, tidak memotong gaji)</td><td class="right">{{ $rp($slip['company_paid']) }}</td></tr>
    </table>

    @if ($slip['annual'])
        @php
            $a = $slip['annual'];
            $thisTax = $a['tax_this_period'];
        @endphp
        <h2>Perhitungan PPh 21 setahun (masa pajak terakhir)</h2>
        <table class="lines">
            <tr><td>Penghasilan bruto setahun ({{ $a['months'] }} bulan)</td><td class="right">{{ $rp($a['gross_year']) }}</td></tr>
            <tr><td>Biaya jabatan</td><td class="right">{{ $rp($a['job_cost']) }}</td></tr>
            <tr><td>Iuran JHT dan JP karyawan</td><td class="right">{{ $rp($a['pension']) }}</td></tr>
            @if ($a['zakat'] > 0)
                <tr><td>Zakat atau sumbangan keagamaan wajib</td><td class="right">{{ $rp($a['zakat']) }}</td></tr>
            @endif
            <tr><td>Penghasilan neto setahun</td><td class="right">{{ $rp($a['net_income']) }}</td></tr>
            <tr><td>PTKP ({{ $e['ptkp'] }})</td><td class="right">{{ $rp($a['ptkp']) }}</td></tr>
            <tr><td>Penghasilan kena pajak (PKP)</td><td class="right">{{ $rp($a['pkp']) }}</td></tr>
            <tr><td>PPh 21 setahun (tarif Pasal 17)</td><td class="right">{{ $rp($a['annual_tax']) }}</td></tr>
            <tr><td>PPh 21 yang sudah dipotong sebelumnya</td><td class="right">{{ $rp($a['withheld_before']) }}</td></tr>
            <tr class="total">
                <td>{{ $thisTax < 0 ? 'Kelebihan dipotong, dikembalikan kepada karyawan' : 'PPh 21 masa pajak terakhir' }}</td>
                <td class="right">{{ $rp(abs($thisTax)) }}</td>
            </tr>
        </table>
    @endif

    <p class="note">
        Dokumen ini dihasilkan otomatis oleh sistem dan bersifat rahasia. NPWP dan nomor rekening disamarkan.
        Jika ada ketidaksesuaian, hubungi HRD.
    </p>
</body>
</html>
