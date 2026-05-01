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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique(); // Código del producto
            $table->string('barcode')->nullable()->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->enum('type', ['product', 'service', 'combo'])->default('product');
            $table->enum('status', ['active', 'inactive', 'discontinued'])->default('active');
            
            // Precios
            $table->decimal('cost_price', 15, 4)->default(0); // Precio de costo
            $table->decimal('sale_price', 15, 4)->default(0); // Precio de venta
            $table->decimal('wholesale_price', 15, 4)->nullable(); // Precio mayorista
            $table->decimal('min_price', 15, 4)->nullable(); // Precio mínimo
            $table->boolean('manage_inventory')->default(true);
            
            // Inventario
            $table->decimal('current_stock', 15, 4)->default(0);
            $table->decimal('min_stock', 15, 4)->default(0);
            $table->decimal('max_stock', 15, 4)->nullable();
            $table->string('unit_measure')->default('UND'); // Unidad de medida
            
            // Categoría y proveedor
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            
            // Impuestos
            $table->decimal('tax_rate', 5, 2)->default(12.00); // IVA por defecto
            $table->boolean('tax_exempt')->default(false);
            
            // Imágenes y archivos
            $table->string('image_path')->nullable();
            $table->json('gallery')->nullable(); // Array de imágenes
            
            // Medidas y peso
            $table->decimal('weight', 8, 3)->nullable();
            $table->decimal('length', 8, 2)->nullable();
            $table->decimal('width', 8, 2)->nullable();
            $table->decimal('height', 8, 2)->nullable();
            
            $table->json('additional_data')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            $table->index(['sku']);
            $table->index(['name']);
            $table->index(['barcode']);
            $table->index(['type']);
            $table->index(['status']);
            $table->index(['category_id']);
            $table->index(['supplier_id']);
            $table->index(['manage_inventory']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
