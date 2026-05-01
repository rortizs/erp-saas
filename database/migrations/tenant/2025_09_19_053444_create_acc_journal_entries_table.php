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
        Schema::create('acc_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_number')->unique(); // Número de asiento
            $table->date('entry_date'); // Fecha del asiento
            $table->string('reference')->nullable(); // Referencia externa
            $table->text('description'); // Descripción del asiento
            
            // Relaciones
            $table->unsignedBigInteger('period_id'); // Período contable
            $table->unsignedBigInteger('branch_id'); // Sucursal
            $table->unsignedBigInteger('user_id'); // Usuario que creó
            
            // Origen del asiento
            $table->enum('entry_type', [
                'manual', // Manual
                'sale', // Venta
                'purchase', // Compra
                'payment', // Pago
                'receipt', // Cobro
                'adjustment', // Ajuste
                'closing' // Cierre
            ])->default('manual');
            
            $table->string('source_type')->nullable(); // Tipo de documento origen
            $table->unsignedBigInteger('source_id')->nullable(); // ID del documento origen
            
            // Montos
            $table->decimal('total_debit', 15, 2)->default(0);
            $table->decimal('total_credit', 15, 2)->default(0);
            
            // Estado y control
            $table->enum('status', ['draft', 'posted', 'cancelled'])->default('draft');
            $table->datetime('posted_at')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            
            // Reversión
            $table->boolean('is_reversed')->default(false);
            $table->unsignedBigInteger('reversed_entry_id')->nullable();
            $table->datetime('reversed_at')->nullable();
            $table->unsignedBigInteger('reversed_by')->nullable();
            
            $table->json('additional_data')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            // Índices
            $table->index(['entry_number']);
            $table->index(['entry_date']);
            $table->index(['period_id']);
            $table->index(['branch_id']);
            $table->index(['entry_type']);
            $table->index(['status']);
            $table->index(['source_type', 'source_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('acc_journal_entries');
    }
};
