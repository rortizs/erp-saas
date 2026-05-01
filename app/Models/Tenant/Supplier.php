<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Supplier extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'code',
        'type', // individual, business
        'first_name',
        'last_name',
        'business_name',
        'contact_person',
        'email',
        'phone',
        'mobile',
        'website',
        'document_type', // dpi, nit, pasaporte
        'document_number',
        'nit',
        'tax_id',
        'address',
        'address_2',
        'city',
        'state',
        'postal_code',
        'country',
        'payment_terms', // contado, 15_dias, 30_dias, 60_dias
        'credit_limit',
        'current_balance',
        'total_purchases',
        'last_purchase_date',
        'discount_percentage',
        'delivery_time_days',
        'minimum_order_amount',
        'is_active',
        'is_preferred',
        'quality_rating', // 1-5
        'delivery_rating', // 1-5
        'service_rating', // 1-5
        'bank_name',
        'bank_account',
        'bank_account_type',
        'notes',
        'internal_notes',
        'tags',
        'metadata',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'last_purchase_date' => 'datetime',
        'credit_limit' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'total_purchases' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'minimum_order_amount' => 'decimal:2',
        'delivery_time_days' => 'integer',
        'quality_rating' => 'integer',
        'delivery_rating' => 'integer',
        'service_rating' => 'integer',
        'is_active' => 'boolean',
        'is_preferred' => 'boolean',
        'tags' => 'array',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'type' => 'business',
        'document_type' => 'nit',
        'payment_terms' => 'contado',
        'credit_limit' => 0,
        'current_balance' => 0,
        'total_purchases' => 0,
        'discount_percentage' => 0,
        'delivery_time_days' => 7,
        'minimum_order_amount' => 0,
        'is_active' => true,
        'is_preferred' => false,
        'quality_rating' => 5,
        'delivery_rating' => 5,
        'service_rating' => 5,
        'country' => 'Guatemala',
    ];

    // === RELACIONES ===
    
    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function activeProducts()
    {
        return $this->products()->where('status', 'active');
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

    public function scopePreferred(Builder $query): Builder
    {
        return $query->where('is_preferred', true);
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

    public function scopeTopRated(Builder $query, int $minRating = 4): Builder
    {
        return $query->where('quality_rating', '>=', $minRating)
                    ->where('delivery_rating', '>=', $minRating)
                    ->where('service_rating', '>=', $minRating);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(function ($q) use ($term) {
            $q->where('first_name', 'LIKE', "%{$term}%")
              ->orWhere('last_name', 'LIKE', "%{$term}%")
              ->orWhere('business_name', 'LIKE', "%{$term}%")
              ->orWhere('contact_person', 'LIKE', "%{$term}%")
              ->orWhere('email', 'LIKE', "%{$term}%")
              ->orWhere('phone', 'LIKE', "%{$term}%")
              ->orWhere('document_number', 'LIKE', "%{$term}%")
              ->orWhere('nit', 'LIKE', "%{$term}%")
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

    public function getContactInfoAttribute(): string
    {
        $parts = [];
        
        if ($this->contact_person && $this->type === 'business') {
            $parts[] = "Contacto: {$this->contact_person}";
        }
        
        if ($this->phone) {
            $parts[] = "Tel: {$this->phone}";
        }
        
        if ($this->email) {
            $parts[] = "Email: {$this->email}";
        }
        
        return implode(' | ', $parts);
    }

    public function getAverageRatingAttribute(): float
    {
        return round((
            $this->quality_rating + 
            $this->delivery_rating + 
            $this->service_rating
        ) / 3, 1);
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

    public function isHighQuality(): bool
    {
        return $this->average_rating >= 4;
    }

    public function canOrder(float $amount): bool
    {
        // Verificar monto mínimo
        if ($amount < $this->minimum_order_amount) {
            return false;
        }
        
        // Verificar límite de crédito si aplica
        if ($this->hasCredit()) {
            return ($this->current_balance + $amount) <= $this->credit_limit;
        }
        
        return true;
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

    public function updateRating(int $quality, int $delivery, int $service): void
    {
        $this->update([
            'quality_rating' => max(1, min(5, $quality)),
            'delivery_rating' => max(1, min(5, $delivery)),
            'service_rating' => max(1, min(5, $service)),
        ]);
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($supplier) {
            if (empty($supplier->uuid)) {
                $supplier->uuid = Str::uuid();
            }
            
            if (empty($supplier->code)) {
                $supplier->code = static::generateUniqueCode();
            }
        });
    }

    protected static function generateUniqueCode(): string
    {
        $prefix = 'SUP';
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
