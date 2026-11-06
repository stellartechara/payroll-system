<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 12)->default('draft'); // draft|verified|approved|paid
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        Schema::create('monthly_variables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('overtime_weekday_minutes')->default(0);
            $table->unsignedInteger('overtime_holiday_minutes')->default(0);
            $table->unsignedBigInteger('bonus')->default(0);
            $table->unsignedBigInteger('penalty')->default(0);
            $table->unsignedBigInteger('cash_advance')->default(0);
            $table->timestamps();
            $table->unique(['period_id', 'employee_id']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->bigInteger('gross_cash');
            $table->bigInteger('gross_tax');
            $table->bigInteger('bpjs_employee');
            $table->bigInteger('bpjs_company');
            $table->bigInteger('pph21');
            $table->bigInteger('other_deductions')->default(0);
            $table->bigInteger('take_home_pay');
            $table->json('params_snapshot'); // parameter dan versi aturan yang dipakai
            $table->timestamps();
            $table->unique(['period_id', 'employee_id']);
        });

        Schema::create('payroll_item_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('payroll_items')->cascadeOnDelete();
            $table->foreignId('component_id')->nullable()->constrained('salary_components')->nullOnDelete();
            $table->string('label');
            $table->bigInteger('amount');
            $table->timestamps();
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('payroll_periods')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->text('reason');
            $table->bigInteger('amount'); // boleh negatif (koreksi kurang bayar/lebih bayar)
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payroll_item_lines');
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('monthly_variables');
        Schema::dropIfExists('payroll_periods');
    }
};