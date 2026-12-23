<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MSG = 'Periode payroll sudah terkunci (Approved/Paid).';

    public function up(): void
    {
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            // period_id = periode asal yang sudah terkunci; target_period_id = periode Draft tempat koreksi dibayarkan atau dipotong.
            $table->foreignId('target_period_id')->nullable()->after('period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->after('amount')->constrained('users')->nullOnDelete();
        });

        // Koreksi yang periode tujuannya sudah terkunci sudah dipakai dalam hasil payroll dan tidak boleh berubah.
        $locked = fn (string $row) => "({$row}.target_period_id IS NOT NULL AND EXISTS (SELECT 1 FROM payroll_periods "
            . "WHERE id = {$row}.target_period_id AND status IN ('approved','paid')))";

        $this->trigger('payroll_adjustments_lock_insert', 'INSERT', $locked('NEW'));
        $this->trigger('payroll_adjustments_lock_update', 'UPDATE', $locked('OLD') . ' OR ' . $locked('NEW'));
        $this->trigger('payroll_adjustments_lock_delete', 'DELETE', $locked('OLD'));
    }

    public function down(): void
    {
        foreach (['insert', 'update', 'delete'] as $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS payroll_adjustments_lock_{$event}");
        }

        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('target_period_id');
        });
    }

    private function trigger(string $name, string $event, string $condition): void
    {
        $message = self::MSG;

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON payroll_adjustments FOR EACH ROW
BEGIN
    IF {$condition} THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
    END IF;
END");
    }
};
