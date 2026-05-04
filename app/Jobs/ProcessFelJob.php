<?php

namespace App\Jobs;

use App\Models\Tenant\Invoice;
use App\Services\FelService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessFelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    // Reintentos: 1min → 5min → 15min (contingencia automática)
    public array $backoff = [60, 300, 900];

    public int $timeout = 60;

    public function __construct(
        private readonly int $invoiceId,
        private readonly string $tenantId
    ) {}

    public function handle(FelService $felService): void
    {
        // Inicializar el contexto del tenant para este job
        tenancy()->initialize($this->tenantId);

        $invoice = Invoice::find($this->invoiceId);

        if (!$invoice) {
            Log::warning('ProcessFelJob: factura no encontrada', [
                'invoice_id' => $this->invoiceId,
                'tenant'     => $this->tenantId,
            ]);
            return;
        }

        // Si ya fue autorizada (reintento tardío), no procesar de nuevo
        if ($invoice->isFelAuthorized()) {
            return;
        }

        Log::info('ProcessFelJob: procesando FEL', [
            'invoice_id'     => $this->invoiceId,
            'invoice_number' => $invoice->invoice_number,
            'tenant'         => $this->tenantId,
            'attempt'        => $this->attempts(),
        ]);

        $felData = $felService->autorizarFactura($invoice);

        $invoice->felAuthorize($felData);

        Log::info('ProcessFelJob: FEL autorizado', [
            'invoice_id' => $this->invoiceId,
            'uuid'       => $felData['uuid'],
            'tenant'     => $this->tenantId,
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('ProcessFelJob: todos los intentos fallaron', [
            'invoice_id' => $this->invoiceId,
            'tenant'     => $this->tenantId,
            'error'      => $e->getMessage(),
        ]);

        // Marcar la factura como pendiente de contingencia manual
        tenancy()->initialize($this->tenantId);

        $invoice = Invoice::find($this->invoiceId);

        if ($invoice) {
            $invoice->update([
                'internal_notes' => ($invoice->internal_notes ?? '') .
                    "\n[FEL FALLIDO " . now() . "]: " . $e->getMessage(),
            ]);
        }
    }
}
