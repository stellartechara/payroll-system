<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MSG = 'Parameter regulasi yang berlaku bagi periode terkunci tidak dapat diubah.';
    private const COLUMNS = ['layer_order', 'upper_limit', 'rate_bps', 'effective_from'];

    public function up(): void
    {
        Schema::table('payroll_items', function (Blueprint $table) {
            // JHT + JP karyawan: pengurang penghasilan bruto pada perhitungan PPh 21 masa pajak terakhir.
            $table->bigInteger('pension_employee')->default(0)->after('bpjs_company');
        });

        $this->backfillPension();

        Schema::create('tax_brackets', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('layer_order');
            $table->unsignedBigInteger('upper_limit')->nullable(); // null = lapisan terakhir, tanpa batas atas
            $table->unsignedSmallInteger('rate_bps');
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['effective_from', 'layer_order']);
        });

        $changed = implode(' OR ', array_map(fn ($c) => "NOT (OLD.`{$c}` <=> NEW.`{$c}`)", self::COLUMNS));

        $this->trigger('tax_brackets_guard_insert', 'INSERT', $this->locked('NEW.effective_from'));
        $this->trigger('tax_brackets_guard_update', 'UPDATE', "({$changed}) AND " . $this->locked('LEAST(OLD.effective_from, NEW.effective_from)'));
        $this->trigger('tax_brackets_guard_delete', 'DELETE', $this->locked('OLD.effective_from'));
    }

    public function down(): void
    {
        foreach (['insert', 'update', 'delete'] as $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS tax_brackets_guard_{$event}");
        }

        Schema::dropIfExists('tax_brackets');

        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropColumn('pension_employee');
        });
    }

    /**
     * Mengisi kolom turunan untuk hasil payroll yang sudah ada dari rincian JHT dan JP-nya.
     * Ini satu-satunya pembaruan data terkunci yang dibolehkan: nilai turunan baru, bukan koreksi angka.
     * Trigger penguncian dilepas sebentar lalu dipasang kembali (selalu, walaupun pengisian gagal).
     */
    private function backfillPension(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS payroll_items_lock_update');

        try {
            DB::update(
                "UPDATE payroll_items i SET i.pension_employee = COALESCE((
                    SELECT -SUM(l.amount) FROM payroll_item_lines l
                    WHERE l.item_id = i.id AND l.label IN ('JHT karyawan', 'JP karyawan')
                ), 0)"
            );
        } finally {
            $locked = "EXISTS (SELECT 1 FROM payroll_periods WHERE id = %s.period_id AND status IN ('approved','paid'))";
            $condition = sprintf($locked, 'OLD') . ' OR ' . sprintf($locked, 'NEW');

            DB::unprepared("CREATE TRIGGER payroll_items_lock_update BEFORE UPDATE ON payroll_items FOR EACH ROW
BEGIN
    IF {$condition} THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Periode payroll sudah terkunci (Approved/Paid).';
    END IF;
END");
        }
    }

    /** Ada periode Approved/Paid yang akhir bulannya sama dengan atau sesudah tanggal berlaku. */
    private function locked(string $dateExpr): string
    {
        return "EXISTS (SELECT 1 FROM payroll_periods p WHERE p.status IN ('approved','paid') "
            . "AND LAST_DAY(STR_TO_DATE(CONCAT(p.`year`,'-',p.`month`,'-01'),'%Y-%m-%d')) >= {$dateExpr})";
    }

    private function trigger(string $name, string $event, string $condition): void
    {
        $message = self::MSG;

        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON tax_brackets FOR EACH ROW
BEGIN
    IF {$condition} THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
    END IF;
END");
    }
};
