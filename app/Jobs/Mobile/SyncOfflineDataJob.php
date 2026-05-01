<?php

namespace App\Jobs\Mobile;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Inventory;
use App\Models\User;
use Carbon\Carbon;

class SyncOfflineDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $offlineData;
    protected $userId;
    protected $tenantId;

    /**
     * Número de intentos máximos
     */
    public $tries = 3;

    /**
     * Timeout en segundos
     */
    public $timeout = 120;

    public function __construct(array $offlineData, int $userId, string $tenantId)
    {
        $this->offlineData = $offlineData;
        $this->userId = $userId;
        $this->tenantId = $tenantId;
        
        // Configurar cola específica para sincronización
        $this->onQueue('mobile-sync');
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        DB::beginTransaction();
        
        try {
            Log::info('Starting offline data sync', [
                'user_id' => $this->userId,
                'tenant_id' => $this->tenantId,
                'data_items' => count($this->offlineData),
            ]);

            $syncResults = [
                'processed' => 0,
                'success' => 0,
                'conflicts' => 0,
                'errors' => 0,
                'details' => [],
            ];

            foreach ($this->offlineData as $item) {
                $syncResults['processed']++;
                
                try {
                    $result = $this->processDataItem($item);
                    
                    if ($result['success']) {
                        $syncResults['success']++;
                    } else {
                        if ($result['type'] === 'conflict') {
                            $syncResults['conflicts']++;
                        } else {
                            $syncResults['errors']++;
                        }
                    }
                    
                    $syncResults['details'][] = $result;
                    
                } catch (\Exception $e) {
                    $syncResults['errors']++;
                    $syncResults['details'][] = [
                        'success' => false,
                        'type' => 'error',
                        'item' => $item,
                        'error' => $e->getMessage(),
                    ];
                    
                    Log::error('Error processing sync item', [
                        'user_id' => $this->userId,
                        'tenant_id' => $this->tenantId,
                        'item' => $item,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            DB::commit();

            // Registrar resultados de sincronización
            Log::info('Offline data sync completed', array_merge($syncResults, [
                'user_id' => $this->userId,
                'tenant_id' => $this->tenantId,
            ]));

            // Enviar notificación al usuario si hay conflictos o errores significativos
            if ($syncResults['conflicts'] > 0 || $syncResults['errors'] > $syncResults['success']) {
                $this->notifyUserOfSyncIssues($syncResults);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Critical error in offline data sync', [
                'user_id' => $this->userId,
                'tenant_id' => $this->tenantId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            throw $e;
        }
    }

    /**
     * Procesar un elemento de datos individual
     */
    protected function processDataItem(array $item): array
    {
        switch ($item['type'] ?? null) {
            case 'sale':
                return $this->processSale($item['data']);
            case 'customer':
                return $this->processCustomer($item['data']);
            case 'inventory_adjustment':
                return $this->processInventoryAdjustment($item['data']);
            default:
                return [
                    'success' => false,
                    'type' => 'error',
                    'item' => $item,
                    'error' => 'Unknown data type: ' . ($item['type'] ?? 'null'),
                ];
        }
    }

    /**
     * Procesar venta offline
     */
    protected function processSale(array $saleData): array
    {
        try {
            // Verificar si la venta ya existe por offline_id
            $existingSale = Sale::where('offline_id', $saleData['offline_id'])->first();
            
            if ($existingSale) {
                return [
                    'success' => false,
                    'type' => 'conflict',
                    'item' => $saleData,
                    'error' => 'Sale already exists',
                    'existing_id' => $existingSale->id,
                ];
            }

            // Validar que los productos existan y tengan stock
            $stockConflicts = [];
            foreach ($saleData['items'] as $item) {
                $product = Product::find($item['product_id']);
                if (!$product) {
                    throw new \Exception("Product {$item['product_id']} not found");
                }
                
                $currentStock = $product->inventory?->current_stock ?? 0;
                if ($currentStock < $item['quantity']) {
                    $stockConflicts[] = [
                        'product_id' => $item['product_id'],
                        'product_name' => $product->name,
                        'requested' => $item['quantity'],
                        'available' => $currentStock,
                    ];
                }
            }

            if (!empty($stockConflicts)) {
                return [
                    'success' => false,
                    'type' => 'conflict',
                    'item' => $saleData,
                    'error' => 'Insufficient stock for products',
                    'stock_conflicts' => $stockConflicts,
                ];
            }

            // Crear o encontrar cliente
            $customer = null;
            if (isset($saleData['customer_id'])) {
                $customer = Customer::find($saleData['customer_id']);
            } elseif (isset($saleData['customer_offline_id'])) {
                $customer = Customer::where('offline_id', $saleData['customer_offline_id'])->first();
            }

            // Generar nuevo número de venta si no viene
            if (empty($saleData['sale_number'])) {
                $saleData['sale_number'] = 'SYNC-' . date('Ymd') . '-' . uniqid();
            }

            // Crear la venta
            $sale = Sale::create([
                'sale_number' => $saleData['sale_number'],
                'customer_id' => $customer?->id,
                'user_id' => $this->userId,
                'subtotal' => $saleData['subtotal'],
                'discount_percentage' => $saleData['discount_percentage'] ?? 0,
                'discount_amount' => $saleData['discount_amount'] ?? 0,
                'tax_amount' => $saleData['tax_amount'] ?? 0,
                'total' => $saleData['total'],
                'payment_method' => $saleData['payment_method'],
                'payment_reference' => $saleData['payment_reference'] ?? null,
                'status' => 'completed',
                'sale_type' => 'mobile',
                'notes' => $saleData['notes'] ?? null,
                'offline_id' => $saleData['offline_id'],
                'sold_at' => Carbon::parse($saleData['sold_at']),
                'created_at' => Carbon::parse($saleData['created_at']),
            ]);

            // Crear items de venta y actualizar inventario
            foreach ($saleData['items'] as $itemData) {
                $product = Product::find($itemData['product_id']);
                
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $itemData['unit_price'],
                    'discount_percentage' => $itemData['discount_percentage'] ?? 0,
                    'discount_amount' => $itemData['discount_amount'] ?? 0,
                    'tax_rate' => $product->tax_rate ?? 0,
                    'tax_amount' => $itemData['tax_amount'] ?? 0,
                    'total' => $itemData['total'],
                ]);

                // Actualizar inventario
                if ($product->inventory) {
                    $product->inventory->decrement('current_stock', $itemData['quantity']);
                } else {
                    Inventory::create([
                        'product_id' => $product->id,
                        'current_stock' => -$itemData['quantity'],
                        'min_stock' => 0,
                        'max_stock' => 0,
                    ]);
                }
            }

            return [
                'success' => true,
                'type' => 'sale',
                'item' => $saleData,
                'created_id' => $sale->id,
                'sale_number' => $sale->sale_number,
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'type' => 'error',
                'item' => $saleData,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Procesar cliente offline
     */
    protected function processCustomer(array $customerData): array
    {
        try {
            // Verificar si el cliente ya existe por offline_id
            $existingCustomer = Customer::where('offline_id', $customerData['offline_id'])->first();
            
            if ($existingCustomer) {
                // Actualizar datos si hay cambios
                $updated = $existingCustomer->update([
                    'name' => $customerData['name'],
                    'email' => $customerData['email'] ?? $existingCustomer->email,
                    'phone' => $customerData['phone'] ?? $existingCustomer->phone,
                    'identification' => $customerData['identification'] ?? $existingCustomer->identification,
                ]);

                return [
                    'success' => true,
                    'type' => 'customer_update',
                    'item' => $customerData,
                    'existing_id' => $existingCustomer->id,
                    'updated' => $updated,
                ];
            }

            // Verificar duplicados por email o identificación
            $duplicateQuery = Customer::query();
            if (!empty($customerData['email'])) {
                $duplicateQuery->where('email', $customerData['email']);
            }
            if (!empty($customerData['identification'])) {
                $duplicateQuery->orWhere('identification', $customerData['identification']);
            }
            
            $duplicate = $duplicateQuery->first();
            if ($duplicate) {
                return [
                    'success' => false,
                    'type' => 'conflict',
                    'item' => $customerData,
                    'error' => 'Customer with same email or identification already exists',
                    'existing_id' => $duplicate->id,
                ];
            }

            // Crear nuevo cliente
            $customer = Customer::create([
                'name' => $customerData['name'],
                'email' => $customerData['email'] ?? null,
                'phone' => $customerData['phone'] ?? null,
                'identification' => $customerData['identification'] ?? null,
                'is_active' => true,
                'offline_id' => $customerData['offline_id'],
                'created_at' => Carbon::parse($customerData['created_at']),
            ]);

            return [
                'success' => true,
                'type' => 'customer',
                'item' => $customerData,
                'created_id' => $customer->id,
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'type' => 'error',
                'item' => $customerData,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Procesar ajuste de inventario offline
     */
    protected function processInventoryAdjustment(array $adjustmentData): array
    {
        try {
            $product = Product::find($adjustmentData['product_id']);
            if (!$product) {
                return [
                    'success' => false,
                    'type' => 'error',
                    'item' => $adjustmentData,
                    'error' => "Product {$adjustmentData['product_id']} not found",
                ];
            }

            // Verificar si el ajuste ya fue procesado
            if (isset($adjustmentData['offline_id'])) {
                // Aquí podrías verificar en una tabla de ajustes de inventario
                // Por simplicidad, asumimos que no existe
            }

            $inventory = $product->inventory;
            if (!$inventory) {
                $inventory = Inventory::create([
                    'product_id' => $product->id,
                    'current_stock' => 0,
                    'min_stock' => 0,
                    'max_stock' => 0,
                ]);
            }

            $oldStock = $inventory->current_stock;
            $adjustment = $adjustmentData['quantity'];
            $newStock = $oldStock + $adjustment;

            if ($newStock < 0 && $adjustmentData['type'] === 'sale') {
                return [
                    'success' => false,
                    'type' => 'conflict',
                    'item' => $adjustmentData,
                    'error' => 'Insufficient stock for adjustment',
                    'current_stock' => $oldStock,
                    'requested_adjustment' => $adjustment,
                ];
            }

            $inventory->update(['current_stock' => $newStock]);

            return [
                'success' => true,
                'type' => 'inventory_adjustment',
                'item' => $adjustmentData,
                'old_stock' => $oldStock,
                'new_stock' => $newStock,
                'adjustment' => $adjustment,
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'type' => 'error',
                'item' => $adjustmentData,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Notificar al usuario sobre problemas de sincronización
     */
    protected function notifyUserOfSyncIssues(array $syncResults): void
    {
        // Aquí podrías enviar una notificación push, email, o almacenar en BD
        Log::info('User should be notified of sync issues', [
            'user_id' => $this->userId,
            'tenant_id' => $this->tenantId,
            'conflicts' => $syncResults['conflicts'],
            'errors' => $syncResults['errors'],
            'success' => $syncResults['success'],
        ]);

        // Ejemplo de notificación (requeriría implementar el sistema de notificaciones)
        /*
        $user = User::find($this->userId);
        if ($user && $user->fcm_token) {
            $message = "Sincronización completada con {$syncResults['conflicts']} conflictos y {$syncResults['errors']} errores.";
            
            // Enviar notificación push
            // PushNotificationService::send($user->fcm_token, 'Sincronización', $message);
        }
        */
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Offline data sync job failed', [
            'user_id' => $this->userId,
            'tenant_id' => $this->tenantId,
            'error' => $exception->getMessage(),
            'trace' => $exception->getTraceAsString(),
        ]);

        // Notificar al usuario del fallo
        $this->notifyUserOfSyncFailure($exception);
    }

    protected function notifyUserOfSyncFailure(\Throwable $exception): void
    {
        Log::error('Sync failed - user should be notified', [
            'user_id' => $this->userId,
            'tenant_id' => $this->tenantId,
            'error' => $exception->getMessage(),
        ]);
    }
}