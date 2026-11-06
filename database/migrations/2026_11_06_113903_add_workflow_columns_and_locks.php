<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LOCKED = "('approved','paid')";
    private const MSG = 'Periode payroll sudah terkunci (Approved/Paid).';

    private const TRIGGERS = [
        'payroll_items_lock_insert', 'payroll_items_lock_update', 'payroll_items_lock_delete',
        'monthly_variables_lock_insert', 'monthly_variables_lock_update', 'monthly_variables_lock_delete',
        'payroll_item_lines_lock_insert', 'payroll_item_lines_lock_update', 'payroll_item_lines_lock_delete',
        'payroll_periods_lock_update', 'payroll_periods_lock_delete',
        'audit_logs_append_only_update', 'audit_logs_append_only_delete',
    ];

    public function up(): void
    {
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->foreignId('calculated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('reject_reason')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        $periodLocked = fn (string $row) => "EXISTS (SELECT 1 FROM payroll_periods WHERE id = {$row}.period_id AND status IN " . self::LOCKED . ')';
        $lineLocked = fn (string $row) => "EXISTS (SELECT 1 FROM payroll_items i JOIN payroll_periods p ON p.id = i.period_id WHERE i.id = {$row}.item_id AND p.status IN " . self::LOCKED . ')';

        $targets = [
            'payroll_items' => $periodLocked,
            'monthly_variables' => $periodLocked,
            'payroll_item_lines' => $lineLocked,
        ];

        foreach ($targets as $table => $locked) {
            $this->trigger("{$table}_lock_insert", 'INSERT', $table, $locked('NEW'));
            $this->trigger("{$table}_lock_update", 'UPDATE', $table, $locked('OLD') . ' OR ' . $locked('NEW'));
            $this->trigger("{$table}_lock_delete", 'DELETE', $table, $locked('OLD'));
        }

        // Periode terkunci: status tidak boleh mundur dan tahun/bulan tidak boleh diubah.
        // Approved hanya boleh maju ke Paid. Koreksi lewat payroll_adjustments (FR-16).
        $this->trigger('payroll_periods_lock_update', 'UPDATE', 'payroll_periods',
            "OLD.status IN " . self::LOCKED . " AND ("
            . "(OLD.status = 'paid' AND NEW.status <> 'paid') "
            . "OR (OLD.status = 'approved' AND NEW.status NOT IN " . self::LOCKED . ") "
            . "OR NEW.year <> OLD.year OR NEW.month <> OLD.month)");
        $this->trigger('payroll_periods_lock_delete', 'DELETE', 'payroll_periods',
            'OLD.status IN ' . self::LOCKED);

        // Audit log append-only (NFR-02).
        $this->trigger('audit_logs_append_only_update', 'UPDATE', 'audit_logs', '1 = 1', 'Audit log bersifat append-only.');
        $this->trigger('audit_logs_append_only_delete', 'DELETE', 'audit_logs', '1 = 1', 'Audit log bersifat append-only.');
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $name) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        }

        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('calculated_by');
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropConstrainedForeignId('paid_by');
            $table->dropColumn(['calculated_at', 'rejected_at', 'reject_reason']);
        });
    }

    private function trigger(string $name, string $event, string $table, string $condition, string $message = self::MSG): void
    {
        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW
BEGIN
    IF {$condition} THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
    END IF;
END");
    }
};