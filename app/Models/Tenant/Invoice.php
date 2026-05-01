<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Invoice extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'invoice_number',
        'series',
        'status', // draft, sent, paid, overdue, cancelled, voided
        'type', // invoice, credit_note, debit_note, proforma
        'customer_id',
        'pos_sale_id',
        'user_id',
        'cashier_id',
        'issue_date',
        'due_date',
        'payment_terms', // immediate, 15_days, 30_days, 60_days, 90_days
        'currency',
        'exchange_rate',
        'subtotal',
        'discount_amount',
        'discount_percentage',
        'tax_amount',
        'tax_percentage',
        'total_amount',
        'paid_amount',
        'balance_due',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_address',
        'customer_nit',
        'billing_address',
        'shipping_address',
        'notes',
        'terms_conditions',
        'footer_text',
        'internal_notes',
        'reference_number',
        'po_number', // Purchase Order del cliente
        'authorized_by',
        'authorized_at',
        'sent_at',
        'last_reminder_sent_at',
        'reminder_count',
        'fel_uuid', // UUID para FEL (Guatemala)
        'fel_authorized_at',
        'fel_series',
        'fel_number',
        'fel_xml',
        'tags',
        'metadata',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'due_date' => 'date',
        'authorized_at' => 'datetime',
        'sent_at' => 'datetime',
        'last_reminder_sent_at' => 'datetime',
        'fel_authorized_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'discount_percentage' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'tax_percentage' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance_due' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'reminder_count' => 'integer',
        'tags' => 'array',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'status' => 'draft',
        'type' => 'invoice',
        'currency' => 'GTQ',
        'exchange_rate' => 1.0000,
        'subtotal' => 0,
        'discount_amount' => 0,
        'discount_percentage' => 0,
        'tax_amount' => 0,
        'tax_percentage' => 12.00,
        'total_amount' => 0,
        'paid_amount' => 0,
        'balance_due' => 0,
        'payment_terms' => '30_days',
        'reminder_count' => 0,
    ];

    // === RELACIONES ===
    
    public function customer()
    {
        return $this->belongsTo(Customer::class);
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

    public function authorizedBy()
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    // === SCOPES ===
    
    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopeByType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeByCustomer(Builder $query, int $customerId): Builder
    {
        return $query->where('customer_id', $customerId);
    }

    public function scopeByDateRange(Builder $query, $startDate, $endDate): Builder
    {
        return $query->whereBetween('issue_date', [$startDate, $endDate]);
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('due_date', '<=', now())
                    ->where('balance_due', '>', 0)
                    ->whereIn('status', ['sent', 'overdue']);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->where('due_date', '<', now())
                    ->where('balance_due', '>', 0)
                    ->where('status', '!=', 'paid');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('balance_due', '>', 0)
                    ->whereIn('status', ['sent', 'overdue']);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', 'paid');
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', 'draft');
    }

    public function scopeFelAuthorized(Builder $query): Builder
    {
        return $query->whereNotNull('fel_authorized_at');
    }

    // === ACCESSORS ===
    
    public function getStatusDescriptionAttribute(): string
    {
        $descriptions = [
            'draft' => 'Borrador',
            'sent' => 'Enviada',
            'paid' => 'Pagada',
            'overdue' => 'Vencida',
            'cancelled' => 'Cancelada',
            'voided' => 'Anulada',
        ];

        return $descriptions[$this->status] ?? $this->status;
    }

    public function getTypeDescriptionAttribute(): string
    {
        $descriptions = [
            'invoice' => 'Factura',
            'credit_note' => 'Nota de Crédito',
            'debit_note' => 'Nota de Débito',
            'proforma' => 'Factura Proforma',
        ];

        return $descriptions[$this->type] ?? $this->type;
    }

    public function getPaymentTermsDescriptionAttribute(): string
    {
        $descriptions = [
            'immediate' => 'Inmediato',
            '15_days' => '15 días',
            '30_days' => '30 días',
            '60_days' => '60 días',
            '90_days' => '90 días',
        ];

        return $descriptions[$this->payment_terms] ?? $this->payment_terms;
    }

    public function getFormattedTotalAttribute(): string
    {
        return 'Q' . number_format($this->total_amount, 2);
    }

    public function getFormattedBalanceAttribute(): string
    {
        return 'Q' . number_format($this->balance_due, 2);
    }

    public function getDaysOverdueAttribute(): int
    {
        if (!$this->due_date || $this->status === 'paid') {
            return 0;
        }

        return max(0, now()->diffInDays($this->due_date, false));
    }

    public function getPaymentStatusAttribute(): string
    {
        if ($this->paid_amount <= 0) {
            return 'pending';
        } elseif ($this->paid_amount >= $this->total_amount) {
            return 'paid';
        } else {
            return 'partial';
        }
    }

    public function getDisplayNumberAttribute(): string
    {
        if ($this->fel_number && $this->fel_series) {
            return "{$this->fel_series}-{$this->fel_number}";
        }
        
        return $this->invoice_number;
    }

    // === MÉTODOS AUXILIARES ===
    
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isOverdue(): bool
    {
        return $this->status === 'overdue' || 
               ($this->due_date && $this->due_date < now() && $this->balance_due > 0);
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isVoided(): bool
    {
        return $this->status === 'voided';
    }

    public function isFelAuthorized(): bool
    {
        return !is_null($this->fel_authorized_at);
    }

    public function canBeEdited(): bool
    {
        return $this->isDraft();
    }

    public function canBeSent(): bool
    {
        return $this->isDraft() && $this->items->count() > 0;
    }

    public function canBePaid(): bool
    {
        return in_array($this->status, ['sent', 'overdue']) && $this->balance_due > 0;
    }

    public function canBeCancelled(): bool
    {
        return !in_array($this->status, ['paid', 'cancelled', 'voided']);
    }

    public function canBeVoided(): bool
    {
        return $this->isSent() && $this->paid_amount <= 0;
    }

    // === MÉTODOS DE NEGOCIO ===
    
    public function calculateTotals(): void
    {
        $this->subtotal = $this->items->sum(function ($item) {
            return $item->quantity * $item->unit_price;
        });

        // Aplicar descuento
        if ($this->discount_percentage > 0) {
            $this->discount_amount = ($this->subtotal * $this->discount_percentage) / 100;
        }

        $subtotalAfterDiscount = $this->subtotal - $this->discount_amount;

        // Calcular impuestos
        $this->tax_amount = ($subtotalAfterDiscount * $this->tax_percentage) / 100;

        // Total final
        $this->total_amount = $subtotalAfterDiscount + $this->tax_amount;

        // Balance pendiente
        $this->balance_due = $this->total_amount - $this->paid_amount;

        $this->save();
    }

    public function send(): void
    {
        if (!$this->canBeSent()) {
            throw new \Exception('Esta factura no puede ser enviada.');
        }

        $this->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        // Calcular fecha de vencimiento basada en términos de pago
        $this->calculateDueDate();
    }

    protected function calculateDueDate(): void
    {
        $days = [
            'immediate' => 0,
            '15_days' => 15,
            '30_days' => 30,
            '60_days' => 60,
            '90_days' => 90,
        ];

        $daysToAdd = $days[$this->payment_terms] ?? 30;
        
        $this->update([
            'due_date' => $this->issue_date->addDays($daysToAdd),
        ]);
    }

    public function addPayment(float $amount, array $data = []): Payment
    {
        if (!$this->canBePaid()) {
            throw new \Exception('No se puede agregar pago a esta factura.');
        }

        $payment = $this->payments()->create(array_merge([
            'amount' => min($amount, $this->balance_due),
            'customer_id' => $this->customer_id,
            'type' => 'sale_payment',
            'status' => 'completed',
            'payment_date' => now(),
        ], $data));

        $this->increment('paid_amount', $payment->amount);
        $this->decrement('balance_due', $payment->amount);

        // Actualizar estado si está completamente pagada
        if ($this->balance_due <= 0) {
            $this->update(['status' => 'paid']);
        }

        // Actualizar balance del cliente
        if ($this->customer) {
            $this->customer->payDebt($payment->amount);
        }

        return $payment;
    }

    public function cancel(string $reason = null): void
    {
        if (!$this->canBeCancelled()) {
            throw new \Exception('Esta factura no puede ser cancelada.');
        }

        $this->update([
            'status' => 'cancelled',
            'internal_notes' => $this->internal_notes . "\n\nCANCELADA: " . ($reason ?? 'Sin razón especificada'),
        ]);
    }

    public function void(string $reason = null): void
    {
        if (!$this->canBeVoided()) {
            throw new \Exception('Esta factura no puede ser anulada.');
        }

        $this->update([
            'status' => 'voided',
            'internal_notes' => $this->internal_notes . "\n\nANULADA: " . ($reason ?? 'Sin razón especificada'),
        ]);
    }

    public function sendReminder(): void
    {
        if (!$this->isOverdue()) {
            throw new \Exception('Solo se pueden enviar recordatorios a facturas vencidas.');
        }

        $this->update([
            'last_reminder_sent_at' => now(),
            'reminder_count' => $this->reminder_count + 1,
        ]);

        // Aquí se podría integrar con sistema de notificaciones/email
    }

    public function markAsOverdue(): void
    {
        if ($this->due_date < now() && $this->balance_due > 0 && $this->status === 'sent') {
            $this->update(['status' => 'overdue']);
        }
    }

    public function felAuthorize(array $felData): void
    {
        $this->update([
            'fel_uuid' => $felData['uuid'] ?? null,
            'fel_series' => $felData['series'] ?? null,
            'fel_number' => $felData['number'] ?? null,
            'fel_xml' => $felData['xml'] ?? null,
            'fel_authorized_at' => now(),
        ]);
    }

    // === EVENTOS DEL MODELO ===
    
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($invoice) {
            if (empty($invoice->uuid)) {
                $invoice->uuid = Str::uuid();
            }
            
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = static::generateInvoiceNumber($invoice->series);
            }

            if (empty($invoice->issue_date)) {
                $invoice->issue_date = now();
            }

            if (empty($invoice->user_id)) {
                $invoice->user_id = auth()->id();
            }

            // Copiar datos del cliente si está disponible
            if ($invoice->customer && !$invoice->customer_name) {
                $invoice->customer_name = $invoice->customer->full_name;
                $invoice->customer_email = $invoice->customer->email;
                $invoice->customer_phone = $invoice->customer->phone;
                $invoice->customer_address = $invoice->customer->full_address;
                $invoice->customer_nit = $invoice->customer->nit;
            }
        });

        static::updated(function ($invoice) {
            // Recalcular totales cuando cambian descuentos o impuestos
            if ($invoice->isDirty(['discount_percentage', 'tax_percentage', 'discount_amount'])) {
                $invoice->calculateTotals();
            }

            // Marcar como vencida automáticamente
            if ($invoice->isDirty(['due_date']) && $invoice->due_date < now()) {
                $invoice->markAsOverdue();
            }
        });
    }

    protected static function generateInvoiceNumber(string $series = null): string
    {
        $series = $series ?: 'A';
        $year = now()->format('Y');
        $month = now()->format('m');
        
        // Obtener el siguiente número secuencial del mes
        $count = static::where('series', $series)
                       ->whereYear('created_at', $year)
                       ->whereMonth('created_at', $month)
                       ->count() + 1;

        $sequence = str_pad($count, 6, '0', STR_PAD_LEFT);
        
        return "{$series}-{$year}{$month}-{$sequence}";
    }
}