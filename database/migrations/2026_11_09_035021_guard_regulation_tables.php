<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MSG = 'Parameter regulasi yang berlaku bagi periode terkunci tidak dapat diubah.';

    /** tabel => kolom yang bermakna (updated_at/created_at sengaja tidak termasuk) */
    private const TABLES = [
        'regulation_parameters' => ['key', 'value', 'effective_from'],
        'ter_rates' => ['category', 'min_gross', 'max_gross', 'rate_bps', 'effective_from'],
        'overtime_multipliers' => ['day_type', 'work_pattern', 'tier_order', 'tier_minutes', 'multiplier_x100', 'effective_from'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $columns) {
            $changed = implode(' OR ', array_map(fn ($c) => "NOT (OLD.`{$c}` <=> NEW.`{$c}`)", $columns));

            $this->trigger("{$table}_guard_insert", 'INSERT', $table, $this->locked('NEW.effective_from'));
            $this->trigger("{$table}_guard_update", 'UPDATE', $table,
                "({$changed}) AND " . $this->locked('LEAST(OLD.effective_from, NEW.effective_from)'));
            $this->trigger("{$table}_guard_delete", 'DELETE', $table, $this->locked('OLD.effective_from'));
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            foreach (['insert', 'update', 'delete'] as $event) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_guard_{$event}");
            }
        }
    }

    /** Ada periode Approved/Paid yang akhir bulannya sama dengan atau sesudah tanggal berlaku. */
    private function locked(string $dateExpr): string
    {
        return "EXISTS (SELECT 1 FROM payroll_periods p WHERE p.status IN ('approved','paid') "
            . "AND LAST_DAY(STR_TO_DATE(CONCAT(p.`year`,'-',p.`month`,'-01'),'%Y-%m-%d')) >= {$dateExpr})";
    }

    private function trigger(string $name, string $event, string $table, string $condition): void
    {
        $message = self::MSG;

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW
BEGIN
    IF {$condition} THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
    END IF;
END");
    }
};
