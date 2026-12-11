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
        Schema::create('thr_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('holiday_date');                            // tanggal hari raya keagamaan acuan
            $table->unsignedTinyInteger('service_months');           // masa kerja (bulan penuh) pada tanggal itu
            $table->unsignedBigInteger('wage_basis');                // gaji pokok + tunjangan tetap
            $table->unsignedBigInteger('computed_amount');           // usulan sistem menurut Permenaker 6/2016
            $table->unsignedBigInteger('amount');                    // yang benar-benar dibayarkan
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['period_id', 'employee_id']);
        });

        $locked = fn (string $row) => "EXISTS (SELECT 1 FROM payroll_periods WHERE id = {$row}.period_id AND status IN ('approved','paid'))";

        $this->trigger('thr_payments_lock_insert', 'INSERT', $locked('NEW'));
        $this->trigger('thr_payments_lock_update', 'UPDATE', $locked('OLD') . ' OR ' . $locked('NEW'));
        $this->trigger('thr_payments_lock_delete', 'DELETE', $locked('OLD'));
    }

    public function down(): void
    {
        foreach (['insert', 'update', 'delete'] as $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS thr_payments_lock_{$event}");
        }

        Schema::dropIfExists('thr_payments');
    }

    private function trigger(string $name, string $event, string $condition): void
    {
        $message = self::MSG;

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON thr_payments FOR EACH ROW
BEGIN
    IF {$condition} THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
    END IF;
END");
    }
};
