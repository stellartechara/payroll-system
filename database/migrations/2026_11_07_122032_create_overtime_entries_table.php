<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LOCKED = "('approved','paid')";
    private const MSG = 'Periode payroll sudah terkunci (Approved/Paid).';

    public function up(): void
    {
        Schema::create('overtime_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->string('day_type', 10); // weekday | holiday
            $table->unsignedSmallInteger('minutes');
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']); // satu catatan per karyawan per hari
        });

        Schema::table('monthly_variables', function (Blueprint $table) {
            $table->dropColumn(['overtime_weekday_minutes', 'overtime_holiday_minutes']);
        });

        $locked = fn (string $row) => "EXISTS (SELECT 1 FROM payroll_periods WHERE id = {$row}.period_id AND status IN " . self::LOCKED . ')';

        $this->trigger('overtime_entries_lock_insert', 'INSERT', $locked('NEW'));
        $this->trigger('overtime_entries_lock_update', 'UPDATE', $locked('OLD') . ' OR ' . $locked('NEW'));
        $this->trigger('overtime_entries_lock_delete', 'DELETE', $locked('OLD'));
    }

    public function down(): void
    {
        foreach (['insert', 'update', 'delete'] as $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS overtime_entries_lock_{$event}");
        }

        Schema::dropIfExists('overtime_entries');

        Schema::table('monthly_variables', function (Blueprint $table) {
            $table->unsignedInteger('overtime_weekday_minutes')->default(0);
            $table->unsignedInteger('overtime_holiday_minutes')->default(0);
        });
    }

    private function trigger(string $name, string $event, string $condition): void
    {
        $message = self::MSG;

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON overtime_entries FOR EACH ROW
BEGIN
    IF {$condition} THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
    END IF;
END");
    }
};
