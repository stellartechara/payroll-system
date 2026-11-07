<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class PayrollWorkflowService
{
    public function __construct(
        private readonly PayrollPeriodService $calculator,
        private readonly AuditLogger $audit,
        private readonly PayrollInputsFingerprint $fingerprint,
    ) {
    }

    /** HR Admin membuat periode payroll baru (status draft). */
    public function createPeriod(User $actor, int $year, int $month): int
    {
        $this->requireRole($actor, ['hr_admin']);

        if ($month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Bulan tidak valid.');
        }

        if (DB::table('payroll_periods')->where('year', $year)->where('month', $month)->exists()) {
            throw new \DomainException('Periode payroll tersebut sudah ada.');
        }

        return DB::transaction(function () use ($actor, $year, $month): int {
            $id = DB::table('payroll_periods')->insertGetId([
                'year' => $year, 'month' => $month, 'status' => 'draft',
                'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->audit->log($actor->id, 'payroll.create_period', 'payroll_period', $id, null,
                ['year' => $year, 'month' => $month]);

            return $id;
        });
    }

    /** HR Admin menjalankan perhitungan. @return array<int, string> peringatan */
    public function calculate(User $actor, int $periodId): array
    {
        $this->requireRole($actor, ['hr_admin']);

        return DB::transaction(function () use ($actor, $periodId): array {
            $warnings = $this->calculator->run($periodId);

            DB::table('payroll_periods')->where('id', $periodId)->update([
                'calculated_by' => $actor->id,
                'calculated_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->log($actor->id, 'payroll.calculate', 'payroll_period', $periodId, null,
                ['warnings' => count($warnings)]);

            return $warnings;
        });
    }

    /** Manager: Draft -> Verified. */
    public function verify(User $actor, int $periodId): void
    {
        $this->requireRole($actor, ['manager']);

        DB::transaction(function () use ($actor, $periodId): void {
            $period = $this->lockedPeriod($periodId);
            $this->requireStatus($period, ['draft'], 'diverifikasi');

            if (DB::table('payroll_items')->where('period_id', $periodId)->doesntExist()) {
                throw new \DomainException('Payroll belum dihitung, tidak dapat diverifikasi.');
            }

            $this->requireNotPreparer($actor, $period);
            $this->requireFreshInputs($period);

            DB::table('payroll_periods')->where('id', $periodId)->update([
                'status' => 'verified', 'verified_by' => $actor->id, 'updated_at' => now(),
            ]);

            $this->audit->log($actor->id, 'payroll.verify', 'payroll_period', $periodId,
                ['status' => 'draft'], ['status' => 'verified']);
        });
    }

    /** Manager atau Direksi: kembali ke Draft, alasan wajib. */
    public function reject(User $actor, int $periodId, string $reason): void
    {
        $this->requireRole($actor, ['manager', 'director']);

        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Alasan penolakan wajib diisi.');
        }

        DB::transaction(function () use ($actor, $periodId, $reason): void {
            $period = $this->lockedPeriod($periodId);
            $this->requireStatus($period, ['draft', 'verified'], 'ditolak');

            DB::table('payroll_periods')->where('id', $periodId)->update([
                'status' => 'draft',
                'verified_by' => null,
                'rejected_by' => $actor->id,
                'rejected_at' => now(),
                'reject_reason' => $reason,
                'updated_at' => now(),
            ]);

            $this->audit->log($actor->id, 'payroll.reject', 'payroll_period', $periodId,
                ['status' => $period->status], ['status' => 'draft', 'reason' => $reason]);
        });
    }

    /** Direksi: Verified -> Approved (periode terkunci). */
    public function approve(User $actor, int $periodId): void
    {
        $this->requireRole($actor, ['director']);

        DB::transaction(function () use ($actor, $periodId): void {
            $period = $this->lockedPeriod($periodId);
            $this->requireStatus($period, ['verified'], 'disetujui');
            $this->requireNotPreparer($actor, $period);
            $this->requireFreshInputs($period);

            if (config('payroll.require_distinct_approver', true)
                && (int) $period->verified_by === $actor->id) {
                throw new AuthorizationException('Pemisahan tugas: verifikator tidak boleh menyetujui periode yang sama.');
            }

            DB::table('payroll_periods')->where('id', $periodId)->update([
                'status' => 'approved', 'approved_by' => $actor->id,
                'locked_at' => now(), 'updated_at' => now(),
            ]);

            $this->audit->log($actor->id, 'payroll.approve', 'payroll_period', $periodId,
                ['status' => 'verified'], ['status' => 'approved']);
        });
    }

    /** Direksi: Approved -> Paid. */
    public function markPaid(User $actor, int $periodId): void
    {
        $this->requireRole($actor, ['director']);

        DB::transaction(function () use ($actor, $periodId): void {
            $period = $this->lockedPeriod($periodId);
            $this->requireStatus($period, ['approved'], 'ditandai Paid');

            DB::table('payroll_periods')->where('id', $periodId)->update([
                'status' => 'paid', 'paid_by' => $actor->id, 'paid_at' => now(), 'updated_at' => now(),
            ]);

            $this->audit->log($actor->id, 'payroll.paid', 'payroll_period', $periodId,
                ['status' => 'approved'], ['status' => 'paid']);
        });
    }

    /** Masukan tidak boleh berubah sejak perhitungan terakhir (data basi tidak boleh diverifikasi/disetujui). */
    private function requireFreshInputs(object $period): void
    {
        if ($period->inputs_fingerprint === null
            || ! hash_equals((string) $period->inputs_fingerprint, $this->fingerprint->forPeriod((int) $period->id))) {
            throw new \DomainException('Data masukan berubah sejak perhitungan terakhir. Hitung ulang payroll sebelum melanjutkan.');
        }
    }

    /** @param array<int, string> $roles */
    private function requireRole(User $actor, array $roles): void
    {
        if (! $actor->hasAnyRole($roles)) {
            throw new AuthorizationException('Peran Anda tidak berwenang melakukan aksi ini.');
        }
    }

    private function lockedPeriod(int $periodId): object
    {
        return DB::table('payroll_periods')->where('id', $periodId)->lockForUpdate()->first()
            ?? throw new \RuntimeException('Periode payroll tidak ditemukan.');
    }

    /** @param array<int, string> $allowed */
    private function requireStatus(object $period, array $allowed, string $verb): void
    {
        if (! in_array($period->status, $allowed, true)) {
            throw new \DomainException("Periode berstatus '{$period->status}' tidak dapat {$verb}.");
        }
    }

    /** Pemisahan tugas: yang membuat/menghitung periode tidak boleh memverifikasi atau menyetujui. */
    private function requireNotPreparer(User $actor, object $period): void
    {
        $preparers = array_map('intval', array_filter([$period->created_by, $period->calculated_by]));

        if (in_array($actor->id, $preparers, true)) {
            throw new AuthorizationException('Pemisahan tugas: pembuat/penghitung payroll tidak boleh memverifikasi atau menyetujui.');
        }
    }
}