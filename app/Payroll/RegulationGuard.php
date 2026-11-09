<?php

declare(strict_types=1);

namespace App\Payroll;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Aturan kapan sebuah versi parameter regulasi boleh ditambah atau dikoreksi. */
final class RegulationGuard
{
    public const EARLIEST = '2024-01-01';

    /** Akhir bulan periode Approved/Paid terakhir, atau null bila belum ada periode terkunci. */
    public function lockedUntil(): ?Carbon
    {
        $row = DB::table('payroll_periods')->whereIn('status', ['approved', 'paid'])
            ->orderByDesc('year')->orderByDesc('month')->first();

        return $row === null
            ? null
            : Carbon::create((int) $row->year, (int) $row->month, 1)->endOfMonth()->startOfDay();
    }

    public function earliestAllowed(): Carbon
    {
        $locked = $this->lockedUntil();

        return $locked === null ? Carbon::parse(self::EARLIEST) : $locked->copy()->addDay()->startOfDay();
    }

    public function isModifiable(string $date): bool
    {
        $locked = $this->lockedUntil();

        return $locked === null || Carbon::parse($date)->startOfDay()->gt($locked);
    }

    public function effectiveFromError(string $date): ?string
    {
        try {
            $d = Carbon::createFromFormat('Y-m-d', $date);
        } catch (\Throwable) {
            return 'Tanggal berlaku tidak valid.';
        }

        if ($d === false || $d->format('Y-m-d') !== $date) {
            return 'Tanggal berlaku tidak valid.';
        }

        $d = $d->startOfDay();

        if ($d->day !== 1) {
            return 'Tanggal berlaku harus tanggal 1 (awal bulan), karena payroll dihitung per bulan.';
        }

        $locked = $this->lockedUntil();
        $earliest = $this->earliestAllowed();

        if ($d->lt($earliest)) {
            return $locked === null
                ? 'Tanggal berlaku tidak boleh sebelum 01/01/2024.'
                : 'Tanggal berlaku minimal ' . $earliest->format('d/m/Y')
                    . ', karena periode sampai ' . $locked->format('d/m/Y') . ' sudah terkunci.';
        }

        if ($d->gt(now()->addMonths(24))) {
            return 'Tanggal berlaku terlalu jauh di masa depan (maksimal 24 bulan).';
        }

        return null;
    }
}
