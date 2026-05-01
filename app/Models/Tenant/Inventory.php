<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Inventory extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $table = 'inventory_movements';

    protected $fillable = [
        'uuid',
        'reference_number',
        'type', // in, out, adjustment, transfer, return, damaged
        'status', // pending, completed, cancelled
        'product_id',
        'quantity',
        'unit_cost',
        'total_cost',
        'reason',
        'notes',
        'batch_number',
        'serial_number',
        'expiry_date',
        'location_from',
        'location_to',
        'document_type', // purchase, sale, adjustment, transfer
        'document_id',
        'document_number',
        'supplier_id',
        'customer_id',
        'user_id',
        'approved_by',
        'approved_at',
        'completed_at',
        'metadata',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'unit_cost' => 'decimal:4',
        'total_cost' => 'decimal:2',
        'expiry_date' => 'date',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'type' => 'adjustment',
        'status' => 'pending',
        'quantity' => 0,
        'unit_cost' => 0,
        'total_cost' => 0,
    ];

    // === RELACIONES ===
    
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    // === SCOPES ===
    
    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopeByProduct(Builder $query, int $productId): Builder
    {
        return $query->where('product_id', $productId);
    }

    public function scopeByDateRange(Builder $query, $startDate, $endDate): Builder
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    public function scopeIncoming(Builder $query): Builder
    {
        return $query->whereIn('type', ['in', 'return', 'adjustment'])
                    ->where('quantity', '>', 0);
    }

    public function scopeOutgoing(Builder $query): Builder
    {
        return $query->whereIn('type', ['out', 'transfer', 'damaged'])
                    ->orWhere('quantity', '<', 0);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', 'completed');
    }

    public function scopeRequiresApproval(Builder $query): Builder
    {
        return $query->where('status', 'pending')
                    ->whereNull('approved_by')
                    ->where(function ($q) {
                        $q->where('type', 'adjustment')
                          ->orWhere('total_cost', '>', 1000); // Ajustar según políticas
                    });
    }

    // === ACCESSORS ===
    
    public function getMovementDescriptionAttribute(): string
    {
        $descriptions = [
            'in' => 'Entrada',
            'out' => 'Salida',
            'adjustment' => 'Ajuste',
            'transfer' => 'Transferencia',
            'return' => 'Devolución',
            'damaged' => 'Daños/Pérdidas',
        ];

        return $descriptions[$this->type] ?? $this->type;
    }

    public function getQuantitySignedAttribute(): float
    {
        $positiveTypes = ['in', 'return'];
        $negativeTypes = ['out', 'transfer', 'damaged'];
        
        if (in_array($this->type, $positiveTypes)) {
            return abs($this->quantity);
        }
        
        if (in_array($this->type, $negativeTypes)) {
            return -abs($this->quantity);
        }

        // Para ajustes, mantener el signo original
        return $this->quantity;
    }

    public function getFormattedQuantityAttribute(): string
    {
        $sign = $this->quantity_signed > 0 ? '+' : '';
        return $sign . number_format($this->quantity_signed, 2);
    }

    public function getImpactTypeAttribute(): string
    {
        return $this->quantity_signed > 0 ? 'positive' : 'negative';
    }

    // === MÉTODOS AUXILIARES ===
    
    public function isIncoming(): bool
    {
        return in_array($this->type, ['in', 'return']) || 
               ($this->type === 'adjustment' && $this->quantity > 0);
    }

    public function isOutgoing(): bool
    {
        return in_array($this->type, ['out', 'transfer', 'damaged']) || 
               ($this->type === 'adjustment' && $this->quantity < 0);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function requiresApproval(): bool
    {
        // Ajustes siempre requieren aprobación
        if ($this->type === 'adjustment') {
            return true;
        }
        
        // Movimientos de alto valor requieren aprobación
        if ($this->total_cost > 1000) {
            return true;
        }
        
        return false;
    }

    public function canBeApproved(): bool
    {
        return $this->status === 'pending' && !$this->approved_by;
    }

    public function canBeCompleted(): bool
    {
        if ($this->requiresApproval() && !$this->approved_by) {
            return false;
        }
        
        return $this->status === 'pending';
    }

    public function approve(int $approvedBy): void
    {
        if (!$this->canBeApproved()) {
            throw new \Exception('Este movimiento no puede ser aprobado.');
        }

        $this->update([
            'approved_by' => $approvedBy,
            'approved_at' => now(),
        ]);
    }

    public function complete(): void
    {
        if (!$this->canBeCompleted()) {
            throw new \Exception('Este movimiento no puede ser completado.');
        }

        // Actualizar stock del producto
        $this->product->addStock($this->quantity_signed, "inventory_movement:{$this->id}");

        $this->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }

    public function cancel(): void
    {
        if ($this->status === 'completed') {
            throw new \Exception('No se puede cancelar un movimiento completado.');
        }

        $this->update([
            'status' => 'cancelled',
        ]);
    }

    // === MÉTODOS ESTÁTICOS ===
    
    public static function createEntry(array $data): self
    {
        return static::create(array_merge($data, [
            'type' => 'in',
            'quantity' => abs($data['quantity']),
        ]));
    }

    public static function createExit(array $data): self
    {
        return static::create(array_merge($data, [
            'type' => 'out',
            'quantity' => abs($data['quantity']),
        ]));
    }

    public static function createAdjustment(array $data): self
    {
        return static::create(array_merge($data, [
            'type' => 'adjustment',
            'reason' => $data['reason'] ?? 'Ajuste de inventario',
        ]));
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($inventory) {
            if (empty($inventory->uuid)) {
                $inventory->uuid = Str::uuid();
            }
            
            if (empty($inventory->reference_number)) {
                $inventory->reference_number = static::generateReferenceNumber($inventory->type);
            }

            // Calcular costo total
            if ($inventory->quantity && $inventory->unit_cost) {
                $inventory->total_cost = abs($inventory->quantity) * $inventory->unit_cost;
            }
        });

        static::updating(function ($inventory) {
            // Recalcular costo total si cambian cantidad o precio
            if ($inventory->isDirty(['quantity', 'unit_cost'])) {
                $inventory->total_cost = abs($inventory->quantity) * $inventory->unit_cost;
            }
        });
    }

    protected static function generateReferenceNumber(string $type): string
    {
        $prefixes = [
            'in' => 'ENT',
            'out' => 'SAL',
            'adjustment' => 'AJU',
            'transfer' => 'TRF',
            'return' => 'DEV',
            'damaged' => 'DAN',
        ];

        $prefix = $prefixes[$type] ?? 'MOV';
        $date = now()->format('Ymd');
        
        // Obtener el siguiente número secuencial del día
        $count = static::whereDate('created_at', now())
                       ->where('type', $type)
                       ->count() + 1;

        $sequence = str_pad($count, 3, '0', STR_PAD_LEFT);
        
        return "{$prefix}-{$date}-{$sequence}";
    }
}