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
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 16px; margin: 0; }
        h2 { font-size: 11px; margin: 16px 0 4px 0; text-transform: uppercase; color: #475569; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4px 6px; vertical-align: top; }
        .right { text-align: right; }
        .muted { color: #64748b; }
        .head td { padding: 0 0 8px 0; border-bottom: 2px solid #1e293b; }
        .lines td { border-bottom: 1px solid #e2e8f0; }
        .total td { font-weight: bold; border-top: 1px solid #1e293b; border-bottom: none; }
        .thp { margin-top: 14px; border: 2px solid #1e293b; }
        .thp td { padding: 8px 10px; font-size: 13px; font-weight: bold; }
        .note { margin-top: 14px; font-size: 8.5px; color: #64748b; }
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
        <tr><td>Kategori TER / tarif</td><td class="right">{{ $slip['tax']['category'] }} / {{ $slip['tax']['rate_percent'] }}%</td></tr>
        @if ($slip['tax']['no_tax_id_penalty'])
            <tr><td colspan="2" class="muted">Tarif dikenakan ketentuan untuk karyawan yang belum memiliki NPWP.</td></tr>
        @endif
        <tr><td>JKK &amp; JKM (dibayar perusahaan, tidak memotong gaji)</td><td class="right">{{ $rp($slip['company_paid']) }}</td></tr>
    </table>

    <p class="note">
        Dokumen ini dihasilkan otomatis oleh sistem dan bersifat rahasia. NPWP dan nomor rekening disamarkan.
        Jika ada ketidaksesuaian, hubungi HRD.
    </p>
</body>
</html>
