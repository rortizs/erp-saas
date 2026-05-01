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
        Schema::create('acc_chart_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('account_code')->unique(); // Código de cuenta contable
            $table->string('account_name'); // Nombre de la cuenta
            $table->text('description')->nullable();
            
            // Jerarquía de cuentas
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->integer('level')->default(1); // Nivel en la jerarquía
            $table->string('full_code')->nullable(); // Código completo incluyendo padres
            
            // Tipo de cuenta
            $table->enum('account_type', [
                'asset', // Activo
                'liability', // Pasivo
                'equity', // Patrimonio
                'revenue', // Ingresos
                'expense', // Gastos
                'cost' // Costos
            ]);
            
            // Subtipos más específicos
            $table->enum('account_subtype', [
                'current_asset', 'fixed_asset', 'other_asset',
                'current_liability', 'long_term_liability',
                'capital', 'retained_earnings',
                'operating_revenue', 'other_revenue',
                'operating_expense', 'administrative_expense', 'financial_expense',
                'cost_of_sales'
            ])->nullable();
            
            // Naturaleza de la cuenta
            $table->enum('normal_balance', ['debit', 'credit']); // Saldo normal
            
            // Control
            $table->boolean('is_active')->default(true);
            $table->boolean('allow_posting')->default(true); // Permite movimientos directos
            $table->boolean('is_system')->default(false); // Cuenta del sistema
            
            // Configuración
            $table->boolean('requires_document')->default(false);
            $table->boolean('requires_third_party')->default(false);
            $table->json('additional_fields')->nullable();
            
            // Balance actual
            $table->decimal('current_balance', 15, 2)->default(0);
            $table->decimal('debit_balance', 15, 2)->default(0);
            $table->decimal('credit_balance', 15, 2)->default(0);
            
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            // Foreign key para jerarquía
            $table->foreign('parent_id')->references('id')->on('acc_chart_accounts')->onDelete('restrict');
            
            // Índices
            $table->index(['account_code']);
            $table->index(['account_name']);
            $table->index(['parent_id']);
            $table->index(['account_type']);
            $table->index(['account_subtype']);
            $table->index(['level']);
            $table->index(['is_active']);
            $table->index(['allow_posting']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('acc_chart_accounts');
    }
};
