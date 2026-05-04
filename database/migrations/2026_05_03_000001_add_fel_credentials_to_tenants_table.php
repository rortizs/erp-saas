<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('fel_usuario_api')->nullable()->after('plan');
            $table->text('fel_llave_api')->nullable()->after('fel_usuario_api');
            $table->string('fel_usuario_firma')->nullable()->after('fel_llave_api');
            $table->text('fel_llave_firma')->nullable()->after('fel_usuario_firma');
            $table->string('fel_nit')->nullable()->after('fel_llave_firma');
            $table->string('fel_razon_social')->nullable()->after('fel_nit');
            $table->string('fel_nombre_comercial')->nullable()->after('fel_razon_social');
            $table->string('fel_direccion')->nullable()->after('fel_nombre_comercial');
            $table->string('fel_codigo_establecimiento', 10)->nullable()->after('fel_direccion');
            $table->string('fel_codigo_escenario', 5)->default('1')->after('fel_codigo_establecimiento');
            $table->string('fel_tipo_frase', 5)->default('1')->after('fel_codigo_escenario');
            $table->string('fel_afiliacion_iva', 10)->default('GEN')->after('fel_tipo_frase');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'fel_usuario_api', 'fel_llave_api',
                'fel_usuario_firma', 'fel_llave_firma',
                'fel_nit', 'fel_razon_social', 'fel_nombre_comercial', 'fel_direccion',
                'fel_codigo_establecimiento', 'fel_codigo_escenario',
                'fel_tipo_frase', 'fel_afiliacion_iva',
            ]);
        });
    }
};
