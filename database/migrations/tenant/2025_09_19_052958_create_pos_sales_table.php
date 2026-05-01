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
        Schema::create('pos_sales', function (Blueprint $table) {
            $table->id();
            $table->string('sale_number')->unique(); // Número de venta
            $table->datetime('sale_date');
            
            // Relaciones
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('user_id'); // Vendedor
            $table->unsignedBigInteger('cash_register_id')->nullable();
            
            // Montos
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('change_amount', 15, 2)->default(0);
            
            // Descuentos
            $table->decimal('discount_percentage', 5, 2)->default(0);
            $table->string('discount_reason')->nullable();
            
            // Métodos de pago
            $table->enum('payment_method', ['cash', 'card', 'transfer', 'credit', 'mixed'])->default('cash');
            $table->json('payment_details')->nullable(); // Detalles de pagos múltiples
            
            // Estado y tipo
            $table->enum('status', ['draft', 'completed', 'cancelled', 'refunded'])->default('draft');
            $table->enum('sale_type', ['pos', 'credit', 'quote', 'order'])->default('pos');
            
            // Facturación
            $table->boolean('is_invoiced')->default(false);
            $table->string('invoice_number')->nullable();
            $table->datetime('invoice_date')->nullable();
            
            // Observaciones
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            
            // Tracking
            $table->json('additional_data')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->datetime('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            
            $table->timestamps();
            $table->softDeletes();
            
            // Índices
            $table->index(['sale_number']);
            $table->index(['sale_date']);
            $table->index(['customer_id']);
            $table->index(['branch_id']);
            $table->index(['user_id']);
            $table->index(['status']);
            $table->index(['sale_type']);
            $table->index(['is_invoiced']);
            $table->index(['payment_method']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pos_sales');
    }
};
