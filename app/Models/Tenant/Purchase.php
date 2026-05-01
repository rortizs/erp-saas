<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Purchase extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'purchase_number',
        'status', // draft, pending, approved, ordered, partial_received, received, cancelled
        'supplier_id',
        'user_id', // Usuario que crea la orden
        'approved_by',
        'approved_at',
        'order_date',
        'expected_delivery_date',
        'actual_delivery_date',
        'payment_terms', // cash, 15_days, 30_days, 60_days
        'payment_method', // transfer, check, cash, credit
        'currency',
        'exchange_rate',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'shipping_cost',
        'other_costs',
        'total_amount',
        'paid_amount',
        'balance_due',
        'supplier_invoice_number',
        'supplier_invoice_date',
        'delivery_address',
        'notes',
        'internal_notes',
        'terms_conditions',
        'priority', // low, medium, high, urgent
        'department_id',
        'budget_code',
        'tags',
        'metadata',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_delivery_date' => 'date',
        'actual_delivery_date' => 'date',
        'supplier_invoice_date' => 'date',
        'approved_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_cost' => 'decimal:2',
        'other_costs' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance_due' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'tags' => 'array',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'status' => 'draft',
        'currency' => 'GTQ',
        'exchange_rate' => 1.0000,
        'subtotal' => 0,
        'tax_amount' => 0,
        'discount_amount' => 0,
        'shipping_cost' => 0,
        'other_costs' => 0,
        'total_amount' => 0,
        'paid_amount' => 0,
        'balance_due' => 0,
        'priority' => 'medium',
    ];

    // === RELACIONES ===
    
    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function items()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class, 'purchase_id');
    }

    public function inventoryMovements()
    {
        return $this->hasMany(Inventory::class, 'document_id')
                    ->where('document_type', 'purchase');
    }

    // === SCOPES ===
    
    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopeBySupplier(Builder $query, int $supplierId): Builder
    {
        return $query->where('supplier_id', $supplierId);
    }

    public function scopeByDateRange(Builder $query, $startDate, $endDate): Builder
    {
        return $query->whereBetween('order_date', [$startDate, $endDate]);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'approved', 'ordered']);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('expected_delivery_date', '<', now())
                    ->whereIn('status', ['ordered', 'partial_received']);
    }

    public function scopeRequiresApproval(Builder $query): Builder
    {
        return $query->where('status', 'pending')
                    ->whereNull('approved_by');
    }

    public function scopeByPriority(Builder $query, string $priority): Builder
    {
        return $query->where('priority', $priority);
    }

    public function scopeHighPriority(Builder $query): Builder
    {
        return $query->whereIn('priority', ['high', 'urgent']);
    }

    // === ACCESSORS ===
    
    public function getStatusDescriptionAttribute(): string
    {
        $descriptions = [
            'draft' => 'Borrador',
            'pending' => 'Pendiente Aprobación',
            'approved' => 'Aprobada',
            'ordered' => 'Ordenada',
            'partial_received' => 'Recibida Parcialmente',
            'received' => 'Recibida Completa',
            'cancelled' => 'Cancelada',
        ];

        return $descriptions[$this->status] ?? $this->status;
    }

    public function getPriorityDescriptionAttribute(): string
    {
        $descriptions = [
            'low' => 'Baja',
            'medium' => 'Media',
            'high' => 'Alta',
            'urgent' => 'Urgente',
        ];

        return $descriptions[$this->priority] ?? $this->priority;
    }

    public function getFormattedTotalAttribute(): string
    {
        return 'Q' . number_format($this->total_amount, 2);
    }

    public function getPaymentStatusAttribute(): string
    {
        if ($this->paid_amount == 0) {
            return 'pending';
        } elseif ($this->paid_amount >= $this->total_amount) {
            return 'paid';
        } else {
            return 'partial';
        }
    }

    public function getReceivingStatusAttribute(): string
    {
        $totalOrdered = $this->items->sum('quantity');
        $totalReceived = $this->items->sum('received_quantity');

        if ($totalReceived == 0) {
            return 'pending';
        } elseif ($totalReceived >= $totalOrdered) {
            return 'complete';
        } else {
            return 'partial';
        }
    }

    public function getDaysOverdueAttribute(): int
    {
        if (!$this->expected_delivery_date || $this->status === 'received') {
            return 0;
        }

        return max(0, now()->diffInDays($this->expected_delivery_date, false));
    }

    // === MÉTODOS AUXILIARES ===
    
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isOrdered(): bool
    {
        return $this->status === 'ordered';
    }

    public function isReceived(): bool
    {
        return $this->status === 'received';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isOverdue(): bool
    {
        return $this->days_overdue > 0;
    }

    public function canBeEdited(): bool
    {
        return in_array($this->status, ['draft', 'pending']);
    }

    public function canBeApproved(): bool
    {
        return $this->status === 'pending' && !$this->approved_by;
    }

    public function canBeCancelled(): bool
    {
        return !in_array($this->status, ['received', 'cancelled']);
    }

    public function canReceiveItems(): bool
    {
        return in_array($this->status, ['ordered', 'partial_received']);
    }

    public function requiresApproval(): bool
    {
        // Compras mayores a cierto monto requieren aprobación
        if ($this->total_amount > 5000) {
            return true;
        }
        
        // Compras de alta prioridad requieren aprobación
        if ($this->priority === 'urgent') {
            return true;
        }
        
        return false;
    }

    // === MÉTODOS DE NEGOCIO ===
    
    public function calculateTotals(): void
    {
        $this->subtotal = $this->items->sum(function ($item) {
            return $item->quantity * $item->unit_price;
        });

        // Aplicar descuento
        $subtotalAfterDiscount = $this->subtotal - $this->discount_amount;
        
        // Calcular impuestos (IVA 12%)
        $this->tax_amount = $subtotalAfterDiscount * 0.12;
        
        // Total final
        $this->total_amount = $subtotalAfterDiscount + $this->tax_amount + 
                             $this->shipping_cost + $this->other_costs;
        
        // Balance pendiente
        $this->balance_due = $this->total_amount - $this->paid_amount;
        
        $this->save();
    }

    public function submit(): void
    {
        if (!$this->isDraft()) {
            throw new \Exception('Solo se pueden enviar órdenes en borrador.');
        }

        $this->update([
            'status' => $this->requiresApproval() ? 'pending' : 'approved',
        ]);
    }

    public function approve(int $approvedBy): void
    {
        if (!$this->canBeApproved()) {
            throw new \Exception('Esta orden no puede ser aprobada.');
        }

        $this->update([
            'status' => 'approved',
            'approved_by' => $approvedBy,
            'approved_at' => now(),
        ]);
    }

    public function order(): void
    {
        if (!$this->isApproved()) {
            throw new \Exception('Solo se pueden ordenar compras aprobadas.');
        }

        $this->update([
            'status' => 'ordered',
        ]);
    }

    public function receiveItem(int $itemId, float $quantity, array $data = []): void
    {
        if (!$this->canReceiveItems()) {
            throw new \Exception('No se pueden recibir items en esta orden.');
        }

        $item = $this->items()->findOrFail($itemId);
        $item->receive($quantity, $data);

        // Verificar si toda la orden ha sido recibida
        $this->updateReceivingStatus();
    }

    public function updateReceivingStatus(): void
    {
        $receivingStatus = $this->receiving_status;

        if ($receivingStatus === 'complete') {
            $this->update([
                'status' => 'received',
                'actual_delivery_date' => now(),
            ]);
        } elseif ($receivingStatus === 'partial') {
            $this->update(['status' => 'partial_received']);
        }
    }

    public function cancel(string $reason = null): void
    {
        if (!$this->canBeCancelled()) {
            throw new \Exception('Esta orden no puede ser cancelada.');
        }

        $this->update([
            'status' => 'cancelled',
            'notes' => $this->notes . "\n\nCANCELADA: " . ($reason ?? 'Sin razón especificada'),
        ]);
    }

    public function addPayment(float $amount, string $method, array $data = []): Payment
    {
        $payment = $this->payments()->create(array_merge($data, [
            'amount' => $amount,
            'payment_method' => $method,
            'payment_date' => now(),
            'type' => 'purchase_payment',
        ]));

        $this->increment('paid_amount', $amount);
        $this->decrement('balance_due', $amount);

        return $payment;
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($purchase) {
            if (empty($purchase->uuid)) {
                $purchase->uuid = Str::uuid();
            }
            
            if (empty($purchase->purchase_number)) {
                $purchase->purchase_number = static::generatePurchaseNumber();
            }

            if (empty($purchase->order_date)) {
                $purchase->order_date = now();
            }
        });

        static::updated(function ($purchase) {
            // Recalcular totales cuando cambian los items
            if ($purchase->isDirty(['discount_amount', 'shipping_cost', 'other_costs'])) {
                $purchase->calculateTotals();
            }
        });
    }

    protected static function generatePurchaseNumber(): string
    {
        $prefix = 'PO';
        $year = now()->format('Y');
        $month = now()->format('m');
        
        // Obtener el siguiente número secuencial del mes
        $count = static::whereYear('created_at', $year)
                       ->whereMonth('created_at', $month)
                       ->count() + 1;

        $sequence = str_pad($count, 4, '0', STR_PAD_LEFT);
        
        return "{$prefix}-{$year}{$month}-{$sequence}";
    }
}