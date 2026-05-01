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
        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // 'pos', 'accounting', 'inventory'
            $table->string('display_name'); // 'Point of Sale', 'Accounting'
            $table->text('description')->nullable();
            $table->string('icon')->nullable(); // Icon for UI
            $table->string('color')->default('#6b7280'); // Color for UI
            $table->decimal('monthly_price', 10, 2)->default(0);
            $table->decimal('yearly_price', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('permissions')->nullable(); // Module specific permissions
            $table->json('settings')->nullable(); // Module configuration
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('modules');
    }
};
