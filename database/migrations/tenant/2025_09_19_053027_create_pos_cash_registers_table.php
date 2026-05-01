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
        Schema::create('pos_cash_registers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('user_id'); // Cajero asignado
            
            // Control de caja
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->decimal('current_balance', 15, 2)->default(0);
            $table->decimal('total_sales', 15, 2)->default(0);
            $table->decimal('total_cash', 15, 2)->default(0);
            $table->decimal('total_cards', 15, 2)->default(0);
            $table->decimal('total_other', 15, 2)->default(0);
            
            // Control de turno
            $table->datetime('opened_at')->nullable();
            $table->datetime('closed_at')->nullable();
            $table->enum('status', ['closed', 'open', 'suspended'])->default('closed');
            
            // Cierre de caja
            $table->decimal('expected_amount', 15, 2)->nullable();
            $table->decimal('actual_amount', 15, 2)->nullable();
            $table->decimal('difference', 15, 2)->nullable();
            $table->text('closing_notes')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            
            $table->json('additional_data')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            
            $table->index(['branch_id']);
            $table->index(['user_id']);
            $table->index(['status']);
            $table->index(['code']);
            $table->index(['is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pos_cash_registers');
    }
};
