<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use App\Jobs\Mobile\SyncOfflineDataJob;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Category;
use App\Models\Sale;
use Carbon\Carbon;

class SyncController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum']);
        $this->middleware(['mobile.api.guard']);
        $this->middleware(['tenant.permissions:mobile-sync']);
    }

    /**
     * Sincronizar datos desde dispositivo móvil al servidor
     */
    public function syncToServer(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'data' => 'required|array|min:1',
                'data.*.type' => 'required|string|in:sale,customer,inventory_adjustment',
                'data.*.data' => 'required|array',
                'sync_timestamp' => 'required|string',
                'device_id' => 'nullable|string|max:255',
                'force_sync' => 'nullable|boolean',
            ]);

            $userId = auth()->id();
            $tenantId = tenant('id');
            $deviceId = $validated['device_id'] ?? 'unknown';
            $forceSync = $validated['force_sync'] ?? false;

            // Verificar si ya hay una sincronización en progreso para este usuario
            $syncLockKey = "mobile_sync_lock_{$tenantId}_{$userId}";
            
            if (!$forceSync && Cache::has($syncLockKey)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ya hay una sincronización en progreso',
                    'data' => [
                        'sync_in_progress' => true,
                        'estimated_time' => Cache::get($syncLockKey . '_estimated_time'),
                    ],
                ], 409);
            }

            // Establecer lock de sincronización
            $estimatedTime = count($validated['data']) * 2; // 2 segundos por ítem estimado
            Cache::put($syncLockKey, true, 600); // 10 minutos máximo
            Cache::put($syncLockKey . '_estimated_time', $estimatedTime, 600);

            // Validar integridad básica de los datos
            $validationErrors = $this->validateSyncData($validated['data']);
            if (!empty($validationErrors)) {
                Cache::forget($syncLockKey);
                Cache::forget($syncLockKey . '_estimated_time');
                
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de sincronización inválidos',
                    'errors' => $validationErrors,
                ], 422);
            }

            // Despachar job de sincronización
            $job = new SyncOfflineDataJob($validated['data'], $userId, $tenantId);
            dispatch($job);

            Log::info('Sync job dispatched', [
                'user_id' => $userId,
                'tenant_id' => $tenantId,
                'device_id' => $deviceId,
                'items_count' => count($validated['data']),
                'sync_timestamp' => $validated['sync_timestamp'],
            ]);

            // Limpiar lock después de un tiempo
            Cache::put($syncLockKey . '_cleanup', true, $estimatedTime + 30);

            return response()->json([
                'success' => true,
                'message' => 'Sincronización iniciada',
                'data' => [
                    'sync_id' => uniqid('sync_', true),
                    'estimated_time_seconds' => $estimatedTime,
                    'items_count' => count($validated['data']),
                    'status' => 'processing',
                    'check_status_url' => route('api.mobile.sync.status'),
                ],
            ], 202);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Sync to server error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al iniciar sincronización',
                'error' => app()->environment('local') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Obtener datos del servidor para sincronizar al dispositivo móvil
     */
    public function syncFromServer(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'last_sync_timestamp' => 'nullable|string',
                'requested_data' => 'nullable|array',
                'requested_data.*' => 'string|in:products,customers,categories',
                'limit' => 'nullable|integer|min:1|max:1000',
            ]);

            $lastSync = $validated['last_sync_timestamp'] 
                ? Carbon::parse($validated['last_sync_timestamp'])
                : Carbon::now()->subDays(7); // Por defecto últimos 7 días

            $requestedData = $validated['requested_data'] ?? ['products', 'customers', 'categories'];
            $limit = $validated['limit'] ?? 500;

            $syncData = [];

            // Productos actualizados
            if (in_array('products', $requestedData)) {
                $products = Product::with(['category:id,name', 'inventory'])
                    ->where('updated_at', '>', $lastSync)
                    ->where('is_active', true)
                    ->where('is_sellable', true)
                    ->limit($limit)
                    ->get();

                $syncData['products'] = $products->map(function ($product) {
                    $inventory = $product->inventory;
                    
                    return [
                        'id' => $product->id,
                        'name' => $product->name,
                        'description' => $product->description,
                        'sku' => $product->sku,
                        'barcode' => $product->barcode,
                        'price' => (float) $product->price,
                        'cost' => (float) $product->cost,
                        'category_id' => $product->category_id,
                        'category_name' => $product->category?->name,
                        'inventory' => [
                            'current_stock' => (float) ($inventory?->current_stock ?? 0),
                            'min_stock' => (float) ($inventory?->min_stock ?? 0),
                            'max_stock' => (float) ($inventory?->max_stock ?? 0),
                        ],
                        'tax_rate' => (float) ($product->tax_rate ?? 0),
                        'is_active' => $product->is_active,
                        'image' => $product->image,
                        'updated_at' => $product->updated_at->toISOString(),
                    ];
                });
            }

            // Clientes actualizados
            if (in_array('customers', $requestedData)) {
                $customers = Customer::where('updated_at', '>', $lastSync)
                    ->where('is_active', true)
                    ->limit($limit)
                    ->get();

                $syncData['customers'] = $customers->map(function ($customer) {
                    return [
                        'id' => $customer->id,
                        'name' => $customer->name,
                        'email' => $customer->email,
                        'phone' => $customer->phone,
                        'identification' => $customer->identification,
                        'is_active' => $customer->is_active,
                        'updated_at' => $customer->updated_at->toISOString(),
                    ];
                });
            }

            // Categorías actualizadas
            if (in_array('categories', $requestedData)) {
                $categories = Category::where('updated_at', '>', $lastSync)
                    ->where('is_active', true)
                    ->limit($limit)
                    ->get();

                $syncData['categories'] = $categories->map(function ($category) {
                    return [
                        'id' => $category->id,
                        'name' => $category->name,
                        'description' => $category->description,
                        'color' => $category->color,
                        'is_active' => $category->is_active,
                        'updated_at' => $category->updated_at->toISOString(),
                    ];
                });
            }

            // Información adicional para el cliente móvil
            $metadata = [
                'sync_timestamp' => now()->toISOString(),
                'server_time' => now()->toISOString(),
                'last_sync_provided' => $validated['last_sync_timestamp'],
                'items_count' => array_sum(array_map('count', $syncData)),
                'tenant_id' => tenant('id'),
                'user_permissions' => auth()->user()
                    ->getAllPermissions()
                    ->filter(fn($p) => str_starts_with($p->name, 'mobile-'))
                    ->pluck('name'),
            ];

            Log::info('Sync from server completed', [
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
                'last_sync' => $lastSync->toISOString(),
                'items_count' => $metadata['items_count'],
                'requested_data' => $requestedData,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Datos sincronizados desde servidor',
                'data' => $syncData,
                'meta' => $metadata,
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Sync from server error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al sincronizar desde servidor',
                'error' => app()->environment('local') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Obtener estado de sincronización
     */
    public function getSyncStatus(Request $request): JsonResponse
    {
        try {
            $userId = auth()->id();
            $tenantId = tenant('id');
            $syncLockKey = "mobile_sync_lock_{$tenantId}_{$userId}";

            $syncInProgress = Cache::has($syncLockKey);
            $estimatedTime = Cache::get($syncLockKey . '_estimated_time', 0);

            // Obtener últimas actividades de sincronización (podrías almacenar esto en BD)
            $recentSyncActivities = []; // Implementar según necesidades

            return response()->json([
                'success' => true,
                'message' => 'Estado de sincronización obtenido',
                'data' => [
                    'sync_in_progress' => $syncInProgress,
                    'estimated_time_remaining' => max(0, $estimatedTime - 30), // Estimado
                    'last_successful_sync' => null, // Implementar
                    'recent_activities' => $recentSyncActivities,
                    'server_time' => now()->toISOString(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Get sync status error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener estado de sincronización',
            ], 500);
        }
    }

    /**
     * Resolver conflictos de sincronización manualmente
     */
    public function resolveConflicts(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'conflicts' => 'required|array|min:1',
                'conflicts.*.conflict_id' => 'required|string',
                'conflicts.*.resolution' => 'required|string|in:keep_server,keep_mobile,merge',
                'conflicts.*.data' => 'nullable|array',
            ]);

            // Procesar resolución de conflictos
            $resolvedConflicts = [];
            $errors = [];

            foreach ($validated['conflicts'] as $conflict) {
                try {
                    $result = $this->resolveConflict(
                        $conflict['conflict_id'],
                        $conflict['resolution'],
                        $conflict['data'] ?? []
                    );
                    $resolvedConflicts[] = $result;
                } catch (\Exception $e) {
                    $errors[] = [
                        'conflict_id' => $conflict['conflict_id'],
                        'error' => $e->getMessage(),
                    ];
                }
            }

            Log::info('Conflicts resolution completed', [
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
                'resolved_count' => count($resolvedConflicts),
                'errors_count' => count($errors),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Conflictos resueltos',
                'data' => [
                    'resolved' => $resolvedConflicts,
                    'errors' => $errors,
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Resolve conflicts error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al resolver conflictos',
            ], 500);
        }
    }

    /**
     * Obtener información de conectividad y estado del servidor
     */
    public function healthCheck(Request $request): JsonResponse
    {
        try {
            $startTime = microtime(true);
            
            // Verificar conexión a base de datos
            $dbStatus = 'ok';
            $dbLatency = 0;
            try {
                $dbStart = microtime(true);
                DB::select('SELECT 1');
                $dbLatency = (microtime(true) - $dbStart) * 1000;
            } catch (\Exception $e) {
                $dbStatus = 'error';
                $dbLatency = null;
            }

            // Verificar cache
            $cacheStatus = 'ok';
            try {
                Cache::put('health_check_test', 'ok', 5);
                $cacheTest = Cache::get('health_check_test');
                if ($cacheTest !== 'ok') {
                    $cacheStatus = 'error';
                }
                Cache::forget('health_check_test');
            } catch (\Exception $e) {
                $cacheStatus = 'error';
            }

            $totalLatency = (microtime(true) - $startTime) * 1000;

            $healthData = [
                'status' => ($dbStatus === 'ok' && $cacheStatus === 'ok') ? 'healthy' : 'degraded',
                'server_time' => now()->toISOString(),
                'response_time_ms' => round($totalLatency, 2),
                'services' => [
                    'database' => [
                        'status' => $dbStatus,
                        'latency_ms' => $dbLatency ? round($dbLatency, 2) : null,
                    ],
                    'cache' => [
                        'status' => $cacheStatus,
                    ],
                    'queue' => [
                        'status' => 'ok', // Simplificado, podrías verificar realmente
                    ],
                ],
                'tenant_id' => tenant('id'),
                'user_authenticated' => auth()->check(),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Health check completed',
                'data' => $healthData,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Health check failed',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Validar integridad de datos de sincronización
     */
    protected function validateSyncData(array $data): array
    {
        $errors = [];

        foreach ($data as $index => $item) {
            switch ($item['type']) {
                case 'sale':
                    $saleErrors = $this->validateSaleData($item['data'], $index);
                    if (!empty($saleErrors)) {
                        $errors["data.{$index}"] = $saleErrors;
                    }
                    break;
                    
                case 'customer':
                    $customerErrors = $this->validateCustomerData($item['data'], $index);
                    if (!empty($customerErrors)) {
                        $errors["data.{$index}"] = $customerErrors;
                    }
                    break;
                    
                case 'inventory_adjustment':
                    $inventoryErrors = $this->validateInventoryAdjustmentData($item['data'], $index);
                    if (!empty($inventoryErrors)) {
                        $errors["data.{$index}"] = $inventoryErrors;
                    }
                    break;
            }
        }

        return $errors;
    }

    protected function validateSaleData(array $saleData, int $index): array
    {
        $errors = [];

        $required = ['offline_id', 'items', 'total', 'payment_method', 'sold_at'];
        foreach ($required as $field) {
            if (empty($saleData[$field])) {
                $errors[] = "Missing required field: {$field}";
            }
        }

        if (!empty($saleData['items'])) {
            foreach ($saleData['items'] as $itemIndex => $item) {
                if (empty($item['product_id']) || empty($item['quantity']) || !isset($item['unit_price'])) {
                    $errors[] = "Invalid item data at index {$itemIndex}";
                }
            }
        }

        return $errors;
    }

    protected function validateCustomerData(array $customerData, int $index): array
    {
        $errors = [];

        if (empty($customerData['name'])) {
            $errors[] = "Customer name is required";
        }

        if (empty($customerData['offline_id'])) {
            $errors[] = "Customer offline_id is required";
        }

        return $errors;
    }

    protected function validateInventoryAdjustmentData(array $adjustmentData, int $index): array
    {
        $errors = [];

        $required = ['product_id', 'quantity', 'type'];
        foreach ($required as $field) {
            if (empty($adjustmentData[$field])) {
                $errors[] = "Missing required field: {$field}";
            }
        }

        return $errors;
    }

    protected function resolveConflict(string $conflictId, string $resolution, array $data): array
    {
        // Implementación simplificada - en un sistema real, 
        // tendrías una tabla para almacenar conflictos y su resolución
        
        Log::info('Conflict resolved', [
            'conflict_id' => $conflictId,
            'resolution' => $resolution,
            'user_id' => auth()->id(),
            'tenant_id' => tenant('id'),
        ]);

        return [
            'conflict_id' => $conflictId,
            'resolution' => $resolution,
            'status' => 'resolved',
            'resolved_at' => now()->toISOString(),
        ];
    }
}