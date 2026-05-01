<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class InvoiceItem extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'invoice_id',
        'product_id',
        'quantity',
        'unit_price',
        'subtotal',
        'discount_percentage',
        'discount_amount',
        'tax_rate',
        'tax_amount',
        'total_amount',
        'unit_measure',
        'description',
        'product_code',
        'product_name',
        'notes',
        'sort_order',
        'metadata',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'subtotal' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'sort_order' => 'integer',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'quantity' => 1,
        'unit_price' => 0,
        'subtotal' => 0,
        'discount_percentage' => 0,
        'discount_amount' => 0,
        'tax_rate' => 12.00,
        'tax_amount' => 0,
        'total_amount' => 0,
        'sort_order' => 0,
    ];

    // === RELACIONES ===
    
    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    // === SCOPES ===
    
    public function scopeByInvoice(Builder $query, int $invoiceId): Builder
    {
        return $query->where('invoice_id', $invoiceId);
    }

    public function scopeByProduct(Builder $query, int $productId): Builder
    {
        return $query->where('product_id', $productId);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeWithDiscount(Builder $query): Builder
    {
        return $query->where('discount_amount', '>', 0);
    }

    public function scopeTaxable(Builder $query): Builder
    {
        return $query->where('tax_rate', '>', 0);
    }

    // === ACCESSORS ===
    
    public function getFormattedSubtotalAttribute(): string
    {
        return 'Q' . number_format($this->subtotal, 2);
    }

    public function getFormattedTotalAttribute(): string
    {
        return 'Q' . number_format($this->total_amount, 2);
    }

    public function getFormattedUnitPriceAttribute(): string
    {
        return 'Q' . number_format($this->unit_price, 2);
    }

    public function getProductDisplayNameAttribute(): string
    {
        return $this->product ? $this->product->display_name : $this->product_name;
    }

    public function getEffectiveDiscountPercentageAttribute(): float
    {
        if ($this->subtotal <= 0) {
            return 0;
        }
        
        return ($this->discount_amount / $this->subtotal) * 100;
    }

    public function getEffectiveTaxRateAttribute(): float
    {
        $baseAmount = $this->subtotal - $this->discount_amount;
        
        if ($baseAmount <= 0) {
            return 0;
        }
        
        return ($this->tax_amount / $baseAmount) * 100;
    }

    public function getLineDescriptionAttribute(): string
    {
        $parts = [];
        
        if ($this->product_code) {
            $parts[] = "[{$this->product_code}]";
        }
        
        $parts[] = $this->product_display_name;
        
        if ($this->description && $this->description !== $this->product_name) {
            $parts[] = "- {$this->description}";
        }
        
        return implode(' ', $parts);
    }

    // === MÉTODOS AUXILIARES ===
    
    public function hasDiscount(): bool
    {
        return $this->discount_amount > 0;
    }

    public function isTaxable(): bool
    {
        return $this->tax_rate > 0;
    }

    public function isService(): bool
    {
        return $this->product && $this->product->isService();
    }

    public function isPhysicalProduct(): bool
    {
        return $this->product && $this->product->isPhysical();
    }

    // === MÉTODOS DE NEGOCIO ===
    
    public function calculateTotals(): void
    {
        // Calcular subtotal
        $this->subtotal = $this->quantity * $this->unit_price;
        
        // Aplicar descuento
        if ($this->discount_percentage > 0) {
            $this->discount_amount = ($this->subtotal * $this->discount_percentage) / 100;
        }
        
        // Base para impuestos (después del descuento)
        $taxableAmount = $this->subtotal - $this->discount_amount;
        
        // Calcular impuestos
        $this->tax_amount = ($taxableAmount * $this->tax_rate) / 100;
        
        // Total final
        $this->total_amount = $taxableAmount + $this->tax_amount;
        
        $this->save();
    }

    public function applyDiscount(float $percentage): void
    {
        $this->discount_percentage = $percentage;
        $this->calculateTotals();
    }

    public function applyFixedDiscount(float $amount): void
    {
        $this->discount_amount = min($amount, $this->subtotal);
        $this->discount_percentage = $this->subtotal > 0 ? 
                                     ($this->discount_amount / $this->subtotal) * 100 : 0;
        $this->calculateTotals();
    }

    public function updateQuantity(float $quantity): void
    {
        $this->quantity = $quantity;
        $this->calculateTotals();
    }

    public function updateUnitPrice(float $price): void
    {
        $this->unit_price = $price;
        $this->calculateTotals();
    }

    public function updateFromProduct(): void
    {
        if (!$this->product) {
            return;
        }

        // Actualizar datos del producto
        $updates = [
            'product_code' => $this->product->code,
            'product_name' => $this->product->name,
            'unit_measure' => $this->product->unit_measure,
        ];

        // Actualizar precio solo si no se ha establecido uno personalizado
        if (!$this->unit_price || $this->unit_price == 0) {
            $updates['unit_price'] = $this->product->sale_price;
        }

        // Actualizar tasa de impuesto basada en la categoría del producto
        if ($this->product->category && isset($this->product->category->tax_settings['default_tax_rate'])) {
            $updates['tax_rate'] = $this->product->category->tax_settings['default_tax_rate'];
        } elseif ($this->product->tax_exempt) {
            $updates['tax_rate'] = 0;
        }

        $this->update($updates);
        $this->calculateTotals();
    }

    public function createInventoryMovement(): void
    {
        // Solo crear movimiento para productos físicos
        if (!$this->isPhysicalProduct() || !$this->invoice->isSent()) {
            return;
        }

        Inventory::create([
            'type' => 'out',
            'product_id' => $this->product_id,
            'quantity' => $this->quantity,
            'unit_cost' => $this->product->cost_price ?? 0,
            'total_cost' => ($this->product->cost_price ?? 0) * $this->quantity,
            'document_type' => 'invoice',
            'document_id' => $this->invoice_id,
            'document_number' => $this->invoice->display_number,
            'customer_id' => $this->invoice->customer_id,
            'user_id' => $this->invoice->user_id,
            'reason' => "Venta - Factura: {$this->invoice->display_number}",
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        // Reducir stock del producto
        if ($this->product->manage_inventory) {
            $this->product->reduceStock($this->quantity, "invoice:{$this->invoice_id}");
        }
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($item) {
            if (empty($item->uuid)) {
                $item->uuid = Str::uuid();
            }

            // Asignar sort_order automáticamente
            if (!$item->sort_order && $item->invoice_id) {
                $maxOrder = static::where('invoice_id', $item->invoice_id)->max('sort_order') ?? 0;
                $item->sort_order = $maxOrder + 1;
            }

            // Obtener datos del producto si está disponible
            if ($item->product && !$item->product_name) {
                $item->product_code = $item->product->code;
                $item->product_name = $item->product->name;
                $item->unit_measure = $item->product->unit_measure;
                
                if (!$item->unit_price) {
                    $item->unit_price = $item->product->sale_price;
                }

                // Configurar impuestos
                if ($item->product->tax_exempt) {
                    $item->tax_rate = 0;
                } elseif ($item->product->category && 
                         isset($item->product->category->tax_settings['default_tax_rate'])) {
                    $item->tax_rate = $item->product->category->tax_settings['default_tax_rate'];
                }
            }
        });

        static::created(function ($item) {
            $item->calculateTotals();
            
            // Recalcular totales de la factura
            $item->invoice->calculateTotals();
        });

        static::updated(function ($item) {
            if ($item->isDirty(['quantity', 'unit_price', 'discount_percentage', 'discount_amount', 'tax_rate'])) {
                $item->calculateTotals();
                
                // Recalcular totales de la factura
                $item->invoice->calculateTotals();
            }
        });

        static::deleted(function ($item) {
            // Recalcular totales de la factura
            $item->invoice->calculateTotals();
        });
    }
}