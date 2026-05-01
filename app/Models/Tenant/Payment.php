<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Payment extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'payment_number',
        'type', // sale_payment, purchase_payment, expense_payment, loan_payment, other
        'status', // pending, completed, cancelled, failed
        'amount',
        'currency',
        'exchange_rate',
        'payment_method', // cash, transfer, check, card, mobile, other
        'payment_date',
        'reference_number',
        'transaction_id',
        'check_number',
        'check_date',
        'bank_name',
        'account_number',
        'customer_id',
        'supplier_id',
        'invoice_id',
        'purchase_id',
        'pos_sale_id',
        'user_id',
        'cashier_id',
        'approved_by',
        'approved_at',
        'reconciled_at',
        'reconciled_by',
        'notes',
        'internal_notes',
        'receipt_image',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'payment_date' => 'datetime',
        'check_date' => 'date',
        'approved_at' => 'datetime',
        'reconciled_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'status' => 'pending',
        'currency' => 'GTQ',
        'exchange_rate' => 1.0000,
        'amount' => 0,
    ];

    // === RELACIONES ===
    
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function posSale()
    {
        return $this->belongsTo(PosSale::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function reconciledBy()
    {
        return $this->belongsTo(User::class, 'reconciled_by');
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

    public function scopeByMethod(Builder $query, string $method): Builder
    {
        return $query->where('payment_method', $method);
    }

    public function scopeByDateRange(Builder $query, $startDate, $endDate): Builder
    {
        return $query->whereBetween('payment_date', [$startDate, $endDate]);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', 'completed');
    }

    public function scopeReconciled(Builder $query): Builder
    {
        return $query->whereNotNull('reconciled_at');
    }

    public function scopeUnreconciled(Builder $query): Builder
    {
        return $query->whereNull('reconciled_at');
    }

    public function scopeCashPayments(Builder $query): Builder
    {
        return $query->where('payment_method', 'cash');
    }

    public function scopeBankPayments(Builder $query): Builder
    {
        return $query->whereIn('payment_method', ['transfer', 'check']);
    }

    public function scopeRequiresApproval(Builder $query): Builder
    {
        return $query->where('status', 'pending')
                    ->whereNull('approved_by')
                    ->where('amount', '>', 1000); // Montos altos requieren aprobación
    }

    // === ACCESSORS ===
    
    public function getTypeDescriptionAttribute(): string
    {
        $descriptions = [
            'sale_payment' => 'Pago de Venta',
            'purchase_payment' => 'Pago a Proveedor',
            'expense_payment' => 'Pago de Gasto',
            'loan_payment' => 'Pago de Préstamo',
            'other' => 'Otro Pago',
        ];

        return $descriptions[$this->type] ?? $this->type;
    }

    public function getStatusDescriptionAttribute(): string
    {
        $descriptions = [
            'pending' => 'Pendiente',
            'completed' => 'Completado',
            'cancelled' => 'Cancelado',
            'failed' => 'Fallido',
        ];

        return $descriptions[$this->status] ?? $this->status;
    }

    public function getMethodDescriptionAttribute(): string
    {
        $descriptions = [
            'cash' => 'Efectivo',
            'transfer' => 'Transferencia',
            'check' => 'Cheque',
            'card' => 'Tarjeta',
            'mobile' => 'Pago Móvil',
            'other' => 'Otro',
        ];

        return $descriptions[$this->payment_method] ?? $this->payment_method;
    }

    public function getFormattedAmountAttribute(): string
    {
        return $this->currency . ' ' . number_format($this->amount, 2);
    }

    public function getRelatedDocumentAttribute(): ?Model
    {
        if ($this->invoice_id) {
            return $this->invoice;
        } elseif ($this->purchase_id) {
            return $this->purchase;
        } elseif ($this->pos_sale_id) {
            return $this->posSale;
        }

        return null;
    }

    public function getRelatedDocumentNumberAttribute(): ?string
    {
        $document = $this->related_document;
        
        if ($document) {
            return $document->invoice_number ?? 
                   $document->purchase_number ?? 
                   $document->sale_number ?? null;
        }

        return null;
    }

    // === MÉTODOS AUXILIARES ===
    
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isReconciled(): bool
    {
        return !is_null($this->reconciled_at);
    }

    public function isCashPayment(): bool
    {
        return $this->payment_method === 'cash';
    }

    public function isBankPayment(): bool
    {
        return in_array($this->payment_method, ['transfer', 'check']);
    }

    public function requiresApproval(): bool
    {
        return $this->amount > 1000 && $this->type === 'purchase_payment';
    }

    public function canBeApproved(): bool
    {
        return $this->isPending() && !$this->approved_by && $this->requiresApproval();
    }

    public function canBeCompleted(): bool
    {
        if ($this->requiresApproval() && !$this->approved_by) {
            return false;
        }
        
        return $this->isPending();
    }

    public function canBeCancelled(): bool
    {
        return $this->isPending();
    }

    public function canBeReconciled(): bool
    {
        return $this->isCompleted() && !$this->isReconciled() && $this->isBankPayment();
    }

    // === MÉTODOS DE NEGOCIO ===
    
    public function approve(int $approvedBy): void
    {
        if (!$this->canBeApproved()) {
            throw new \Exception('Este pago no puede ser aprobado.');
        }

        $this->update([
            'approved_by' => $approvedBy,
            'approved_at' => now(),
        ]);
    }

    public function complete(): void
    {
        if (!$this->canBeCompleted()) {
            throw new \Exception('Este pago no puede ser completado.');
        }

        $this->update([
            'status' => 'completed',
            'payment_date' => $this->payment_date ?? now(),
        ]);

        // Actualizar balance del documento relacionado
        $this->updateRelatedDocument();
    }

    public function cancel(string $reason = null): void
    {
        if (!$this->canBeCancelled()) {
            throw new \Exception('Este pago no puede ser cancelado.');
        }

        $this->update([
            'status' => 'cancelled',
            'internal_notes' => $this->internal_notes . "\n\nCANCELADO: " . ($reason ?? 'Sin razón especificada'),
        ]);
    }

    public function reconcile(int $reconciledBy, array $data = []): void
    {
        if (!$this->canBeReconciled()) {
            throw new \Exception('Este pago no puede ser conciliado.');
        }

        $this->update(array_merge([
            'reconciled_by' => $reconciledBy,
            'reconciled_at' => now(),
        ], $data));
    }

    protected function updateRelatedDocument(): void
    {
        if ($this->invoice) {
            $this->invoice->addPayment($this->amount);
        } elseif ($this->purchase) {
            $this->purchase->increment('paid_amount', $this->amount);
            $this->purchase->decrement('balance_due', $this->amount);
        } elseif ($this->customer && $this->type === 'sale_payment') {
            $this->customer->payDebt($this->amount);
        } elseif ($this->supplier && $this->type === 'purchase_payment') {
            $this->supplier->payDebt($this->amount);
        }
    }

    // === MÉTODOS ESTÁTICOS ===
    
    public static function createSalePayment(array $data): self
    {
        return static::create(array_merge($data, [
            'type' => 'sale_payment',
        ]));
    }

    public static function createPurchasePayment(array $data): self
    {
        return static::create(array_merge($data, [
            'type' => 'purchase_payment',
        ]));
    }

    public static function createExpensePayment(array $data): self
    {
        return static::create(array_merge($data, [
            'type' => 'expense_payment',
        ]));
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($payment) {
            if (empty($payment->uuid)) {
                $payment->uuid = Str::uuid();
            }
            
            if (empty($payment->payment_number)) {
                $payment->payment_number = static::generatePaymentNumber($payment->type);
            }

            if (empty($payment->payment_date)) {
                $payment->payment_date = now();
            }

            if (empty($payment->user_id)) {
                $payment->user_id = auth()->id();
            }
        });
    }

    protected static function generatePaymentNumber(string $type): string
    {
        $prefixes = [
            'sale_payment' => 'PAY-V',
            'purchase_payment' => 'PAY-C',
            'expense_payment' => 'PAY-G',
            'loan_payment' => 'PAY-P',
            'other' => 'PAY-O',
        ];

        $prefix = $prefixes[$type] ?? 'PAY';
        $date = now()->format('Ymd');
        
        // Obtener el siguiente número secuencial del día
        $count = static::whereDate('created_at', now())
                       ->where('type', $type)
                       ->count() + 1;

        $sequence = str_pad($count, 4, '0', STR_PAD_LEFT);
        
        return "{$prefix}-{$date}-{$sequence}";
    }
}