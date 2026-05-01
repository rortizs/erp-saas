<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class PurchaseItem extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'purchase_id',
        'product_id',
        'quantity',
        'unit_price',
        'subtotal',
        'tax_rate',
        'tax_amount',
        'discount_percentage',
        'discount_amount',
        'total_amount',
        'received_quantity',
        'pending_quantity',
        'unit_measure',
        'description',
        'product_code',
        'product_name',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_price' => 'decimal:4',
        'subtotal' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'received_quantity' => 'decimal:4',
        'pending_quantity' => 'decimal:4',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'quantity' => 0,
        'unit_price' => 0,
        'subtotal' => 0,
        'tax_rate' => 12.00,
        'tax_amount' => 0,
        'discount_percentage' => 0,
        'discount_amount' => 0,
        'total_amount' => 0,
        'received_quantity' => 0,
        'pending_quantity' => 0,
    ];

    // === RELACIONES ===
    
    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    // === SCOPES ===
    
    public function scopeByPurchase(Builder $query, int $purchaseId): Builder
    {
        return $query->where('purchase_id', $purchaseId);
    }

    public function scopeByProduct(Builder $query, int $productId): Builder
    {
        return $query->where('product_id', $productId);
    }

    public function scopePendingReceive(Builder $query): Builder
    {
        return $query->where('pending_quantity', '>', 0);
    }

    public function scopeFullyReceived(Builder $query): Builder
    {
        return $query->where('pending_quantity', '<=', 0);
    }

    public function scopePartiallyReceived(Builder $query): Builder
    {
        return $query->where('received_quantity', '>', 0)
                    ->where('pending_quantity', '>', 0);
    }

    // === ACCESSORS ===
    
    public function getReceivingStatusAttribute(): string
    {
        if ($this->received_quantity <= 0) {
            return 'pending';
        } elseif ($this->received_quantity >= $this->quantity) {
            return 'complete';
        } else {
            return 'partial';
        }
    }

    public function getReceivingPercentageAttribute(): float
    {
        if ($this->quantity <= 0) {
            return 0;
        }
        
        return min(100, ($this->received_quantity / $this->quantity) * 100);
    }

    public function getFormattedSubtotalAttribute(): string
    {
        return 'Q' . number_format($this->subtotal, 2);
    }

    public function getFormattedTotalAttribute(): string
    {
        return 'Q' . number_format($this->total_amount, 2);
    }

    public function getProductDisplayNameAttribute(): string
    {
        return $this->product ? $this->product->display_name : $this->product_name;
    }

    // === MÉTODOS AUXILIARES ===
    
    public function isPendingReceive(): bool
    {
        return $this->pending_quantity > 0;
    }

    public function isFullyReceived(): bool
    {
        return $this->pending_quantity <= 0;
    }

    public function isPartiallyReceived(): bool
    {
        return $this->received_quantity > 0 && $this->pending_quantity > 0;
    }

    public function canReceiveQuantity(float $quantity): bool
    {
        return $quantity > 0 && $quantity <= $this->pending_quantity;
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
        
        $subtotalAfterDiscount = $this->subtotal - $this->discount_amount;
        
        // Calcular impuestos
        $this->tax_amount = ($subtotalAfterDiscount * $this->tax_rate) / 100;
        
        // Total final
        $this->total_amount = $subtotalAfterDiscount + $this->tax_amount;
        
        // Cantidad pendiente inicial
        if ($this->pending_quantity == 0 && $this->received_quantity == 0) {
            $this->pending_quantity = $this->quantity;
        }
        
        $this->save();
    }

    public function receive(float $quantity, array $data = []): void
    {
        if (!$this->canReceiveQuantity($quantity)) {
            throw new \Exception('Cantidad a recibir excede la cantidad pendiente.');
        }

        // Actualizar cantidades
        $this->increment('received_quantity', $quantity);
        $this->decrement('pending_quantity', $quantity);

        // Crear movimiento de inventario si hay producto asociado
        if ($this->product) {
            $this->createInventoryMovement($quantity, $data);
        }

        // Actualizar estado de la orden de compra
        $this->purchase->updateReceivingStatus();
    }

    protected function createInventoryMovement(float $quantity, array $data): void
    {
        $movementData = array_merge([
            'type' => 'in',
            'product_id' => $this->product_id,
            'quantity' => $quantity,
            'unit_cost' => $this->unit_price,
            'total_cost' => $quantity * $this->unit_price,
            'document_type' => 'purchase',
            'document_id' => $this->purchase_id,
            'document_number' => $this->purchase->purchase_number,
            'supplier_id' => $this->purchase->supplier_id,
            'user_id' => auth()->id(),
            'reason' => "Recepción orden de compra: {$this->purchase->purchase_number}",
        ], $data);

        Inventory::create($movementData);
    }

    public function updateFromProduct(): void
    {
        if (!$this->product) {
            return;
        }

        $this->update([
            'product_code' => $this->product->code,
            'product_name' => $this->product->name,
            'unit_measure' => $this->product->unit_measure,
            'unit_price' => $this->product->cost_price ?? $this->unit_price,
        ]);

        $this->calculateTotals();
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($item) {
            if (empty($item->uuid)) {
                $item->uuid = Str::uuid();
            }

            // Obtener datos del producto si está disponible
            if ($item->product && !$item->product_name) {
                $item->product_code = $item->product->code;
                $item->product_name = $item->product->name;
                $item->unit_measure = $item->product->unit_measure;
                
                if (!$item->unit_price && $item->product->cost_price) {
                    $item->unit_price = $item->product->cost_price;
                }
            }
        });

        static::created(function ($item) {
            $item->calculateTotals();
            
            // Recalcular totales de la orden de compra
            $item->purchase->calculateTotals();
        });

        static::updated(function ($item) {
            if ($item->isDirty(['quantity', 'unit_price', 'discount_percentage', 'tax_rate'])) {
                $item->calculateTotals();
                
                // Recalcular totales de la orden de compra
                $item->purchase->calculateTotals();
            }
        });

        static::deleted(function ($item) {
            // Recalcular totales de la orden de compra
            $item->purchase->calculateTotals();
        });
    }
}