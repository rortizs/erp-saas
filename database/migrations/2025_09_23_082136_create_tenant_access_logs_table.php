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
        Schema::create('tenant_access_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_email')->nullable();
            $table->json('user_roles')->nullable();
            $table->string('request_method', 10);
            $table->text('request_path');
            $table->text('request_url')->nullable();
            $table->string('request_ip', 45)->index();
            $table->text('user_agent')->nullable();
            $table->string('route_name')->nullable();
            $table->json('route_parameters')->nullable();
            $table->string('result', 50)->index(); // access_granted, access_denied, etc.
            $table->boolean('success')->index();
            $table->string('reason')->nullable(); // insufficient_permissions, inactive_user, etc.
            $table->json('required_permissions')->nullable();
            $table->json('required_roles')->nullable();
            $table->json('user_permissions')->nullable();
            $table->decimal('processing_time_ms', 8, 2)->nullable();
            $table->string('session_id')->nullable();
            $table->string('tenant_database')->nullable();
            $table->json('additional_data')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
            
            // Índices compuestos para queries frecuentes
            $table->index(['tenant_id', 'success', 'occurred_at']);
            $table->index(['user_id', 'success', 'occurred_at']);
            $table->index(['tenant_id', 'result', 'occurred_at']);
            $table->index(['request_ip', 'success', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_access_logs');
    }
};
