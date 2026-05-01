<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Models\Product;
use App\Models\Category;
use App\Models\Inventory;
use Illuminate\Database\Eloquent\Builder;

class MobileProductController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum']);
        $this->middleware(['mobile.api.guard']);
        $this->middleware(['tenant.permissions:mobile-products,mobile-inventory']);
    }

    /**
     * Listar productos con filtros optimizados para móvil
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'search' => 'nullable|string|max:255',
                'category_id' => 'nullable|integer|exists:categories,id',
                'barcode' => 'nullable|string|max:255',
                'price_min' => 'nullable|numeric|min:0',
                'price_max' => 'nullable|numeric|min:0',
                'in_stock_only' => 'nullable|boolean',
                'low_stock_only' => 'nullable|boolean',
                'sort_by' => 'nullable|string|in:name,price,stock,created_at,updated_at',
                'sort_direction' => 'nullable|string|in:asc,desc',
                'per_page' => 'nullable|integer|min:1|max:100',
                'page' => 'nullable|integer|min:1',
                'include_inactive' => 'nullable|boolean',
            ]);

            // Construir query optimizada
            $query = Product::with(['category:id,name,color', 'inventory'])
                ->select([
                    'id', 'name', 'description', 'sku', 'barcode', 
                    'price', 'cost', 'category_id', 'tax_rate', 
                    'image', 'is_active', 'is_sellable', 'created_at', 'updated_at'
                ]);

            // Filtros básicos
            if (!($validated['include_inactive'] ?? false)) {
                $query->where('is_active', true);
            }
            
            $query->where('is_sellable', true);

            // Búsqueda por texto
            if (!empty($validated['search'])) {
                $search = $validated['search'];
                $query->where(function (Builder $q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('description', 'LIKE', "%{$search}%")
                      ->orWhere('sku', 'LIKE', "%{$search}%")
                      ->orWhere('barcode', 'LIKE', "%{$search}%");
                });
            }

            // Filtro por código de barras exacto
            if (!empty($validated['barcode']) && empty($validated['search'])) {
                $query->where('barcode', $validated['barcode']);
            }

            // Filtro por categoría
            if (!empty($validated['category_id'])) {
                $query->where('category_id', $validated['category_id']);
            }

            // Filtros por precio
            if (isset($validated['price_min'])) {
                $query->where('price', '>=', $validated['price_min']);
            }
            if (isset($validated['price_max'])) {
                $query->where('price', '<=', $validated['price_max']);
            }

            // Filtros de inventario
            if ($validated['in_stock_only'] ?? false) {
                $query->whereHas('inventory', function (Builder $q) {
                    $q->where('current_stock', '>', 0);
                });
            }

            if ($validated['low_stock_only'] ?? false) {
                $query->whereHas('inventory', function (Builder $q) {
                    $q->whereColumn('current_stock', '<=', 'min_stock');
                });
            }

            // Ordenamiento
            $sortBy = $validated['sort_by'] ?? 'name';
            $sortDirection = $validated['sort_direction'] ?? 'asc';

            if ($sortBy === 'stock') {
                $query->leftJoin('inventories', 'products.id', '=', 'inventories.product_id')
                      ->orderBy('inventories.current_stock', $sortDirection)
                      ->select('products.*');
            } else {
                $query->orderBy($sortBy, $sortDirection);
            }

            // Paginación
            $perPage = min($validated['per_page'] ?? 20, 100);
            $products = $query->paginate($perPage);

            // Transformar datos para respuesta optimizada
            $products->getCollection()->transform(function ($product) {
                $inventory = $product->inventory;
                $currentStock = $inventory?->current_stock ?? 0;
                $minStock = $inventory?->min_stock ?? 0;

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'price' => (float) $product->price,
                    'cost' => (float) $product->cost,
                    'category' => $product->category ? [
                        'id' => $product->category->id,
                        'name' => $product->category->name,
                        'color' => $product->category->color ?? '#6B7280',
                    ] : null,
                    'stock' => [
                        'current' => (float) $currentStock,
                        'min' => (float) $minStock,
                        'max' => (float) ($inventory?->max_stock ?? 0),
                        'is_low' => $currentStock <= $minStock && $minStock > 0,
                        'is_out' => $currentStock <= 0,
                    ],
                    'tax_rate' => (float) ($product->tax_rate ?? 0),
                    'image' => $product->image,
                    'is_active' => $product->is_active,
                    'updated_at' => $product->updated_at->toISOString(),
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Productos obtenidos exitosamente',
                'data' => $products,
                'meta' => [
                    'search_term' => $validated['search'] ?? null,
                    'filters_applied' => array_filter([
                        'category_id' => $validated['category_id'] ?? null,
                        'price_range' => isset($validated['price_min']) || isset($validated['price_max']),
                        'stock_filters' => ($validated['in_stock_only'] ?? false) || ($validated['low_stock_only'] ?? false),
                    ]),
                    'sort' => [
                        'by' => $sortBy,
                        'direction' => $sortDirection,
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
            Log::error('Mobile products index error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener productos',
            ], 500);
        }
    }

    /**
     * Obtener producto por ID con detalles completos
     */
    public function show(Request $request, int $productId): JsonResponse
    {
        try {
            $product = Product::with([
                'category:id,name,description,color',
                'inventory',
                'sales' => function ($query) {
                    $query->where('created_at', '>=', now()->subDays(30))
                          ->selectRaw('product_id, COUNT(*) as sales_count, SUM(quantity) as total_sold')
                          ->groupBy('product_id');
                }
            ])->find($productId);

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Producto no encontrado',
                ], 404);
            }

            $inventory = $product->inventory;
            $currentStock = $inventory?->current_stock ?? 0;
            $minStock = $inventory?->min_stock ?? 0;
            $maxStock = $inventory?->max_stock ?? 0;

            // Calcular estadísticas de ventas
            $salesStats = $product->sales->first();
            $totalSold = $salesStats?->total_sold ?? 0;
            $salesCount = $salesStats?->sales_count ?? 0;

            // Calcular rotación de inventario
            $inventoryTurnover = $currentStock > 0 ? ($totalSold / $currentStock) : 0;

            $data = [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'price' => (float) $product->price,
                'cost' => (float) $product->cost,
                'margin' => $product->price > 0 ? (($product->price - $product->cost) / $product->price) * 100 : 0,
                'category' => $product->category ? [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                    'description' => $product->category->description,
                    'color' => $product->category->color ?? '#6B7280',
                ] : null,
                'inventory' => [
                    'current_stock' => (float) $currentStock,
                    'min_stock' => (float) $minStock,
                    'max_stock' => (float) $maxStock,
                    'is_low_stock' => $currentStock <= $minStock && $minStock > 0,
                    'is_out_of_stock' => $currentStock <= 0,
                    'stock_status' => $this->getStockStatus($currentStock, $minStock, $maxStock),
                    'reorder_point' => (float) $minStock,
                    'inventory_turnover' => round($inventoryTurnover, 2),
                ],
                'sales_stats' => [
                    'total_sold_30_days' => (float) $totalSold,
                    'sales_count_30_days' => (int) $salesCount,
                    'avg_per_sale' => $salesCount > 0 ? round($totalSold / $salesCount, 2) : 0,
                ],
                'tax_rate' => (float) ($product->tax_rate ?? 0),
                'image' => $product->image,
                'is_active' => $product->is_active,
                'is_sellable' => $product->is_sellable,
                'created_at' => $product->created_at->toISOString(),
                'updated_at' => $product->updated_at->toISOString(),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Producto obtenido exitosamente',
                'data' => $data,
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile product show error', [
                'error' => $e->getMessage(),
                'product_id' => $productId,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener producto',
            ], 500);
        }
    }

    /**
     * Buscar productos por múltiples códigos de barras
     */
    public function findByBarcodes(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'barcodes' => 'required|array|min:1|max:50',
                'barcodes.*' => 'required|string|max:255',
            ]);

            $products = Product::with(['category:id,name,color', 'inventory'])
                ->whereIn('barcode', $validated['barcodes'])
                ->where('is_active', true)
                ->where('is_sellable', true)
                ->get();

            $found = [];
            $notFound = [];

            foreach ($validated['barcodes'] as $barcode) {
                $product = $products->where('barcode', $barcode)->first();
                
                if ($product) {
                    $inventory = $product->inventory;
                    $currentStock = $inventory?->current_stock ?? 0;
                    $minStock = $inventory?->min_stock ?? 0;

                    $found[] = [
                        'barcode' => $barcode,
                        'product' => [
                            'id' => $product->id,
                            'name' => $product->name,
                            'sku' => $product->sku,
                            'price' => (float) $product->price,
                            'category' => $product->category ? [
                                'id' => $product->category->id,
                                'name' => $product->category->name,
                                'color' => $product->category->color,
                            ] : null,
                            'stock' => [
                                'current' => (float) $currentStock,
                                'is_low' => $currentStock <= $minStock && $minStock > 0,
                                'is_out' => $currentStock <= 0,
                            ],
                            'image' => $product->image,
                        ],
                    ];
                } else {
                    $notFound[] = $barcode;
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Búsqueda por códigos de barras completada',
                'data' => [
                    'found' => $found,
                    'not_found' => $notFound,
                    'found_count' => count($found),
                    'not_found_count' => count($notFound),
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile find by barcodes error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al buscar productos por códigos de barras',
            ], 500);
        }
    }

    /**
     * Obtener productos con stock crítico
     */
    public function lowStock(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'per_page' => 'nullable|integer|min:1|max:100',
                'category_id' => 'nullable|integer|exists:categories,id',
            ]);

            $query = Product::with(['category:id,name,color', 'inventory'])
                ->select(['id', 'name', 'sku', 'price', 'category_id', 'image'])
                ->where('is_active', true)
                ->where('is_sellable', true)
                ->whereHas('inventory', function (Builder $q) {
                    $q->whereColumn('current_stock', '<=', 'min_stock')
                      ->where('min_stock', '>', 0);
                });

            if (!empty($validated['category_id'])) {
                $query->where('category_id', $validated['category_id']);
            }

            $perPage = min($validated['per_page'] ?? 20, 100);
            $products = $query->orderBy('name')->paginate($perPage);

            $products->getCollection()->transform(function ($product) {
                $inventory = $product->inventory;
                $currentStock = $inventory?->current_stock ?? 0;
                $minStock = $inventory?->min_stock ?? 0;
                
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => (float) $product->price,
                    'category' => $product->category ? [
                        'id' => $product->category->id,
                        'name' => $product->category->name,
                        'color' => $product->category->color,
                    ] : null,
                    'stock' => [
                        'current' => (float) $currentStock,
                        'min' => (float) $minStock,
                        'shortage' => (float) max(0, $minStock - $currentStock),
                        'percentage' => $minStock > 0 ? round(($currentStock / $minStock) * 100, 1) : 0,
                    ],
                    'image' => $product->image,
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Productos con stock crítico obtenidos',
                'data' => $products,
                'meta' => [
                    'total_critical_products' => $products->total(),
                    'category_filter' => $validated['category_id'] ?? null,
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile low stock error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener productos con stock crítico',
            ], 500);
        }
    }

    /**
     * Obtener productos más vendidos
     */
    public function topSelling(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'period' => 'nullable|string|in:week,month,quarter,year',
                'limit' => 'nullable|integer|min:1|max:50',
                'category_id' => 'nullable|integer|exists:categories,id',
            ]);

            $period = $validated['period'] ?? 'month';
            $limit = $validated['limit'] ?? 10;

            // Determinar rango de fechas
            $dateRange = match ($period) {
                'week' => [now()->subWeek(), now()],
                'month' => [now()->subMonth(), now()],
                'quarter' => [now()->subMonths(3), now()],
                'year' => [now()->subYear(), now()],
                default => [now()->subMonth(), now()],
            };

            $query = Product::with(['category:id,name,color', 'inventory'])
                ->select([
                    'products.id', 'products.name', 'products.sku', 
                    'products.price', 'products.category_id', 'products.image'
                ])
                ->join('sale_items', 'products.id', '=', 'sale_items.product_id')
                ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->where('sales.status', 'completed')
                ->where('products.is_active', true)
                ->whereBetween('sales.created_at', $dateRange);

            if (!empty($validated['category_id'])) {
                $query->where('products.category_id', $validated['category_id']);
            }

            $products = $query->groupBy([
                    'products.id', 'products.name', 'products.sku', 
                    'products.price', 'products.category_id', 'products.image'
                ])
                ->selectRaw('
                    products.id, products.name, products.sku, products.price, 
                    products.category_id, products.image,
                    SUM(sale_items.quantity) as total_sold,
                    COUNT(DISTINCT sales.id) as sales_count,
                    SUM(sale_items.total) as total_revenue
                ')
                ->orderByDesc('total_sold')
                ->limit($limit)
                ->get();

            $results = $products->map(function ($product) {
                $inventory = $product->inventory;
                $currentStock = $inventory?->current_stock ?? 0;
                
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => (float) $product->price,
                    'category' => $product->category ? [
                        'id' => $product->category->id,
                        'name' => $product->category->name,
                        'color' => $product->category->color,
                    ] : null,
                    'sales_data' => [
                        'total_sold' => (float) $product->total_sold,
                        'sales_count' => (int) $product->sales_count,
                        'total_revenue' => (float) $product->total_revenue,
                        'avg_per_sale' => $product->sales_count > 0 
                            ? round($product->total_sold / $product->sales_count, 2) 
                            : 0,
                    ],
                    'current_stock' => (float) $currentStock,
                    'image' => $product->image,
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Productos más vendidos obtenidos',
                'data' => $results,
                'meta' => [
                    'period' => $period,
                    'date_range' => [
                        'from' => $dateRange[0]->toISOString(),
                        'to' => $dateRange[1]->toISOString(),
                    ],
                    'total_products' => $results->count(),
                    'category_filter' => $validated['category_id'] ?? null,
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile top selling error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener productos más vendidos',
            ], 500);
        }
    }

    /**
     * Obtener categorías con contadores de productos
     */
    public function categories(Request $request): JsonResponse
    {
        try {
            $categories = Category::with(['products' => function ($query) {
                    $query->where('is_active', true)->where('is_sellable', true);
                }])
                ->where('is_active', true)
                ->orderBy('name')
                ->get();

            $results = $categories->map(function ($category) {
                $productsInStock = $category->products()
                    ->whereHas('inventory', function (Builder $q) {
                        $q->where('current_stock', '>', 0);
                    })
                    ->count();

                $lowStockProducts = $category->products()
                    ->whereHas('inventory', function (Builder $q) {
                        $q->whereColumn('current_stock', '<=', 'min_stock')
                          ->where('min_stock', '>', 0);
                    })
                    ->count();

                return [
                    'id' => $category->id,
                    'name' => $category->name,
                    'description' => $category->description,
                    'color' => $category->color ?? '#6B7280',
                    'products_count' => $category->products->count(),
                    'products_in_stock' => $productsInStock,
                    'low_stock_products' => $lowStockProducts,
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Categorías obtenidas exitosamente',
                'data' => $results,
                'meta' => [
                    'total_categories' => $results->count(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile categories error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener categorías',
            ], 500);
        }
    }

    /**
     * Determinar estado del stock
     */
    private function getStockStatus(float $current, float $min, float $max): string
    {
        if ($current <= 0) {
            return 'out_of_stock';
        } elseif ($min > 0 && $current <= $min) {
            return 'low_stock';
        } elseif ($max > 0 && $current >= $max) {
            return 'overstock';
        } else {
            return 'normal';
        }
    }
}