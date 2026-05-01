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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_code')->unique();
            $table->string('name');
            $table->string('business_name')->nullable();
            $table->string('tax_id')->nullable(); // NIT, RFC, etc.
            $table->enum('customer_type', ['individual', 'business'])->default('individual');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('mobile')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->default('Guatemala');
            $table->string('postal_code')->nullable();
            $table->decimal('credit_limit', 15, 2)->default(0);
            $table->integer('payment_days')->default(0); // Días de crédito
            $table->enum('status', ['active', 'inactive', 'blocked'])->default('active');
            $table->date('birthdate')->nullable();
            $table->enum('gender', ['male', 'female', 'other'])->nullable();
            $table->json('additional_data')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            $table->index(['customer_code']);
            $table->index(['name']);
            $table->index(['tax_id']);
            $table->index(['status']);
            $table->index(['customer_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
