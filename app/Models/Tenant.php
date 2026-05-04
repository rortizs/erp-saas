<?php

namespace App\Models;

use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    protected $fillable = [
        'id',
        'plan',
        'data',
        'fel_usuario_api',
        'fel_llave_api',
        'fel_usuario_firma',
        'fel_llave_firma',
        'fel_nit',
        'fel_razon_social',
        'fel_nombre_comercial',
        'fel_direccion',
        'fel_codigo_establecimiento',
        'fel_codigo_escenario',
        'fel_tipo_frase',
        'fel_afiliacion_iva',
    ];

    protected $casts = [
        'data' => 'array',
    ];

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'plan',
        ];
    }

    /**
     * Get the modules that belong to this tenant
     */
    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(Module::class, 'tenant_modules')
            ->withPivot([
                'is_active',
                'activated_at',
                'expires_at',
                'trial_ends_at', 
                'price_paid',
                'billing_cycle',
                'module_settings'
            ])
            ->withTimestamps();
    }

    /**
     * Get active modules for this tenant
     */
    public function activeModules()
    {
        return $this->modules()->wherePivot('is_active', true);
    }

    /**
     * Check if tenant has specific module
     */
    public function hasModule(string $moduleName): bool
    {
        return $this->activeModules()
            ->where('name', $moduleName)
            ->exists();
    }

    /**
     * Check if tenant has access to module (active or in trial)
     */
    public function hasAccessToModule(string $moduleName): bool
    {
        $module = $this->modules()
            ->where('name', $moduleName)
            ->first();

        if (!$module) {
            return false;
        }

        $pivot = $module->pivot;
        
        // Check if active
        if ($pivot->is_active) {
            return true;
        }

        // Check if in trial period
        if ($pivot->trial_ends_at && now() <= $pivot->trial_ends_at) {
            return true;
        }

        return false;
    }

    /**
     * Activate a module for this tenant
     */
    public function activateModule(string $moduleName, array $options = []): void
    {
        $module = Module::where('name', $moduleName)->first();
        
        if (!$module) {
            throw new \Exception("Module {$moduleName} not found");
        }

        $this->modules()->syncWithoutDetaching([
            $module->id => array_merge([
                'is_active' => true,
                'activated_at' => now(),
            ], $options)
        ]);
    }

    /**
     * Deactivate a module for this tenant
     */
    public function deactivateModule(string $moduleName): void
    {
        $module = Module::where('name', $moduleName)->first();
        
        if (!$module) {
            return;
        }

        $this->modules()->updateExistingPivot($module->id, [
            'is_active' => false,
        ]);
    }
}
