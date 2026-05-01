<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * TABLA USERS COMPLETA Y ROBUSTA PARA ERP
     * Esta migración crea la tabla users con todos los campos necesarios
     * para un sistema ERP empresarial desde el inicio.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            // === CAMPOS BÁSICOS ===
            $table->id();
            $table->uuid('uuid')->unique()->comment('UUID único para referencias externas');
            
            // === INFORMACIÓN PERSONAL BÁSICA ===
            $table->string('first_name', 100)->comment('Primer nombre');
            $table->string('last_name', 100)->comment('Apellidos');
            $table->string('name', 200)->nullable()->comment('Nombre completo (se generará automáticamente)');
            $table->string('display_name', 100)->nullable()->comment('Nombre para mostrar en la interfaz');
            $table->string('username', 50)->unique()->nullable()->comment('Nombre de usuario único');
            
            // === INFORMACIÓN DE CONTACTO ===
            $table->string('email', 150)->unique()->comment('Email principal de trabajo');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('personal_email', 150)->nullable()->comment('Email personal');
            $table->string('phone', 20)->nullable()->comment('Teléfono principal');
            $table->string('mobile_phone', 20)->nullable()->comment('Teléfono móvil');
            $table->string('work_phone', 20)->nullable()->comment('Teléfono de trabajo');
            $table->string('work_phone_ext', 10)->nullable()->comment('Extensión telefónica');
            
            // === INFORMACIÓN PERSONAL EXTENDIDA ===
            $table->date('birth_date')->nullable()->comment('Fecha de nacimiento');
            $table->enum('gender', ['M', 'F', 'Other'])->nullable()->comment('Género');
            $table->string('marital_status', 20)->nullable()->comment('Estado civil');
            $table->string('national_id', 50)->nullable()->unique()->comment('Cédula o ID nacional');
            $table->string('tax_id', 50)->nullable()->comment('NIT o identificación fiscal');
            $table->string('passport_number', 50)->nullable()->comment('Número de pasaporte');
            $table->date('passport_expiry')->nullable()->comment('Fecha de vencimiento del pasaporte');
            $table->string('nationality', 50)->nullable()->comment('Nacionalidad');
            
            // === INFORMACIÓN DE DIRECCIÓN ===
            $table->text('address')->nullable()->comment('Dirección completa');
            $table->string('city', 100)->nullable()->comment('Ciudad');
            $table->string('state', 100)->nullable()->comment('Estado/Departamento');
            $table->string('country', 100)->default('Guatemala')->comment('País');
            $table->string('postal_code', 20)->nullable()->comment('Código postal');
            
            // === REFERENCIAS ORGANIZACIONALES ===
            // Nota: Las foreign keys se agregarán después que existan las tablas referenciadas
            $table->unsignedBigInteger('company_id')->nullable()->comment('ID de la empresa');
            $table->unsignedBigInteger('branch_id')->nullable()->comment('ID de la sucursal');
            $table->unsignedBigInteger('department_id')->nullable()->comment('ID del departamento');
            $table->unsignedBigInteger('position_id')->nullable()->comment('ID del puesto');
            $table->unsignedBigInteger('supervisor_id')->nullable()->comment('ID del supervisor directo');
            
            // === INFORMACIÓN LABORAL ===
            $table->string('employee_code', 50)->nullable()->unique()->comment('Código de empleado');
            $table->date('hire_date')->nullable()->comment('Fecha de contratación');
            $table->date('start_date')->nullable()->comment('Fecha de inicio de funciones');
            $table->enum('employment_type', [
                'full_time',    // Tiempo completo
                'part_time',    // Medio tiempo
                'contract',     // Contrato
                'intern',       // Practicante
                'consultant',   // Consultor
                'temporary'     // Temporal
            ])->default('full_time')->comment('Tipo de empleo');
            
            $table->enum('employment_status', [
                'active',       // Activo
                'inactive',     // Inactivo
                'suspended',    // Suspendido
                'terminated',   // Terminado
                'resigned',     // Renunciado
                'retired'       // Jubilado
            ])->default('active')->comment('Estado laboral');
            
            $table->enum('work_schedule', [
                'standard',     // Estándar (8-5)
                'flexible',     // Horario flexible
                'remote',       // Remoto
                'hybrid',       // Híbrido
                'shift',        // Por turnos
                'custom'        // Personalizado
            ])->default('standard')->comment('Tipo de horario');
            
            $table->date('contract_end_date')->nullable()->comment('Fecha fin de contrato');
            $table->date('probation_end_date')->nullable()->comment('Fecha fin de período de prueba');
            $table->text('job_description')->nullable()->comment('Descripción del puesto');
            
            // === COMPENSACIÓN Y BENEFICIOS ===
            $table->decimal('salary', 12, 2)->nullable()->comment('Salario mensual');
            $table->decimal('hourly_rate', 8, 2)->nullable()->comment('Tarifa por hora');
            $table->enum('currency', ['GTQ', 'USD', 'EUR'])->default('GTQ')->comment('Moneda del salario');
            $table->json('benefits')->nullable()->comment('Beneficios adicionales (JSON)');
            $table->json('allowances')->nullable()->comment('Bonificaciones y asignaciones (JSON)');
            
            // === CONTACTOS DE EMERGENCIA ===
            $table->string('emergency_contact', 100)->nullable()->comment('Contacto de emergencia 1');
            $table->string('emergency_phone', 20)->nullable()->comment('Teléfono de emergencia 1');
            $table->string('emergency_contact_relationship', 50)->nullable()->comment('Relación contacto emergencia 1');
            $table->string('emergency_contact_2', 100)->nullable()->comment('Contacto de emergencia 2');
            $table->string('emergency_phone_2', 20)->nullable()->comment('Teléfono de emergencia 2');
            $table->string('emergency_contact_2_relationship', 50)->nullable()->comment('Relación contacto emergencia 2');
            
            // === INFORMACIÓN PROFESIONAL ===
            $table->json('skills')->nullable()->comment('Habilidades técnicas y profesionales (JSON)');
            $table->json('certifications')->nullable()->comment('Certificaciones (JSON)');
            $table->json('education')->nullable()->comment('Educación formal (JSON)');
            $table->json('languages')->nullable()->comment('Idiomas que maneja (JSON)');
            
            // === CONFIGURACIONES DE USUARIO ===
            $table->string('preferred_language', 5)->default('es')->comment('Idioma preferido de la interfaz');
            $table->string('timezone', 50)->default('America/Guatemala')->comment('Zona horaria');
            $table->json('notification_preferences')->nullable()->comment('Preferencias de notificaciones (JSON)');
            $table->json('ui_preferences')->nullable()->comment('Preferencias de interfaz (JSON)');
            $table->json('settings')->nullable()->comment('Configuraciones adicionales del usuario (JSON)');
            
            // === SEGURIDAD Y AUTENTICACIÓN ===
            $table->string('password')->comment('Contraseña hasheada');
            $table->timestamp('password_changed_at')->nullable()->comment('Última vez que cambió la contraseña');
            $table->boolean('force_password_change')->default(false)->comment('Forzar cambio de contraseña en próximo login');
            $table->boolean('two_factor_enabled')->default(false)->comment('Autenticación de dos factores habilitada');
            $table->text('two_factor_secret')->nullable()->comment('Secreto para 2FA');
            $table->json('two_factor_recovery_codes')->nullable()->comment('Códigos de recuperación 2FA');
            
            // === CONTROL DE ACCESO ===
            $table->boolean('is_active')->default(true)->comment('Usuario activo en el sistema');
            $table->boolean('can_login')->default(true)->comment('Puede iniciar sesión');
            $table->timestamp('account_locked_until')->nullable()->comment('Cuenta bloqueada hasta');
            $table->integer('failed_login_attempts')->default(0)->comment('Intentos fallidos de login');
            $table->timestamp('last_login_at')->nullable()->comment('Último inicio de sesión');
            $table->ipAddress('last_login_ip')->nullable()->comment('IP del último login');
            $table->text('last_login_user_agent')->nullable()->comment('User agent del último login');
            
            // === AUDITORÍA Y DESACTIVACIÓN ===
            $table->text('deactivation_reason')->nullable()->comment('Razón de desactivación');
            $table->timestamp('deactivated_at')->nullable()->comment('Fecha de desactivación');
            $table->unsignedBigInteger('deactivated_by')->nullable()->comment('Usuario que desactivó');
            
            // === CAMPOS DE AUDITORÍA ===
            $table->unsignedBigInteger('created_by')->nullable()->comment('Usuario que creó el registro');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('Usuario que actualizó el registro');
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
            
            // === ÍNDICES PARA OPTIMIZACIÓN ===
            $table->index(['company_id']);
            $table->index(['branch_id']);
            $table->index(['department_id']);
            $table->index(['position_id']);
            $table->index(['supervisor_id']);
            $table->index(['employment_status']);
            $table->index(['employment_type']);
            $table->index(['is_active', 'deleted_at']);
            $table->index(['can_login']);
            $table->index(['email_verified_at']);
            $table->index(['hire_date']);
            $table->index(['employee_code']);
            $table->index(['national_id']);
            $table->index(['created_at']);
        });

        // === TABLAS AUXILIARES ===
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
