<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Product extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'code',
        'sku',
        'barcode',
        'name',
        'slug',
        'description',
        'short_description',
        'brand',
        'model',
        'type', // product, service, digital
        'status', // active, inactive, discontinued
        'cost_price',
        'sale_price',
        'wholesale_price',
        'min_price',
        'max_price',
        'profit_margin',
        'manage_inventory',
        'current_stock',
        'min_stock',
        'max_stock',
        'reorder_point',
        'unit_measure',
        'unit_cost',
        'category_id',
        'supplier_id',
        'tax_rate',
        'tax_exempt',
        'requires_serial_number',
        'requires_batch_tracking',
        'requires_expiry_date',
        'has_variants',
        'is_featured',
        'is_digital',
        'download_limit',
        'download_expiry_days',
        'image_path',
        'gallery',
        'weight',
        'length',
        'width',
        'height',
        'volume',
        'color',
        'size',
        'material',
        'warranty_months',
        'tags',
        'metadata',
        'additional_data',
        'sort_order',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'cost_price' => 'decimal:4',
        'sale_price' => 'decimal:4',
        'wholesale_price' => 'decimal:4',
        'min_price' => 'decimal:4',
        'max_price' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'profit_margin' => 'decimal:2',
        'current_stock' => 'decimal:4',
        'min_stock' => 'decimal:4',
        'max_stock' => 'decimal:4',
        'reorder_point' => 'decimal:4',
        'tax_rate' => 'decimal:2',
        'weight' => 'decimal:3',
        'length' => 'decimal:2',
        'width' => 'decimal:2',
        'height' => 'decimal:2',
        'volume' => 'decimal:3',
        'warranty_months' => 'integer',
        'download_limit' => 'integer',
        'download_expiry_days' => 'integer',
        'sort_order' => 'integer',
        'manage_inventory' => 'boolean',
        'tax_exempt' => 'boolean',
        'requires_serial_number' => 'boolean',
        'requires_batch_tracking' => 'boolean',
        'requires_expiry_date' => 'boolean',
        'has_variants' => 'boolean',
        'is_featured' => 'boolean',
        'is_digital' => 'boolean',
        'gallery' => 'array',
        'tags' => 'array',
        'metadata' => 'array',
        'additional_data' => 'array',
    ];

    protected $attributes = [
        'type' => 'product',
        'status' => 'active',
        'manage_inventory' => true,
        'tax_exempt' => false,
        'requires_serial_number' => false,
        'requires_batch_tracking' => false,
        'requires_expiry_date' => false,
        'has_variants' => false,
        'is_featured' => false,
        'is_digital' => false,
        'current_stock' => 0,
        'min_stock' => 0,
        'max_stock' => 0,
        'reorder_point' => 0,
        'profit_margin' => 0,
        'download_limit' => 0,
        'download_expiry_days' => 0,
        'warranty_months' => 0,
        'sort_order' => 0,
    ];

    // === RELACIONES ===
    
    /**
     * Relación con categoría
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Relación con proveedor
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Relación con items de ventas
     */
    public function salesItems(): HasMany
    {
        return $this->hasMany(PosSalesItem::class);
    }

    /**
     * Usuario que creó el producto
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Usuario que actualizó el producto
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // === SCOPES ===
    
    /**
     * Scope para productos activos
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope para productos con inventario
     */
    public function scopeWithInventory(Builder $query): Builder
    {
        return $query->where('manage_inventory', true);
    }

    /**
     * Scope para productos destacados
     */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope para productos físicos
     */
    public function scopePhysical(Builder $query): Builder
    {
        return $query->where('type', 'product');
    }

    /**
     * Scope para servicios
     */
    public function scopeServices(Builder $query): Builder
    {
        return $query->where('type', 'service');
    }

    /**
     * Scope para productos digitales
     */
    public function scopeDigital(Builder $query): Builder
    {
        return $query->where('type', 'digital');
    }

    /**
     * Scope para productos con stock bajo
     */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('manage_inventory', true)
                    ->whereRaw('current_stock <= min_stock');
    }

    /**
     * Scope para productos en punto de reorden
     */
    public function scopeNeedReorder(Builder $query): Builder
    {
        return $query->where('manage_inventory', true)
                    ->whereRaw('current_stock <= reorder_point');
    }

    /**
     * Scope para búsqueda de productos
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(function ($q) use ($term) {
            $q->where('name', 'LIKE', "%{$term}%")
              ->orWhere('sku', 'LIKE', "%{$term}%")
              ->orWhere('barcode', 'LIKE', "%{$term}%")
              ->orWhere('code', 'LIKE', "%{$term}%")
              ->orWhere('brand', 'LIKE', "%{$term}%")
              ->orWhere('model', 'LIKE', "%{$term}%")
              ->orWhere('description', 'LIKE', "%{$term}%");
        });
    }

    /**
     * Scope para productos por categoría
     */
    public function scopeInCategory(Builder $query, int $categoryId): Builder
    {
        return $query->where('category_id', $categoryId);
    }

    // === ACCESSORS ===
    
    public function getFullNameAttribute(): string
    {
        return $this->brand ? "{$this->brand} {$this->name}" : $this->name;
    }

    public function getDisplayNameAttribute(): string
    {
        $name = $this->full_name;
        if ($this->code) {
            $name = "[{$this->code}] {$name}";
        }
        return $name;
    }

    public function getFormattedPriceAttribute(): string
    {
        return 'Q' . number_format($this->sale_price, 2);
    }

    public function getStockStatusAttribute(): string
    {
        if (!$this->manage_inventory) {
            return 'unlimited';
        }
        
        if ($this->current_stock <= 0) {
            return 'out_of_stock';
        }
        
        if ($this->current_stock <= $this->min_stock) {
            return 'low_stock';
        }
        
        if ($this->current_stock <= $this->reorder_point) {
            return 'reorder_needed';
        }
        
        return 'in_stock';
    }

    public function getProfitAmountAttribute(): float
    {
        return $this->sale_price - $this->cost_price;
    }

    public function getCalculatedProfitMarginAttribute(): float
    {
        if ($this->cost_price <= 0) {
            return 0;
        }
        
        return (($this->sale_price - $this->cost_price) / $this->cost_price) * 100;
    }

    // === MÉTODOS AUXILIARES ===
    
    /**
     * Verificar si es producto físico
     */
    public function isPhysical(): bool
    {
        return $this->type === 'product';
    }

    /**
     * Verificar si es servicio
     */
    public function isService(): bool
    {
        return $this->type === 'service';
    }

    /**
     * Verificar si es producto digital
     */
    public function isDigital(): bool
    {
        return $this->type === 'digital';
    }

    /**
     * Verificar si tiene stock suficiente
     */
    public function hasStock($quantity = 1): bool
    {
        if (!$this->manage_inventory) {
            return true;
        }
        
        return $this->current_stock >= $quantity;
    }

    /**
     * Verificar si necesita reorden
     */
    public function needsReorder(): bool
    {
        if (!$this->manage_inventory) {
            return false;
        }
        
        return $this->current_stock <= $this->reorder_point;
    }

    /**
     * Verificar si el stock está bajo
     */
    public function isLowStock(): bool
    {
        if (!$this->manage_inventory) {
            return false;
        }
        
        return $this->current_stock <= $this->min_stock;
    }

    /**
     * Precio con descuento
     */
    public function getPriceWithDiscount($discountPercentage = 0): float
    {
        $discount = ($this->sale_price * $discountPercentage) / 100;
        return $this->sale_price - $discount;
    }

    /**
     * Agregar stock
     */
    public function addStock(float $quantity, string $reason = 'adjustment'): void
    {
        if ($this->manage_inventory) {
            $this->increment('current_stock', $quantity);
        }
    }

    /**
     * Reducir stock
     */
    public function reduceStock(float $quantity, string $reason = 'sale'): void
    {
        if ($this->manage_inventory) {
            $this->decrement('current_stock', $quantity);
        }
    }

    /**
     * Actualizar precio con margen
     */
    public function updatePriceWithMargin(float $costPrice, float $marginPercentage): void
    {
        $salePrice = $costPrice * (1 + ($marginPercentage / 100));
        
        $this->update([
            'cost_price' => $costPrice,
            'sale_price' => $salePrice,
            'profit_margin' => $marginPercentage,
        ]);
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            if (empty($product->uuid)) {
                $product->uuid = Str::uuid();
            }
            
            if (empty($product->code)) {
                $product->code = static::generateUniqueCode();
            }
            
            if (empty($product->slug)) {
                $product->slug = static::generateUniqueSlug($product->name);
            }
        });

        static::updating(function ($product) {
            if ($product->isDirty('name') && empty($product->slug)) {
                $product->slug = static::generateUniqueSlug($product->name);
            }
        });
    }

    protected static function generateUniqueCode(): string
    {
        $prefix = 'PRD';
        $maxAttempts = 1000;
        
        for ($i = 0; $i < $maxAttempts; $i++) {
            $code = $prefix . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT);
            
            if (!static::where('code', $code)->exists()) {
                return $code;
            }
        }
        
        return $prefix . time() . rand(10, 99);
    }

    protected static function generateUniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $originalSlug = $slug;
        $counter = 1;

        while (static::where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }
}
