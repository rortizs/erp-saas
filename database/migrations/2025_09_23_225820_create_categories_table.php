<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * CATEGORÍAS DE PRODUCTOS - Sistema jerárquico para clasificación
     */
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('UUID único para referencias externas');
            
            // === INFORMACIÓN BÁSICA ===
            $table->string('code', 50)->unique()->comment('Código único de la categoría');
            $table->string('name', 200)->comment('Nombre de la categoría');
            $table->string('slug', 250)->unique()->comment('URL amigable generada del nombre');
            $table->text('description')->nullable()->comment('Descripción detallada de la categoría');
            
            // === JERARQUÍA ===
            $table->foreignId('parent_id')->nullable()->constrained('categories')->onDelete('restrict')->comment('Categoría padre');
            $table->tinyInteger('level')->unsigned()->default(1)->comment('Nivel en la jerarquía (1-9)');
            $table->string('path', 500)->nullable()->comment('Ruta completa en la jerarquía');
            
            // === CONFIGURACIÓN VISUAL ===
            $table->string('icon', 100)->nullable()->comment('Icono para la interfaz');
            $table->string('color', 7)->nullable()->comment('Color hexadecimal para la categoría');
            $table->string('image')->nullable()->comment('Imagen representativa de la categoría');
            
            // === CONFIGURACIÓN DE NEGOCIO ===
            $table->boolean('is_active')->default(true)->comment('Categoría activa para uso');
            $table->boolean('is_featured')->default(false)->comment('Categoría destacada');
            $table->boolean('requires_serial_number')->default(false)->comment('Productos requieren número de serie');
            $table->boolean('requires_batch_tracking')->default(false)->comment('Productos requieren control por lotes');
            $table->boolean('requires_expiry_date')->default(false)->comment('Productos requieren fecha de vencimiento');
            $table->boolean('is_taxable')->default(true)->comment('Productos gravados con impuestos');
            
            // === CONFIGURACIONES ADICIONALES ===
            $table->json('tax_settings')->nullable()->comment('Configuraciones fiscales específicas');
            $table->json('inventory_settings')->nullable()->comment('Configuraciones de inventario');
            $table->json('pricing_settings')->nullable()->comment('Configuraciones de precios');
            $table->json('metadata')->nullable()->comment('Metadatos adicionales');
            
            // === ORDEN Y MÉTRICAS ===
            $table->integer('sort_order')->default(0)->comment('Orden de visualización');
            $table->unsignedInteger('products_count')->default(0)->comment('Contador de productos');
            
            // === AUDITORÍA ===
            $table->unsignedBigInteger('created_by')->nullable()->comment('Usuario que creó');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('Usuario que actualizó');
            $table->timestamps();
            $table->softDeletes();
            
            // === ÍNDICES ===
            $table->index(['parent_id', 'level']);
            $table->index(['is_active', 'deleted_at']);
            $table->index(['is_featured']);
            $table->index(['sort_order']);
            $table->index(['code']);
            $table->index(['slug']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
