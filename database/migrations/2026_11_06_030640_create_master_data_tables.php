<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedBigInteger('base_salary');
            $table->unsignedBigInteger('fixed_allowance')->default(0);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('position_id')->constrained()->restrictOnDelete();
            $table->string('employee_number')->unique();
            $table->string('name');
            $table->date('join_date');
            $table->date('end_date')->nullable();
            $table->string('ptkp_status', 5);
            // Kolom sensitif: dienkripsi di level aplikasi (cast 'encrypted'), jadi bertipe text.
            $table->text('nik_ktp');
            $table->char('nik_ktp_hash', 64)->unique(); // blind index untuk cek duplikat
            $table->text('npwp')->nullable();
            $table->string('bank_name');
            $table->text('bank_account');
            $table->string('bank_holder');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('type', 10); // earning | deduction
            $table->boolean('is_taxable')->default(true);
            $table->boolean('in_bpjs_base')->default(false);
            $table->boolean('in_overtime_base')->default(false);
            $table->timestamps();
        });

        Schema::create('employee_components', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('component_id')->constrained('salary_components')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->primary(['employee_id', 'component_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->unique()
                ->constrained('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
        });
        Schema::dropIfExists('employee_components');
        Schema::dropIfExists('salary_components');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('positions');
    }
};