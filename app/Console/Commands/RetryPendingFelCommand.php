<?php

namespace App\Console\Commands;

use App\Jobs\ProcessFelJob;
use App\Models\Tenant\Invoice;
use Illuminate\Console\Command;
use Stancl\Tenancy\Facades\Tenancy;

class RetryPendingFelCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * Runs in the landlord context and iterates all tenants,
     * so each tenant's invoices are processed with proper tenant isolation.
     *
     * Options:
     *   --tenant=ID    Only process a specific tenant (for manual recovery)
     *   --limit=N      Maximum invoices to dispatch per tenant (default: 50)
     *   --dry-run      Print what would be dispatched without actually doing it
     */
    protected $signature = 'fel:retry-pending
                            {--tenant= : Only process a specific tenant ID}
                            {--limit=50 : Max invoices per tenant to dispatch}
                            {--dry-run : Simulate without dispatching}';

    protected $description = 'Retry FEL authorization for invoices with status=sent and fel_uuid IS NULL';

    public function handle(): int
    {
        $tenantId   = $this->option('tenant');
        $limit      = (int) $this->option('limit');
        $isDryRun   = $this->option('dry-run');
        $totalFound = 0;
        $totalQueued = 0;

        $tenants = $tenantId
            ? [\Stancl\Tenancy\Database\Models\Tenant::find($tenantId)]
            : \Stancl\Tenancy\Database\Models\Tenant::all();

        if ($tenants->isEmpty() || ($tenantId && is_null($tenants->first()))) {
            $this->error("Tenant '{$tenantId}' not found.");
            return self::FAILURE;
        }

        foreach ($tenants as $tenant) {
            if (is_null($tenant)) {
                continue;
            }

            Tenancy::initialize($tenant);

            try {
                // Facturas enviadas sin autorización FEL
                // Se excluyen: cancelled, voided, draft (no deben reintentarse)
                $invoices = Invoice::query()
                    ->whereNull('fel_uuid')
                    ->whereNull('fel_authorized_at')
                    ->where('status', 'sent')
                    ->orderBy('created_at')
                    ->limit($limit)
                    ->get(['id', 'invoice_number', 'total_amount', 'created_at', 'internal_notes']);

                $count = $invoices->count();
                $totalFound += $count;

                if ($count === 0) {
                    $this->line("  <fg=gray>Tenant {$tenant->id}: no pending FEL invoices.</>");
                    continue;
                }

                $this->info("  Tenant {$tenant->id}: found {$count} invoice(s) pending FEL.");

                foreach ($invoices as $invoice) {
                    if ($isDryRun) {
                        $this->line("  [dry-run] Would dispatch invoice #{$invoice->invoice_number} (id={$invoice->id}, total={$invoice->total_amount})");
                    } else {
                        ProcessFelJob::dispatch($invoice->id, $tenant->id)
                            ->onQueue('fel-retry')  // cola separada para contingencia
                            ->delay(now()->addSeconds(random_int(1, 10))); // spread para no saturar el certificador

                        $this->line("  Queued invoice #{$invoice->invoice_number} (id={$invoice->id})");
                        $totalQueued++;
                    }
                }
            } finally {
                Tenancy::end();
            }
        }

        if ($isDryRun) {
            $this->warn("[dry-run] Would have queued {$totalFound} invoice(s). No jobs dispatched.");
        } else {
            $this->info("Done. Queued {$totalQueued} of {$totalFound} invoice(s) for FEL retry.");
        }

        return self::SUCCESS;
    }
}
