<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('acc_periods', function (Blueprint $table) {
            $table->id();
            $table->string('period_code')->unique(); // Ej: "2025-01"
            $table->string('period_name'); // Ej: "Enero 2025"
            $table->integer('year'); // 2025
            $table->integer('month'); // 1-12
            
            // Fechas del período
            $table->date('start_date');
            $table->date('end_date');
            
            // Control del período
            $table->enum('status', [
                'open', // Abierto para movimientos
                'closed', // Cerrado
                'locked' // Bloqueado definitivamente
            ])->default('open');
            
            // Fechas de control
            $table->datetime('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->datetime('locked_at')->nullable();
            $table->unsignedBigInteger('locked_by')->nullable();
            
            // Totales del período
            $table->decimal('total_debits', 15, 2)->default(0);
            $table->decimal('total_credits', 15, 2)->default(0);
            $table->integer('total_entries')->default(0);
            
            // Configuración
            $table->boolean('is_adjustment_period')->default(false); // Período de ajustes
            $table->json('settings')->nullable();
            
            $table->timestamps();
            $table->softDeletes();
            
            // Índices
            $table->index(['period_code']);
            $table->index(['year', 'month']);
            $table->index(['status']);
            $table->index(['start_date', 'end_date']);
            $table->unique(['year', 'month']); // Un período por mes/año
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('acc_periods');
    }
};
