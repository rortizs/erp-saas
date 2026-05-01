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
        Schema::create('pos_sales_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pos_sale_id');
            $table->unsignedBigInteger('product_id');
            
            // Información del producto al momento de la venta
            $table->string('product_sku');
            $table->string('product_name');
            $table->text('product_description')->nullable();
            
            // Cantidades y precios
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 15, 4); // Precio unitario
            $table->decimal('cost_price', 15, 4); // Precio de costo al momento de la venta
            $table->decimal('subtotal', 15, 2); // quantity * unit_price
            
            // Descuentos por item
            $table->decimal('discount_percentage', 5, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('discounted_subtotal', 15, 2); // subtotal - discount_amount
            
            // Impuestos
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('total', 15, 2); // discounted_subtotal + tax_amount
            
            // Información adicional
            $table->string('unit_measure')->default('UND');
            $table->json('product_attributes')->nullable(); // Variaciones, colores, tallas, etc.
            $table->text('notes')->nullable();
            
            // Tracking
            $table->boolean('is_refunded')->default(false);
            $table->decimal('refunded_quantity', 15, 4)->default(0);
            $table->datetime('refunded_at')->nullable();
            
            $table->timestamps();
            
            // Foreign keys
            $table->foreign('pos_sale_id')->references('id')->on('pos_sales')->onDelete('cascade');
            $table->foreign('product_id')->references('id')->on('products')->onDelete('restrict');
            
            // Índices
            $table->index(['pos_sale_id']);
            $table->index(['product_id']);
            $table->index(['product_sku']);
            $table->index(['is_refunded']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pos_sales_items');
    }
};
