<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regulation_parameters', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->string('value');
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['key', 'effective_from']);
        });

        Schema::create('ter_rates', function (Blueprint $table) {
            $table->id();
            $table->char('category', 1);
            $table->unsignedBigInteger('min_gross');
            $table->unsignedBigInteger('max_gross')->nullable(); // null = tanpa batas atas
            $table->unsignedSmallInteger('rate_bps');
            $table->date('effective_from');
            $table->timestamps();
            $table->index(['category', 'effective_from']);
        });

        Schema::create('overtime_multipliers', function (Blueprint $table) {
            $table->id();
            $table->string('day_type', 10);      // weekday | holiday
            $table->string('work_pattern', 1);   // 5 | 6
            $table->unsignedTinyInteger('tier_order');
            $table->unsignedInteger('tier_minutes')->nullable(); // null = sisanya
            $table->unsignedSmallInteger('multiplier_x100');
            $table->date('effective_from');
            $table->timestamps();
            $table->index(['day_type', 'work_pattern', 'effective_from']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64);
            $table->string('entity', 64);
            $table->string('entity_id', 64)->nullable();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['entity', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('overtime_multipliers');
        Schema::dropIfExists('ter_rates');
        Schema::dropIfExists('regulation_parameters');
    }
};