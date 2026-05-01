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
        Schema::create('chart_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique()->comment('Código único de la cuenta contable');
            $table->string('name', 200)->comment('Nombre de la cuenta');
            $table->text('description')->nullable()->comment('Descripción de la cuenta');
            $table->enum('type', [
                'asset',        // Activo
                'liability',    // Pasivo
                'equity',       // Patrimonio
                'revenue',      // Ingresos
                'expense',      // Gastos
                'cost',         // Costos
                'result'        // Resultado
            ])->comment('Tipo de cuenta contable');
            $table->tinyInteger('level')->unsigned()->comment('Nivel en la jerarquía (1-9) para permitir control detallado');
            $table->foreignId('parent_id')->nullable()->constrained('chart_accounts')->onDelete('restrict')->comment('Cuenta padre en la jerarquía');
            $table->boolean('is_active')->default(true)->comment('Si la cuenta está activa');
            $table->json('settings')->nullable()->comment('Configuraciones adicionales de la cuenta');
            
            // Índices
            $table->index(['type', 'level']);
            $table->index(['parent_id']);
            $table->index(['is_active']);
            $table->index(['code']);
            
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chart_accounts');
    }
};
