<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MSG = 'Saldo awal pajak sudah dipakai oleh periode yang terkunci dan tidak dapat diubah.';

    public function up(): void
    {
        Schema::create('tax_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('through_month');          // bulan terakhir yang dicakup (1 sampai 11)
            $table->unsignedTinyInteger('months');                 // jumlah masa pajak ber-penghasilan yang dicakup
            $table->unsignedBigInteger('gross_tax_total');         // total bruto pajak bulan-bulan itu
            $table->unsignedBigInteger('pension_total');           // total iuran JHT + JP karyawan
            $table->unsignedBigInteger('pph21_withheld_total');    // total PPh 21 yang sudah dipotong
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'year']);
        });

        // Saldo awal "terpakai" bila PPh 21 masa pajak terakhir karyawan itu pada tahun tersebut sudah disetujui.
        $used = fn (string $row) => 'EXISTS (SELECT 1 FROM payroll_items i JOIN payroll_periods p ON p.id = i.period_id '
            . "WHERE i.employee_id = {$row}.employee_id AND p.`year` = {$row}.`year` AND p.status IN ('approved','paid') "
            . "AND JSON_UNQUOTE(JSON_EXTRACT(i.params_snapshot, '\$.pph21_method')) = 'annual')";

        $this->trigger('tax_opening_balances_guard_insert', 'INSERT', $used('NEW'));
        $this->trigger('tax_opening_balances_guard_update', 'UPDATE', $used('OLD') . ' OR ' . $used('NEW'));
        $this->trigger('tax_opening_balances_guard_delete', 'DELETE', $used('OLD'));
    }

    public function down(): void
    {
        foreach (['insert', 'update', 'delete'] as $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS tax_opening_balances_guard_{$event}");
        }

        Schema::dropIfExists('tax_opening_balances');
    }

    private function trigger(string $name, string $event, string $condition): void
    {
        $message = self::MSG;

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON tax_opening_balances FOR EACH ROW
BEGIN
    IF {$condition} THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
    END IF;
END");
    }
};
