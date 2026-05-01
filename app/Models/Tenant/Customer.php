<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Customer extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'code',
        'type', // individual, business
        'first_name',
        'last_name',
        'business_name',
        'email',
        'phone',
        'mobile',
        'document_type', // dpi, nit, pasaporte
        'document_number',
        'nit',
        'address',
        'address_2',
        'city',
        'state',
        'postal_code',
        'country',
        'birth_date',
        'gender',
        'credit_limit',
        'credit_days',
        'current_balance',
        'total_purchases',
        'last_purchase_date',
        'discount_percentage',
        'price_list_id',
        'payment_terms',
        'tax_exempt',
        'tax_id',
        'is_active',
        'notes',
        'emergency_contact_name',
        'emergency_contact_phone',
        'metadata',
        'tags',
        'source', // pos, web, import, manual
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'last_purchase_date' => 'datetime',
        'credit_limit' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'total_purchases' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'credit_days' => 'integer',
        'is_active' => 'boolean',
        'tax_exempt' => 'boolean',
        'metadata' => 'array',
        'tags' => 'array',
    ];

    protected $attributes = [
        'type' => 'individual',
        'document_type' => 'dpi',
        'credit_limit' => 0,
        'credit_days' => 0,
        'current_balance' => 0,
        'total_purchases' => 0,
        'discount_percentage' => 0,
        'is_active' => true,
        'tax_exempt' => false,
        'country' => 'Guatemala',
        'source' => 'manual',
    ];

    // === RELACIONES ===
    
    public function sales()
    {
        return $this->hasMany(PosSale::class);
    }

    public function activeSales()
    {
        return $this->sales()->where('status', 'completed');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // === SCOPES ===
    
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeIndividuals(Builder $query): Builder
    {
        return $query->where('type', 'individual');
    }

    public function scopeBusinesses(Builder $query): Builder
    {
        return $query->where('type', 'business');
    }

    public function scopeWithCredit(Builder $query): Builder
    {
        return $query->where('credit_limit', '>', 0);
    }

    public function scopeWithDebt(Builder $query): Builder
    {
        return $query->where('current_balance', '>', 0);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(function ($q) use ($term) {
            $q->where('first_name', 'LIKE', "%{$term}%")
              ->orWhere('last_name', 'LIKE', "%{$term}%")
              ->orWhere('business_name', 'LIKE', "%{$term}%")
              ->orWhere('email', 'LIKE', "%{$term}%")
              ->orWhere('phone', 'LIKE', "%{$term}%")
              ->orWhere('document_number', 'LIKE', "%{$term}%")
              ->orWhere('code', 'LIKE', "%{$term}%");
        });
    }

    // === ACCESSORS ===
    
    public function getFullNameAttribute(): string
    {
        if ($this->type === 'business') {
            return $this->business_name;
        }
        
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getDisplayNameAttribute(): string
    {
        $name = $this->full_name;
        if ($this->code) {
            $name = "[{$this->code}] {$name}";
        }
        return $name;
    }

    public function getAvailableCreditAttribute(): float
    {
        return max(0, $this->credit_limit - $this->current_balance);
    }

    public function getFullAddressAttribute(): string
    {
        $parts = array_filter([
            $this->address,
            $this->address_2,
            $this->city,
            $this->state,
            $this->postal_code,
            $this->country
        ]);
        
        return implode(', ', $parts);
    }

    // === MÉTODOS AUXILIARES ===
    
    public function isIndividual(): bool
    {
        return $this->type === 'individual';
    }

    public function isBusiness(): bool
    {
        return $this->type === 'business';
    }

    public function hasCredit(): bool
    {
        return $this->credit_limit > 0;
    }

    public function hasDebt(): bool
    {
        return $this->current_balance > 0;
    }

    public function canPurchase(float $amount): bool
    {
        if (!$this->hasCredit()) {
            return true; // Sin límite de crédito
        }
        
        return ($this->current_balance + $amount) <= $this->credit_limit;
    }

    public function addPurchase(float $amount): void
    {
        $this->increment('total_purchases', $amount);
        $this->update(['last_purchase_date' => now()]);
    }

    public function addDebt(float $amount): void
    {
        $this->increment('current_balance', $amount);
    }

    public function payDebt(float $amount): void
    {
        $this->decrement('current_balance', min($amount, $this->current_balance));
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($customer) {
            if (empty($customer->uuid)) {
                $customer->uuid = Str::uuid();
            }
            
            if (empty($customer->code)) {
                $customer->code = static::generateUniqueCode();
            }
        });
    }

    protected static function generateUniqueCode(): string
    {
        $prefix = 'CUS';
        $maxAttempts = 1000;
        
        for ($i = 0; $i < $maxAttempts; $i++) {
            $code = $prefix . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT);
            
            if (!static::where('code', $code)->exists()) {
                return $code;
            }
        }
        
        // Fallback con timestamp si no encuentra uno único
        return $prefix . time() . rand(10, 99);
    }
}
