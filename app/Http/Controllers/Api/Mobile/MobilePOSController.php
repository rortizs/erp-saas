<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use App\Models\Product;
use App\Models\Customer;
use App\Models\Category;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Inventory;

class MobilePOSController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum']);
        $this->middleware(['mobile.api.guard']);
        $this->middleware(['tenant.permissions:mobile-pos,mobile-sales']);
    }

    /**
     * Obtener datos iniciales para POS móvil
     */
    public function init(Request $request): JsonResponse
    {
        try {
            // Cache key específico por usuario y tenant
            $cacheKey = 'mobile_pos_init_' . tenant('id') . '_' . auth()->id();
            
            $data = Cache::remember($cacheKey, 300, function () { // 5 minutos cache
                return [
                    'categories' => Category::where('is_active', true)
                        ->orderBy('name')
                        ->get(['id', 'name', 'description', 'color'])
                        ->map(fn($cat) => [
                            'id' => $cat->id,
                            'name' => $cat->name,
                            'description' => $cat->description,
                            'color' => $cat->color ?? '#6B7280',
                        ]),
                    
                    'payment_methods' => [
                        ['id' => 'cash', 'name' => 'Efectivo', 'icon' => 'cash'],
                        ['id' => 'card', 'name' => 'Tarjeta', 'icon' => 'card'],
                        ['id' => 'transfer', 'name' => 'Transferencia', 'icon' => 'bank'],
                        ['id' => 'mobile', 'name' => 'Pago Móvil', 'icon' => 'mobile'],
                    ],
                    
                    'tax_rates' => [
                        ['id' => 0, 'name' => 'Sin IVA', 'rate' => 0],
                        ['id' => 12, 'name' => 'IVA 12%', 'rate' => 0.12],
                    ],
                    
                    'user_permissions' => auth()->user()
                        ->getAllPermissions()
                        ->filter(fn($p) => str_starts_with($p->name, 'mobile-'))
                        ->pluck('name'),
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Datos iniciales cargados',
                'data' => $data,
                'meta' => [
                    'tenant_id' => tenant('id'),
                    'user_id' => auth()->id(),
                    'server_time' => now()->toISOString(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile POS init error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al cargar datos iniciales',
            ], 500);
        }
    }

    /**
     * Buscar productos para POS (con stock disponible)
     */
    public function searchProducts(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'search' => 'nullable|string|max:255',
                'category_id' => 'nullable|integer|exists:categories,id',
                'barcode' => 'nullable|string|max:255',
                'limit' => 'nullable|integer|min:1|max:100',
                'only_in_stock' => 'nullable|boolean',
            ]);

            $query = Product::with(['category:id,name', 'inventory'])
                ->where('is_active', true)
                ->where('is_sellable', true);

            // Filtro por búsqueda
            if (!empty($validated['search'])) {
                $search = $validated['search'];
                $query->where(function($q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('description', 'LIKE', "%{$search}%")
                      ->orWhere('sku', 'LIKE', "%{$search}%");
                });
            }

            // Filtro por código de barras
            if (!empty($validated['barcode'])) {
                $query->where('barcode', $validated['barcode']);
            }

            // Filtro por categoría
            if (!empty($validated['category_id'])) {
                $query->where('category_id', $validated['category_id']);
            }

            // Solo productos en stock
            if ($validated['only_in_stock'] ?? true) {
                $query->whereHas('inventory', function($q) {
                    $q->where('current_stock', '>', 0);
                });
            }

            $limit = $validated['limit'] ?? 20;
            $products = $query->orderBy('name')
                            ->limit($limit)
                            ->get();

            $results = $products->map(function ($product) {
                $inventory = $product->inventory;
                
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'price' => (float) $product->price,
                    'cost' => (float) $product->cost,
                    'category' => [
                        'id' => $product->category?->id,
                        'name' => $product->category?->name,
                    ],
                    'inventory' => [
                        'current_stock' => (float) ($inventory?->current_stock ?? 0),
                        'min_stock' => (float) ($inventory?->min_stock ?? 0),
                        'max_stock' => (float) ($inventory?->max_stock ?? 0),
                        'is_low_stock' => ($inventory?->current_stock ?? 0) <= ($inventory?->min_stock ?? 0),
                    ],
                    'image' => $product->image ?? null,
                    'tax_rate' => (float) ($product->tax_rate ?? 0),
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Productos encontrados',
                'data' => $results,
                'meta' => [
                    'total' => $results->count(),
                    'search_term' => $validated['search'] ?? null,
                    'category_id' => $validated['category_id'] ?? null,
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile POS search products error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
                'request_data' => $validated ?? [],
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al buscar productos',
            ], 500);
        }
    }

    /**
     * Obtener producto por código de barras
     */
    public function getByBarcode(Request $request, string $barcode): JsonResponse
    {
        try {
            $product = Product::with(['category:id,name', 'inventory'])
                ->where('barcode', $barcode)
                ->where('is_active', true)
                ->where('is_sellable', true)
                ->first();

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Producto no encontrado',
                ], 404);
            }

            $inventory = $product->inventory;

            $data = [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'price' => (float) $product->price,
                'cost' => (float) $product->cost,
                'category' => [
                    'id' => $product->category?->id,
                    'name' => $product->category?->name,
                ],
                'inventory' => [
                    'current_stock' => (float) ($inventory?->current_stock ?? 0),
                    'min_stock' => (float) ($inventory?->min_stock ?? 0),
                    'is_low_stock' => ($inventory?->current_stock ?? 0) <= ($inventory?->min_stock ?? 0),
                ],
                'image' => $product->image ?? null,
                'tax_rate' => (float) ($product->tax_rate ?? 0),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Producto encontrado',
                'data' => $data,
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile POS get by barcode error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
                'barcode' => $barcode,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener producto',
            ], 500);
        }
    }

    /**
     * Procesar venta desde móvil
     */
    public function processSale(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'customer_id' => 'nullable|integer|exists:customers,id',
                'customer_data' => 'nullable|array', // Para cliente nuevo
                'customer_data.name' => 'required_with:customer_data|string|max:255',
                'customer_data.email' => 'nullable|email|max:255',
                'customer_data.phone' => 'nullable|string|max:20',
                'customer_data.identification' => 'nullable|string|max:20',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|integer|exists:products,id',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.price' => 'required|numeric|min:0',
                'items.*.discount' => 'nullable|numeric|min:0|max:100',
                'payment_method' => 'required|string|in:cash,card,transfer,mobile',
                'payment_reference' => 'nullable|string|max:255',
                'discount_percentage' => 'nullable|numeric|min:0|max:100',
                'discount_amount' => 'nullable|numeric|min:0',
                'tax_amount' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string|max:1000',
                'offline_id' => 'nullable|string|max:255', // Para sincronización offline
            ]);

            DB::beginTransaction();

            // Crear o obtener cliente
            $customer = null;
            if ($validated['customer_id']) {
                $customer = Customer::findOrFail($validated['customer_id']);
            } elseif (isset($validated['customer_data'])) {
                $customerData = $validated['customer_data'];
                $customer = Customer::create([
                    'name' => $customerData['name'],
                    'email' => $customerData['email'] ?? null,
                    'phone' => $customerData['phone'] ?? null,
                    'identification' => $customerData['identification'] ?? null,
                    'is_active' => true,
                ]);
            }

            // Validar stock disponible
            foreach ($validated['items'] as $item) {
                $product = Product::with('inventory')->findOrFail($item['product_id']);
                $currentStock = $product->inventory?->current_stock ?? 0;
                
                if ($currentStock < $item['quantity']) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Stock insuficiente para {$product->name}. Stock disponible: {$currentStock}",
                        'data' => [
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'available_stock' => $currentStock,
                            'requested_quantity' => $item['quantity'],
                        ],
                    ], 400);
                }
            }

            // Calcular totales
            $subtotal = 0;
            $totalTax = 0;
            
            foreach ($validated['items'] as $item) {
                $product = Product::find($item['product_id']);
                $itemSubtotal = $item['quantity'] * $item['price'];
                
                // Aplicar descuento por ítem
                if (isset($item['discount']) && $item['discount'] > 0) {
                    $itemSubtotal = $itemSubtotal * (1 - ($item['discount'] / 100));
                }
                
                $subtotal += $itemSubtotal;
                
                // Calcular impuesto
                if ($product->tax_rate > 0) {
                    $totalTax += $itemSubtotal * $product->tax_rate;
                }
            }

            // Aplicar descuento general
            $discountAmount = $validated['discount_amount'] ?? 0;
            if (isset($validated['discount_percentage']) && $validated['discount_percentage'] > 0) {
                $discountAmount = $subtotal * ($validated['discount_percentage'] / 100);
            }

            $total = $subtotal - $discountAmount + $totalTax;

            // Generar número de venta
            $saleNumber = 'MOB-' . date('Ymd') . '-' . str_pad(
                Sale::whereDate('created_at', today())->count() + 1, 
                4, 
                '0', 
                STR_PAD_LEFT
            );

            // Crear la venta
            $sale = Sale::create([
                'sale_number' => $saleNumber,
                'customer_id' => $customer?->id,
                'user_id' => auth()->id(),
                'subtotal' => $subtotal,
                'discount_percentage' => $validated['discount_percentage'] ?? 0,
                'discount_amount' => $discountAmount,
                'tax_amount' => $totalTax,
                'total' => $total,
                'payment_method' => $validated['payment_method'],
                'payment_reference' => $validated['payment_reference'] ?? null,
                'status' => 'completed',
                'sale_type' => 'mobile',
                'notes' => $validated['notes'] ?? null,
                'offline_id' => $validated['offline_id'] ?? null,
                'sold_at' => now(),
            ]);

            // Crear items de la venta y actualizar inventario
            foreach ($validated['items'] as $itemData) {
                $product = Product::findOrFail($itemData['product_id']);
                
                $itemTotal = $itemData['quantity'] * $itemData['price'];
                
                // Aplicar descuento por ítem
                $itemDiscount = 0;
                if (isset($itemData['discount']) && $itemData['discount'] > 0) {
                    $itemDiscount = $itemTotal * ($itemData['discount'] / 100);
                    $itemTotal -= $itemDiscount;
                }

                // Crear ítem de venta
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $itemData['price'],
                    'discount_percentage' => $itemData['discount'] ?? 0,
                    'discount_amount' => $itemDiscount,
                    'tax_rate' => $product->tax_rate ?? 0,
                    'tax_amount' => $itemTotal * ($product->tax_rate ?? 0),
                    'total' => $itemTotal,
                ]);

                // Actualizar inventario
                if ($product->inventory) {
                    $product->inventory->decrement('current_stock', $itemData['quantity']);
                } else {
                    // Crear registro de inventario si no existe
                    Inventory::create([
                        'product_id' => $product->id,
                        'current_stock' => -$itemData['quantity'],
                        'min_stock' => 0,
                        'max_stock' => 0,
                    ]);
                }
            }

            DB::commit();

            // Log de venta exitosa
            Log::info('Mobile sale processed successfully', [
                'sale_id' => $sale->id,
                'sale_number' => $sale->sale_number,
                'user_id' => auth()->id(),
                'customer_id' => $customer?->id,
                'total' => $total,
                'items_count' => count($validated['items']),
                'payment_method' => $validated['payment_method'],
                'tenant_id' => tenant('id'),
            ]);

            // Cargar relaciones para respuesta
            $sale->load(['customer:id,name,email,phone', 'items.product:id,name,sku', 'user:id,name']);

            return response()->json([
                'success' => true,
                'message' => 'Venta procesada exitosamente',
                'data' => [
                    'sale' => [
                        'id' => $sale->id,
                        'sale_number' => $sale->sale_number,
                        'total' => (float) $sale->total,
                        'subtotal' => (float) $sale->subtotal,
                        'discount_amount' => (float) $sale->discount_amount,
                        'tax_amount' => (float) $sale->tax_amount,
                        'payment_method' => $sale->payment_method,
                        'status' => $sale->status,
                        'sold_at' => $sale->sold_at->toISOString(),
                        'customer' => $sale->customer ? [
                            'id' => $sale->customer->id,
                            'name' => $sale->customer->name,
                            'email' => $sale->customer->email,
                            'phone' => $sale->customer->phone,
                        ] : null,
                        'items' => $sale->items->map(fn($item) => [
                            'id' => $item->id,
                            'product_name' => $item->product_name,
                            'quantity' => (float) $item->quantity,
                            'unit_price' => (float) $item->unit_price,
                            'total' => (float) $item->total,
                        ]),
                    ],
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
            
            Log::error('Mobile POS process sale error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al procesar la venta',
                'error' => app()->environment('local') ? $e->getMessage() : null,
            ], 500);
        }
    }

    /**
     * Obtener historial de ventas móviles del usuario
     */
    public function salesHistory(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'limit' => 'nullable|integer|min:1|max:100',
                'date_from' => 'nullable|date',
                'date_to' => 'nullable|date',
                'status' => 'nullable|string|in:completed,pending,cancelled',
            ]);

            $query = Sale::with(['customer:id,name', 'items'])
                ->where('user_id', auth()->id())
                ->where('sale_type', 'mobile')
                ->orderByDesc('created_at');

            // Filtros
            if (isset($validated['date_from'])) {
                $query->whereDate('created_at', '>=', $validated['date_from']);
            }
            
            if (isset($validated['date_to'])) {
                $query->whereDate('created_at', '<=', $validated['date_to']);
            }
            
            if (isset($validated['status'])) {
                $query->where('status', $validated['status']);
            }

            $limit = $validated['limit'] ?? 20;
            $sales = $query->limit($limit)->get();

            $results = $sales->map(function ($sale) {
                return [
                    'id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'total' => (float) $sale->total,
                    'payment_method' => $sale->payment_method,
                    'status' => $sale->status,
                    'items_count' => $sale->items->count(),
                    'customer_name' => $sale->customer?->name,
                    'sold_at' => $sale->sold_at?->toISOString(),
                    'created_at' => $sale->created_at->toISOString(),
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Historial de ventas obtenido',
                'data' => $results,
                'meta' => [
                    'total' => $results->count(),
                    'user_id' => auth()->id(),
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile POS sales history error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener historial de ventas',
            ], 500);
        }
    }

    /**
     * Estadísticas de ventas del usuario
     */
    public function stats(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'period' => 'nullable|string|in:today,week,month,year',
            ]);

            $period = $validated['period'] ?? 'today';
            $query = Sale::where('user_id', auth()->id())
                         ->where('sale_type', 'mobile')
                         ->where('status', 'completed');

            // Aplicar filtro de período
            switch ($period) {
                case 'today':
                    $query->whereDate('created_at', today());
                    break;
                case 'week':
                    $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
                    break;
                case 'month':
                    $query->whereMonth('created_at', now()->month)
                          ->whereYear('created_at', now()->year);
                    break;
                case 'year':
                    $query->whereYear('created_at', now()->year);
                    break;
            }

            $stats = [
                'period' => $period,
                'total_sales' => $query->count(),
                'total_amount' => (float) $query->sum('total'),
                'average_sale' => (float) $query->avg('total'),
                'payment_methods' => $query->groupBy('payment_method')
                    ->selectRaw('payment_method, COUNT(*) as count, SUM(total) as total')
                    ->get()
                    ->map(fn($row) => [
                        'method' => $row->payment_method,
                        'count' => $row->count,
                        'total' => (float) $row->total,
                    ]),
                'top_products' => SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                    ->where('sales.user_id', auth()->id())
                    ->where('sales.sale_type', 'mobile')
                    ->where('sales.status', 'completed')
                    ->when($period === 'today', fn($q) => $q->whereDate('sales.created_at', today()))
                    ->when($period === 'week', fn($q) => $q->whereBetween('sales.created_at', [now()->startOfWeek(), now()->endOfWeek()]))
                    ->when($period === 'month', fn($q) => $q->whereMonth('sales.created_at', now()->month)->whereYear('sales.created_at', now()->year))
                    ->when($period === 'year', fn($q) => $q->whereYear('sales.created_at', now()->year))
                    ->groupBy('sale_items.product_id', 'sale_items.product_name')
                    ->selectRaw('
                        sale_items.product_id,
                        sale_items.product_name,
                        SUM(sale_items.quantity) as total_quantity,
                        SUM(sale_items.total) as total_amount
                    ')
                    ->orderByDesc('total_quantity')
                    ->limit(5)
                    ->get()
                    ->map(fn($row) => [
                        'product_id' => $row->product_id,
                        'product_name' => $row->product_name,
                        'total_quantity' => (float) $row->total_quantity,
                        'total_amount' => (float) $row->total_amount,
                    ]),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Estadísticas obtenidas',
                'data' => $stats,
                'meta' => [
                    'user_id' => auth()->id(),
                    'generated_at' => now()->toISOString(),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile POS stats error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener estadísticas',
            ], 500);
        }
    }
}