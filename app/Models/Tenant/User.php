<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes, HasRoles, HasApiTokens, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'name',
        'email',
        'email_verified_at',
        'password',
        'phone',
        'mobile_phone',
        'work_phone_ext',
        'personal_email',
        'avatar',
        'position',
        'employee_code',
        'salary',
        'hourly_rate',
        'hire_date',
        'birth_date',
        'gender',
        'marital_status',
        'national_id',
        'passport_number',
        'passport_expiry',
        'address',
        'emergency_contact',
        'emergency_phone',
        'emergency_contact_relationship',
        'emergency_contact_2',
        'emergency_phone_2',
        'emergency_contact_2_relationship',
        'branch_id',
        'department_id',
        'position_id',
        'supervisor_id',
        'employment_type',
        'work_schedule',
        'contract_end_date',
        'probation_end_date',
        'job_description',
        'benefits',
        'skills',
        'certifications',
        'education',
        'is_active',
        'last_login_at',
        'password_changed_at',
        'force_password_change',
        'account_locked_until',
        'failed_login_attempts',
        'deactivation_reason',
        'deactivated_at',
        'deactivated_by',
        'settings',
        'preferred_language',
        'timezone',
        'notification_preferences',
        'ui_preferences',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'hire_date' => 'date',
        'birth_date' => 'date',
        'passport_expiry' => 'date',
        'contract_end_date' => 'date',
        'probation_end_date' => 'date',
        'last_login_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'account_locked_until' => 'datetime',
        'deactivated_at' => 'datetime',
        'is_active' => 'boolean',
        'force_password_change' => 'boolean',
        'salary' => 'decimal:2',
        'hourly_rate' => 'decimal:2',
        'failed_login_attempts' => 'integer',
        'settings' => 'array',
        'benefits' => 'array',
        'skills' => 'array',
        'certifications' => 'array',
        'education' => 'array',
        'notification_preferences' => 'array',
        'ui_preferences' => 'array',
    ];

    /**
     * Relación con sucursal (de la base central)
     */
    public function branch(): BelongsTo
    {
        // Nota: Esta relación requerirá configuración especial para conectar con la DB central
        return $this->belongsTo(\App\Models\Branch::class);
    }

    /**
     * Relación con departamento
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Relación con posición/cargo
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * Relación con supervisor
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    /**
     * Relación con subordinados (usuarios que supervisa)
     */
    public function subordinates(): HasMany
    {
        return $this->hasMany(User::class, 'supervisor_id');
    }

    /**
     * Relación con usuario que lo desactivó
     */
    public function deactivatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    /**
     * Scope for active users only
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
    
    /**
     * Generate a unique employee code
     */
    public static function generateEmployeeCode(): string
    {
        $prefix = 'EMP';
        $tenantId = tenant('id');
        $tenantPrefix = strtoupper(substr($tenantId, 0, 3));
        
        do {
            $number = str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
            $code = "{$prefix}-{$tenantPrefix}-{$number}";
        } while (self::where('employee_code', $code)->exists());
        
        return $code;
    }
    
    /**
     * Obtener nombre completo
     */
    public function getFullNameAttribute(): string
    {
        return $this->name;
    }

    /**
     * Verificar si es administrador
     */
    public function isAdmin(): bool
    {
        return $this->hasRole('admin') || $this->hasRole('super-admin');
    }

    /**
     * Verificar si puede acceder a un módulo
     */
    public function canAccessModule(string $module): bool
    {
        return $this->can("access-{$module}") || $this->isAdmin();
    }

    /**
     * Scopes adicionales
     */
    public function scopeByDepartment(Builder $query, int $departmentId): void
    {
        $query->where('department_id', $departmentId);
    }

    public function scopeByPosition(Builder $query, int $positionId): void
    {
        $query->where('position_id', $positionId);
    }

    public function scopeBySupervisor(Builder $query, int $supervisorId): void
    {
        $query->where('supervisor_id', $supervisorId);
    }

    public function scopeByEmploymentType(Builder $query, string $type): void
    {
        $query->where('employment_type', $type);
    }

    public function scopeByWorkSchedule(Builder $query, string $schedule): void
    {
        $query->where('work_schedule', $schedule);
    }

    public function scopeAccountLocked(Builder $query): void
    {
        $query->where('account_locked_until', '>', now());
    }

    public function scopePasswordExpired(Builder $query): void
    {
        $query->where('force_password_change', true)
              ->orWhere('password_changed_at', '<', now()->subDays(90));
    }

    /**
     * Atributos computados
     */
    public function getFullContactAttribute(): array
    {
        return [
            'primary_email' => $this->email,
            'personal_email' => $this->personal_email,
            'phone' => $this->phone,
            'mobile_phone' => $this->mobile_phone,
            'work_phone_ext' => $this->work_phone_ext,
        ];
    }

    public function getEmergencyContactsAttribute(): array
    {
        $contacts = [];
        
        if ($this->emergency_contact) {
            $contacts[] = [
                'name' => $this->emergency_contact,
                'phone' => $this->emergency_phone,
                'relationship' => $this->emergency_contact_relationship,
                'priority' => 1,
            ];
        }
        
        if ($this->emergency_contact_2) {
            $contacts[] = [
                'name' => $this->emergency_contact_2,
                'phone' => $this->emergency_phone_2,
                'relationship' => $this->emergency_contact_2_relationship,
                'priority' => 2,
            ];
        }
        
        return $contacts;
    }

    public function getEmploymentStatusAttribute(): string
    {
        if (!$this->is_active) {
            return $this->deactivated_at ? 'inactivo' : 'deshabilitado';
        }
        
        if ($this->account_locked_until && $this->account_locked_until > now()) {
            return 'bloqueado';
        }
        
        if ($this->probation_end_date && $this->probation_end_date > now()) {
            return 'en_prueba';
        }
        
        if ($this->contract_end_date && $this->contract_end_date < now()->addMonths(3)) {
            return 'contrato_por_vencer';
        }
        
        return 'activo';
    }

    public function getCompensationSummaryAttribute(): array
    {
        return [
            'salary' => $this->salary,
            'hourly_rate' => $this->hourly_rate,
            'employment_type' => $this->employment_type,
            'work_schedule' => $this->work_schedule,
            'benefits' => $this->benefits ?? [],
        ];
    }

    /**
     * Métodos de utilidad
     */
    public function isAccountLocked(): bool
    {
        return $this->account_locked_until && $this->account_locked_until > now();
    }

    public function isPasswordExpired(): bool
    {
        if ($this->force_password_change) {
            return true;
        }
        
        if (!$this->password_changed_at) {
            return true; // Nunca cambió la contraseña
        }
        
        return $this->password_changed_at < now()->subDays(90);
    }

    public function isInProbation(): bool
    {
        return $this->probation_end_date && $this->probation_end_date > now();
    }

    public function isContractExpiringSoon(int $days = 30): bool
    {
        return $this->contract_end_date && 
               $this->contract_end_date <= now()->addDays($days);
    }

    public function lockAccount(int $minutes = 30, string $reason = null): void
    {
        $this->update([
            'account_locked_until' => now()->addMinutes($minutes),
            'deactivation_reason' => $reason,
        ]);
    }

    public function unlockAccount(): void
    {
        $this->update([
            'account_locked_until' => null,
            'failed_login_attempts' => 0,
        ]);
    }

    public function deactivate(string $reason, ?int $deactivatedBy = null): void
    {
        $this->update([
            'is_active' => false,
            'deactivated_at' => now(),
            'deactivation_reason' => $reason,
            'deactivated_by' => $deactivatedBy,
        ]);
        
        // Revocar todos los tokens activos
        $this->tokens()->delete();
    }

    public function reactivate(): void
    {
        $this->update([
            'is_active' => true,
            'deactivated_at' => null,
            'deactivation_reason' => null,
            'deactivated_by' => null,
            'account_locked_until' => null,
            'failed_login_attempts' => 0,
        ]);
    }

    public function forcePasswordChange(): void
    {
        $this->update([
            'force_password_change' => true,
        ]);
    }

    public function updatePassword(string $password): void
    {
        $this->update([
            'password' => bcrypt($password),
            'password_changed_at' => now(),
            'force_password_change' => false,
            'failed_login_attempts' => 0,
        ]);
    }

    /**
     * Validaciones de negocio
     */
    public function canBeDeactivated(): bool
    {
        // No se puede desactivar si es el único admin
        if ($this->hasRole('super-admin')) {
            $adminCount = static::whereHas('roles', function ($query) {
                $query->where('name', 'super-admin');
            })->where('is_active', true)->count();
            
            return $adminCount > 1;
        }
        
        return true;
    }

    public function canSupervise(User $user): bool
    {
        // No puede supervisarse a sí mismo
        if ($this->id === $user->id) {
            return false;
        }
        
        // No puede crear ciclos de supervisión
        $supervisor = $user->supervisor;
        while ($supervisor) {
            if ($supervisor->id === $this->id) {
                return false; // Ciclo detectado
            }
            $supervisor = $supervisor->supervisor;
        }
        
        return true;
    }

    /**
     * Método para obtener jerarquía de supervisión
     */
    public function getSupervisionHierarchy(): array
    {
        $hierarchy = [];
        $current = $this;
        
        while ($current->supervisor) {
            $current = $current->supervisor;
            $hierarchy[] = [
                'id' => $current->id,
                'name' => $current->name,
                'position' => $current->position->name ?? $current->position,
                'department' => $current->department->name ?? null,
            ];
        }
        
        return array_reverse($hierarchy);
    }

    /**
     * Obtener todos los subordinados directos e indirectos
     */
    public function getAllSubordinates(): Collection
    {
        $subordinates = collect();
        
        foreach ($this->subordinates as $subordinate) {
            $subordinates->push($subordinate);
            $subordinates = $subordinates->merge($subordinate->getAllSubordinates());
        }
        
        return $subordinates;
    }

    /**
     * Relaciones adicionales para ERP
     */
    public function createdCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'created_by');
    }

    public function createdSuppliers(): HasMany
    {
        return $this->hasMany(Supplier::class, 'created_by');
    }

    public function createdProducts(): HasMany
    {
        return $this->hasMany(Product::class, 'created_by');
    }

    public function posSales(): HasMany
    {
        return $this->hasMany(PosSale::class, 'user_id');
    }

    /**
     * Scopes adicionales para ERP
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $query->where(function ($q) use ($term) {
            $q->where('name', 'LIKE', "%{$term}%")
              ->orWhere('email', 'LIKE', "%{$term}%")
              ->orWhere('employee_code', 'LIKE', "%{$term}%")
              ->orWhere('phone', 'LIKE', "%{$term}%");
        });
    }

    public function scopeManagers(Builder $query): void
    {
        $query->whereHas('subordinates');
    }

    public function scopeByRole(Builder $query, string $role): void
    {
        $query->whereHas('roles', function ($q) use ($role) {
            $q->where('name', $role);
        });
    }

    /**
     * Métodos adicionales para el ERP
     */
    public function getDisplayNameAttribute(): string
    {
        $name = $this->name;
        if ($this->employee_code) {
            $name = "[{$this->employee_code}] {$name}";
        }
        return $name;
    }

    public function canManageUser(User $user): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        
        // Verificar si es supervisor directo o indirecto
        return $this->getAllSubordinates()->contains('id', $user->id);
    }

    public function getAccessibleModules(): array
    {
        $modules = [];
        
        // Lista de módulos básicos del ERP
        $erpModules = [
            'dashboard',
            'customers',
            'suppliers',
            'products',
            'inventory',
            'sales',
            'purchases',
            'accounting',
            'reports',
            'users',
            'settings'
        ];
        
        foreach ($erpModules as $module) {
            if ($this->canAccessModule($module)) {
                $modules[] = $module;
            }
        }
        
        return $modules;
    }

    /**
     * Eventos del modelo
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($user) {
            if (empty($user->uuid)) {
                $user->uuid = Str::uuid();
            }
            
            if (empty($user->employee_code)) {
                $user->employee_code = static::generateEmployeeCode();
            }
            
            // Valores por defecto
            if (is_null($user->is_active)) {
                $user->is_active = true;
            }
            
            if (is_null($user->force_password_change)) {
                $user->force_password_change = true;
            }
            
            if (empty($user->timezone)) {
                $user->timezone = config('app.timezone', 'America/Guatemala');
            }
            
            if (empty($user->preferred_language)) {
                $user->preferred_language = 'es';
            }
        });
    }
}
