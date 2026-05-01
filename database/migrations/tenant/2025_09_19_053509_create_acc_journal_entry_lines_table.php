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
        Schema::create('acc_journal_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('account_id'); // Cuenta contable
            
            // Montos
            $table->decimal('debit_amount', 15, 2)->default(0);
            $table->decimal('credit_amount', 15, 2)->default(0);
            
            // Descripción de la línea
            $table->text('description')->nullable();
            $table->string('reference')->nullable();
            
            // Terceros (opcional)
            $table->string('third_party_type')->nullable(); // 'customer', 'supplier', etc.
            $table->unsignedBigInteger('third_party_id')->nullable();
            
            // Centro de costo (opcional)
            $table->unsignedBigInteger('cost_center_id')->nullable();
            
            // Documento relacionado
            $table->string('document_type')->nullable();
            $table->string('document_number')->nullable();
            $table->date('document_date')->nullable();
            
            // Conciliación bancaria
            $table->boolean('is_reconciled')->default(false);
            $table->date('reconciled_date')->nullable();
            
            $table->json('additional_data')->nullable();
            $table->timestamps();
            
            // Foreign keys
            $table->foreign('journal_entry_id')->references('id')->on('acc_journal_entries')->onDelete('cascade');
            $table->foreign('account_id')->references('id')->on('acc_chart_accounts')->onDelete('restrict');
            
            // Índices
            $table->index(['journal_entry_id']);
            $table->index(['account_id']);
            $table->index(['third_party_type', 'third_party_id']);
            $table->index(['document_type', 'document_number']);
            $table->index(['is_reconciled']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('acc_journal_entry_lines');
    }
};
