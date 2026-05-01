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
        Schema::create('pos_inventory', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('branch_id');
            
            // Stock actual por sucursal
            $table->decimal('current_stock', 15, 4)->default(0);
            $table->decimal('reserved_stock', 15, 4)->default(0); // Stock reservado en ventas
            $table->decimal('available_stock', 15, 4)->default(0); // current - reserved
            
            // Control de ubicación
            $table->string('location')->nullable(); // Pasillo, estante, etc.
            $table->string('batch_number')->nullable(); // Número de lote
            $table->date('expiry_date')->nullable(); // Fecha de vencimiento
            
            // Precios por sucursal (pueden diferir)
            $table->decimal('cost_price', 15, 4)->nullable();
            $table->decimal('sale_price', 15, 4)->nullable();
            
            // Alertas
            $table->decimal('min_stock_alert', 15, 4)->default(0);
            $table->decimal('max_stock_alert', 15, 4)->nullable();
            
            // Control de movimientos
            $table->datetime('last_movement_date')->nullable();
            $table->string('last_movement_type')->nullable(); // 'sale', 'purchase', 'adjustment'
            
            $table->json('additional_data')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            // Foreign keys
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            
            // Unique constraint: un producto por sucursal
            $table->unique(['product_id', 'branch_id']);
            
            // Índices
            $table->index(['product_id']);
            $table->index(['branch_id']);
            $table->index(['current_stock']);
            $table->index(['available_stock']);
            $table->index(['expiry_date']);
            $table->index(['batch_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pos_inventory');
    }
};
