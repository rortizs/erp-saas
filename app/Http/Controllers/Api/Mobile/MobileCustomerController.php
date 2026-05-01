<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use App\Models\Customer;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;

class MobileCustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum']);
        $this->middleware(['mobile.api.guard']);
        $this->middleware(['tenant.permissions:mobile-customers,mobile-sales']);
    }

    /**
     * Listar clientes con filtros optimizados para móvil
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'search' => 'nullable|string|max:255',
                'email' => 'nullable|email|max:255',
                'phone' => 'nullable|string|max:20',
                'identification' => 'nullable|string|max:20',
                'has_purchases' => 'nullable|boolean',
                'active_only' => 'nullable|boolean',
                'sort_by' => 'nullable|string|in:name,email,created_at,last_purchase,total_spent',
                'sort_direction' => 'nullable|string|in:asc,desc',
                'per_page' => 'nullable|integer|min:1|max:100',
                'include_stats' => 'nullable|boolean',
            ]);

            $query = Customer::query();

            // Aplicar filtros básicos
            if ($validated['active_only'] ?? true) {
                $query->where('is_active', true);
            }

            // Búsqueda por texto
            if (!empty($validated['search'])) {
                $search = $validated['search'];
                $query->where(function (Builder $q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('email', 'LIKE', "%{$search}%")
                      ->orWhere('phone', 'LIKE', "%{$search}%")
                      ->orWhere('identification', 'LIKE', "%{$search}%");
                });
            }

            // Filtros específicos
            if (!empty($validated['email'])) {
                $query->where('email', 'LIKE', "%{$validated['email']}%");
            }

            if (!empty($validated['phone'])) {
                $query->where('phone', 'LIKE', "%{$validated['phone']}%");
            }

            if (!empty($validated['identification'])) {
                $query->where('identification', $validated['identification']);
            }

            // Filtro por clientes con compras
            if ($validated['has_purchases'] ?? false) {
                $query->whereHas('sales', function (Builder $q) {
                    $q->where('status', 'completed');
                });
            }

            // Incluir estadísticas de ventas si se requiere
            if ($validated['include_stats'] ?? false) {
                $query->withCount(['sales as total_purchases' => function (Builder $q) {
                    $q->where('status', 'completed');
                }])
                ->withSum(['sales as total_spent' => function (Builder $q) {
                    $q->where('status', 'completed');
                }], 'total')
                ->with(['sales' => function ($q) {
                    $q->where('status', 'completed')
                      ->latest()
                      ->take(1)
                      ->select('id', 'customer_id', 'total', 'created_at');
                }]);
            }

            // Ordenamiento
            $sortBy = $validated['sort_by'] ?? 'name';
            $sortDirection = $validated['sort_direction'] ?? 'asc';

            switch ($sortBy) {
                case 'last_purchase':
                    $query->leftJoin('sales', function ($join) {
                        $join->on('customers.id', '=', 'sales.customer_id')
                             ->where('sales.status', '=', 'completed');
                    })
                    ->orderBy('sales.created_at', $sortDirection)
                    ->select('customers.*');
                    break;
                case 'total_spent':
                    if (!($validated['include_stats'] ?? false)) {
                        $query->withSum(['sales as total_spent' => function (Builder $q) {
                            $q->where('status', 'completed');
                        }], 'total');
                    }
                    $query->orderBy('total_spent', $sortDirection);
                    break;
                default:
                    $query->orderBy($sortBy, $sortDirection);
                    break;
            }

            // Paginación
            $perPage = min($validated['per_page'] ?? 20, 100);
            $customers = $query->paginate($perPage);

            // Transformar datos
            $customers->getCollection()->transform(function ($customer) use ($validated) {
                $data = [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'identification' => $customer->identification,
                    'address' => $customer->address,
                    'is_active' => $customer->is_active,
                    'created_at' => $customer->created_at->toISOString(),
                    'updated_at' => $customer->updated_at->toISOString(),
                ];

                // Incluir estadísticas si se solicitaron
                if ($validated['include_stats'] ?? false) {
                    $lastSale = $customer->sales->first();
                    
                    $data['stats'] = [
                        'total_purchases' => (int) ($customer->total_purchases ?? 0),
                        'total_spent' => (float) ($customer->total_spent ?? 0),
                        'avg_purchase' => $customer->total_purchases > 0 
                            ? round(($customer->total_spent ?? 0) / $customer->total_purchases, 2) 
                            : 0,
                        'last_purchase' => $lastSale ? [
                            'id' => $lastSale->id,
                            'total' => (float) $lastSale->total,
                            'date' => $lastSale->created_at->toISOString(),
                            'days_ago' => $lastSale->created_at->diffInDays(now()),
                        ] : null,
                    ];
                }

                return $data;
            });

            return response()->json([
                'success' => true,
                'message' => 'Clientes obtenidos exitosamente',
                'data' => $customers,
                'meta' => [
                    'search_term' => $validated['search'] ?? null,
                    'filters_applied' => array_filter([
                        'email' => $validated['email'] ?? null,
                        'phone' => $validated['phone'] ?? null,
                        'identification' => $validated['identification'] ?? null,
                        'has_purchases' => $validated['has_purchases'] ?? null,
                    ]),
                    'sort' => [
                        'by' => $sortBy,
                        'direction' => $sortDirection,
                    ],
                    'includes_stats' => $validated['include_stats'] ?? false,
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile customers index error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener clientes',
            ], 500);
        }
    }

    /**
     * Crear nuevo cliente desde móvil
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'nullable|email|max:255|unique:customers,email',
                'phone' => 'nullable|string|max:20',
                'identification' => 'nullable|string|max:20|unique:customers,identification',
                'address' => 'nullable|string|max:500',
                'notes' => 'nullable|string|max:1000',
                'is_active' => 'nullable|boolean',
            ]);

            DB::beginTransaction();

            $customer = Customer::create([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'identification' => $validated['identification'] ?? null,
                'address' => $validated['address'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            DB::commit();

            Log::info('Mobile customer created', [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Cliente creado exitosamente',
                'data' => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'identification' => $customer->identification,
                    'address' => $customer->address,
                    'is_active' => $customer->is_active,
                    'created_at' => $customer->created_at->toISOString(),
                ],
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Mobile customer store error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al crear cliente',
            ], 500);
        }
    }

    /**
     * Obtener cliente por ID con detalles completos
     */
    public function show(Request $request, int $customerId): JsonResponse
    {
        try {
            $customer = Customer::with([
                'sales' => function ($query) {
                    $query->where('status', 'completed')
                          ->latest()
                          ->take(10)
                          ->select('id', 'customer_id', 'sale_number', 'total', 'payment_method', 'created_at');
                }
            ])
            ->withCount(['sales as total_purchases' => function (Builder $q) {
                $q->where('status', 'completed');
            }])
            ->withSum(['sales as total_spent' => function (Builder $q) {
                $q->where('status', 'completed');
            }], 'total')
            ->find($customerId);

            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cliente no encontrado',
                ], 404);
            }

            // Calcular estadísticas adicionales
            $lastPurchase = $customer->sales->first();
            $avgPurchase = $customer->total_purchases > 0 
                ? round($customer->total_spent / $customer->total_purchases, 2) 
                : 0;

            // Calcular frecuencia de compras
            $firstPurchase = $customer->sales()
                ->where('status', 'completed')
                ->oldest()
                ->first();

            $purchaseFrequency = null;
            if ($firstPurchase && $customer->total_purchases > 1) {
                $daysSinceFirst = $firstPurchase->created_at->diffInDays(now());
                $purchaseFrequency = $daysSinceFirst > 0 
                    ? round($customer->total_purchases / ($daysSinceFirst / 30), 2) // Compras por mes
                    : 0;
            }

            // Productos favoritos
            $favoriteProducts = DB::table('sale_items')
                ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->join('products', 'sale_items.product_id', '=', 'products.id')
                ->where('sales.customer_id', $customer->id)
                ->where('sales.status', 'completed')
                ->select([
                    'products.id',
                    'products.name',
                    DB::raw('SUM(sale_items.quantity) as total_quantity'),
                    DB::raw('COUNT(DISTINCT sales.id) as purchase_count')
                ])
                ->groupBy('products.id', 'products.name')
                ->orderByDesc('total_quantity')
                ->limit(5)
                ->get();

            $data = [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'identification' => $customer->identification,
                'address' => $customer->address,
                'notes' => $customer->notes,
                'is_active' => $customer->is_active,
                'stats' => [
                    'total_purchases' => (int) $customer->total_purchases,
                    'total_spent' => (float) $customer->total_spent,
                    'avg_purchase' => $avgPurchase,
                    'purchase_frequency_per_month' => $purchaseFrequency,
                    'last_purchase' => $lastPurchase ? [
                        'id' => $lastPurchase->id,
                        'sale_number' => $lastPurchase->sale_number,
                        'total' => (float) $lastPurchase->total,
                        'payment_method' => $lastPurchase->payment_method,
                        'date' => $lastPurchase->created_at->toISOString(),
                        'days_ago' => $lastPurchase->created_at->diffInDays(now()),
                    ] : null,
                    'customer_since_days' => $customer->created_at->diffInDays(now()),
                ],
                'favorite_products' => $favoriteProducts->map(function ($product) {
                    return [
                        'id' => $product->id,
                        'name' => $product->name,
                        'total_quantity' => (float) $product->total_quantity,
                        'purchase_count' => (int) $product->purchase_count,
                    ];
                }),
                'recent_purchases' => $customer->sales->map(function ($sale) {
                    return [
                        'id' => $sale->id,
                        'sale_number' => $sale->sale_number,
                        'total' => (float) $sale->total,
                        'payment_method' => $sale->payment_method,
                        'date' => $sale->created_at->toISOString(),
                        'days_ago' => $sale->created_at->diffInDays(now()),
                    ];
                }),
                'created_at' => $customer->created_at->toISOString(),
                'updated_at' => $customer->updated_at->toISOString(),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Cliente obtenido exitosamente',
                'data' => $data,
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile customer show error', [
                'error' => $e->getMessage(),
                'customer_id' => $customerId,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener cliente',
            ], 500);
        }
    }

    /**
     * Actualizar cliente desde móvil
     */
    public function update(Request $request, int $customerId): JsonResponse
    {
        try {
            $customer = Customer::find($customerId);

            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cliente no encontrado',
                ], 404);
            }

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'nullable|email|max:255|unique:customers,email,' . $customerId,
                'phone' => 'nullable|string|max:20',
                'identification' => 'nullable|string|max:20|unique:customers,identification,' . $customerId,
                'address' => 'nullable|string|max:500',
                'notes' => 'nullable|string|max:1000',
                'is_active' => 'nullable|boolean',
            ]);

            DB::beginTransaction();

            $customer->update([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? $customer->email,
                'phone' => $validated['phone'] ?? $customer->phone,
                'identification' => $validated['identification'] ?? $customer->identification,
                'address' => $validated['address'] ?? $customer->address,
                'notes' => $validated['notes'] ?? $customer->notes,
                'is_active' => $validated['is_active'] ?? $customer->is_active,
            ]);

            DB::commit();

            Log::info('Mobile customer updated', [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Cliente actualizado exitosamente',
                'data' => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'identification' => $customer->identification,
                    'address' => $customer->address,
                    'is_active' => $customer->is_active,
                    'updated_at' => $customer->updated_at->toISOString(),
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Mobile customer update error', [
                'error' => $e->getMessage(),
                'customer_id' => $customerId,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar cliente',
            ], 500);
        }
    }

    /**
     * Buscar clientes por múltiples criterios
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'query' => 'required|string|min:2|max:255',
                'fields' => 'nullable|array',
                'fields.*' => 'string|in:name,email,phone,identification',
                'limit' => 'nullable|integer|min:1|max:50',
                'include_inactive' => 'nullable|boolean',
            ]);

            $searchQuery = $validated['query'];
            $searchFields = $validated['fields'] ?? ['name', 'email', 'phone', 'identification'];
            $limit = $validated['limit'] ?? 10;

            $query = Customer::query();

            if (!($validated['include_inactive'] ?? false)) {
                $query->where('is_active', true);
            }

            // Construir búsqueda dinámica
            $query->where(function (Builder $q) use ($searchQuery, $searchFields) {
                foreach ($searchFields as $field) {
                    if ($field === 'identification') {
                        // Búsqueda exacta para identificación
                        $q->orWhere($field, $searchQuery);
                    } else {
                        // Búsqueda LIKE para otros campos
                        $q->orWhere($field, 'LIKE', "%{$searchQuery}%");
                    }
                }
            });

            $customers = $query->select(['id', 'name', 'email', 'phone', 'identification', 'is_active'])
                             ->limit($limit)
                             ->orderBy('name')
                             ->get();

            return response()->json([
                'success' => true,
                'message' => 'Búsqueda de clientes completada',
                'data' => $customers->map(function ($customer) {
                    return [
                        'id' => $customer->id,
                        'name' => $customer->name,
                        'email' => $customer->email,
                        'phone' => $customer->phone,
                        'identification' => $customer->identification,
                        'is_active' => $customer->is_active,
                    ];
                }),
                'meta' => [
                    'query' => $searchQuery,
                    'searched_fields' => $searchFields,
                    'results_count' => $customers->count(),
                    'limit' => $limit,
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile customer search error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error en la búsqueda de clientes',
            ], 500);
        }
    }

    /**
     * Obtener historial de compras de un cliente
     */
    public function purchaseHistory(Request $request, int $customerId): JsonResponse
    {
        try {
            $validated = $request->validate([
                'per_page' => 'nullable|integer|min:1|max:50',
                'status' => 'nullable|string|in:completed,pending,cancelled',
                'date_from' => 'nullable|date',
                'date_to' => 'nullable|date',
            ]);

            $customer = Customer::find($customerId);

            if (!$customer) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cliente no encontrado',
                ], 404);
            }

            $query = $customer->sales()->with(['items:id,sale_id,product_name,quantity,unit_price,total']);

            // Filtros
            if (isset($validated['status'])) {
                $query->where('status', $validated['status']);
            } else {
                $query->where('status', 'completed'); // Por defecto solo completadas
            }

            if (isset($validated['date_from'])) {
                $query->whereDate('created_at', '>=', $validated['date_from']);
            }

            if (isset($validated['date_to'])) {
                $query->whereDate('created_at', '<=', $validated['date_to']);
            }

            $perPage = min($validated['per_page'] ?? 15, 50);
            $sales = $query->orderByDesc('created_at')->paginate($perPage);

            $sales->getCollection()->transform(function ($sale) {
                return [
                    'id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'total' => (float) $sale->total,
                    'subtotal' => (float) $sale->subtotal,
                    'tax_amount' => (float) $sale->tax_amount,
                    'discount_amount' => (float) $sale->discount_amount,
                    'payment_method' => $sale->payment_method,
                    'status' => $sale->status,
                    'items_count' => $sale->items->count(),
                    'items' => $sale->items->map(function ($item) {
                        return [
                            'product_name' => $item->product_name,
                            'quantity' => (float) $item->quantity,
                            'unit_price' => (float) $item->unit_price,
                            'total' => (float) $item->total,
                        ];
                    }),
                    'created_at' => $sale->created_at->toISOString(),
                    'days_ago' => $sale->created_at->diffInDays(now()),
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Historial de compras obtenido',
                'data' => [
                    'customer' => [
                        'id' => $customer->id,
                        'name' => $customer->name,
                    ],
                    'purchases' => $sales,
                ],
                'meta' => [
                    'filters' => [
                        'status' => $validated['status'] ?? 'completed',
                        'date_from' => $validated['date_from'] ?? null,
                        'date_to' => $validated['date_to'] ?? null,
                    ],
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile customer purchase history error', [
                'error' => $e->getMessage(),
                'customer_id' => $customerId,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener historial de compras',
            ], 500);
        }
    }

    /**
     * Obtener estadísticas de clientes
     */
    public function stats(Request $request): JsonResponse
    {
        try {
            $stats = [
                'total_customers' => Customer::where('is_active', true)->count(),
                'inactive_customers' => Customer::where('is_active', false)->count(),
                'customers_with_purchases' => Customer::whereHas('sales', function (Builder $q) {
                    $q->where('status', 'completed');
                })->count(),
                'new_customers_this_month' => Customer::where('created_at', '>=', now()->startOfMonth())->count(),
                'top_customers' => Customer::withSum(['sales as total_spent' => function (Builder $q) {
                        $q->where('status', 'completed');
                    }], 'total')
                    ->withCount(['sales as total_purchases' => function (Builder $q) {
                        $q->where('status', 'completed');
                    }])
                    ->having('total_spent', '>', 0)
                    ->orderByDesc('total_spent')
                    ->limit(10)
                    ->get(['id', 'name', 'email'])
                    ->map(function ($customer) {
                        return [
                            'id' => $customer->id,
                            'name' => $customer->name,
                            'email' => $customer->email,
                            'total_spent' => (float) $customer->total_spent,
                            'total_purchases' => (int) $customer->total_purchases,
                            'avg_purchase' => $customer->total_purchases > 0 
                                ? round($customer->total_spent / $customer->total_purchases, 2) 
                                : 0,
                        ];
                    }),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Estadísticas de clientes obtenidas',
                'data' => $stats,
                'meta' => [
                    'generated_at' => now()->toISOString(),
                    'user_id' => auth()->id(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile customer stats error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener estadísticas de clientes',
            ], 500);
        }
    }
}