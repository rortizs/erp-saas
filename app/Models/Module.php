<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Module extends Model
{
    protected $fillable = [
        'name',
        'display_name',
        'description',
        'icon',
        'color',
        'monthly_price',
        'yearly_price',
        'is_active',
        'permissions',
        'settings',
        'sort_order',
    ];

    protected $casts = [
        'permissions' => 'array',
        'settings' => 'array',
        'monthly_price' => 'decimal:2',
        'yearly_price' => 'decimal:2',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Get the tenants that have this module
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_modules')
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
     * Scope for active modules
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get formatted price for display
     */
    public function getFormattedMonthlyPriceAttribute(): string
    {
        return '$' . number_format($this->monthly_price, 2);
    }

    public function getFormattedYearlyPriceAttribute(): string  
    {
        return '$' . number_format($this->yearly_price, 2);
    }
}
