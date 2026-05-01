<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Inventory;
use App\Models\Tenant\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenant']);
        $this->middleware('permission:inventory.view')->only(['index', 'show', 'reports']);
        $this->middleware('permission:inventory.manage')->only(['store', 'update', 'approve', 'complete']);
        $this->middleware('permission:inventory.reports')->only(['reports', 'stockReport', 'movementReport']);
    }

    /**
     * Display a listing of inventory movements
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Inventory::with(['product', 'user', 'customer', 'supplier', 'approvedBy'])
                            ->select([
                                'id', 'uuid', 'reference_number', 'type', 'status',
                                'product_id', 'quantity', 'unit_cost', 'total_cost',
                                'reason', 'batch_number', 'serial_number', 'expiry_date',
                                'user_id', 'approved_by', 'approved_at', 'completed_at',
                                'created_at'
                            ]);

            // Filtros
            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('reference_number', 'LIKE', '%' . $request->search . '%')
                      ->orWhere('reason', 'LIKE', '%' . $request->search . '%')
                      ->orWhere('batch_number', 'LIKE', '%' . $request->search . '%')
                      ->orWhere('serial_number', 'LIKE', '%' . $request->search . '%');
                });
            }

            if ($request->filled('type')) {
                $query->byType($request->type);
            }

            if ($request->filled('status')) {
                $query->byStatus($request->status);
            }

            if ($request->filled('product_id')) {
                $query->byProduct($request->product_id);
            }

            if ($request->filled('from_date')) {
                $query->whereDate('created_at', '>=', $request->from_date);
            }

            if ($request->filled('to_date')) {
                $query->whereDate('created_at', '<=', $request->to_date);
            }

            if ($request->filled('pending_approval')) {
                if ($request->boolean('pending_approval')) {
                    $query->requiresApproval();
                }
            }

            // Ordenamiento
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');
            $query->orderBy($sortBy, $sortDirection);

            // Paginación
            $perPage = $request->get('per_page', 15);
            $movements = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $movements,
                'summary' => [
                    'total_movements' => Inventory::count(),
                    'pending_movements' => Inventory::pending()->count(),
                    'completed_movements' => Inventory::completed()->count(),
                    'pending_approval' => Inventory::requiresApproval()->count(),
                    'movements_today' => Inventory::whereDate('created_at', today())->count(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener movimientos: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created inventory movement
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'type' => 'required|in:in,out,adjustment,transfer,return,damaged',
                'product_id' => 'required|exists:products,id',
                'quantity' => 'required|numeric|not_in:0',
                'unit_cost' => 'nullable|numeric|min:0',
                'reason' => 'required|string|max:255',
                'notes' => 'nullable|string|max:500',
                'batch_number' => 'nullable|string|max:100',
                'serial_number' => 'nullable|string|max:100',
                'expiry_date' => 'nullable|date|after:today',
                'location_from' => 'nullable|string|max:100',
                'location_to' => 'nullable|string|max:100',
                'customer_id' => 'nullable|exists:customers,id',
                'supplier_id' => 'nullable|exists:suppliers,id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $product = Product::find($request->product_id);

            // Validar que el producto maneje inventario
            if (!$product->manage_inventory) {
                return response()->json([
                    'success' => false,
                    'message' => 'Este producto no maneja inventario'
                ], 422);
            }

            // Validar stock suficiente para salidas
            if (in_array($request->type, ['out', 'transfer', 'damaged'])) {
                if (!$product->hasStock(abs($request->quantity))) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Stock insuficiente. Stock actual: ' . $product->current_stock
                    ], 422);
                }
            }

            DB::beginTransaction();

            $movementData = $validator->validated();
            $movementData['user_id'] = auth()->id();
            $movementData['unit_cost'] = $movementData['unit_cost'] ?? $product->cost_price ?? 0;

            // Crear el movimiento
            $movement = Inventory::create($movementData);

            // Si no requiere aprobación, completar automáticamente
            if (!$movement->requiresApproval()) {
                $movement->complete();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Movimiento de inventario creado exitosamente',
                'data' => $movement->load(['product', 'user'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al crear movimiento: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified inventory movement
     */
    public function show(Inventory $inventory): JsonResponse
    {
        try {
            $inventory->load([
                'product.category',
                'user',
                'customer',
                'supplier',
                'approvedBy'
            ]);

            return response()->json([
                'success' => true,
                'data' => $inventory
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener movimiento: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve an inventory movement
     */
    public function approve(Request $request, Inventory $inventory): JsonResponse
    {
        try {
            if (!$inventory->canBeApproved()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Este movimiento no puede ser aprobado'
                ], 422);
            }

            $inventory->approve(auth()->id());

            return response()->json([
                'success' => true,
                'message' => 'Movimiento aprobado exitosamente',
                'data' => $inventory->fresh(['approvedBy'])
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al aprobar movimiento: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Complete an inventory movement
     */
    public function complete(Inventory $inventory): JsonResponse
    {
        try {
            if (!$inventory->canBeCompleted()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Este movimiento no puede ser completado'
                ], 422);
            }

            DB::beginTransaction();

            $inventory->complete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Movimiento completado exitosamente',
                'data' => [
                    'movement' => $inventory->fresh(),
                    'product_stock' => $inventory->product->fresh()->current_stock
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al completar movimiento: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Cancel an inventory movement
     */
    public function cancel(Request $request, Inventory $inventory): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'reason' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $inventory->cancel();

            if ($request->filled('reason')) {
                $inventory->update([
                    'notes' => $inventory->notes . "\n\nMotivo de cancelación: " . $request->reason
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Movimiento cancelado exitosamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al cancelar movimiento: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Bulk create inventory movements (for mass adjustments)
     */
    public function bulkAdjustment(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'adjustments' => 'required|array|min:1',
                'adjustments.*.product_id' => 'required|exists:products,id',
                'adjustments.*.new_quantity' => 'required|numeric|min:0',
                'reason' => 'required|string|max:255',
                'notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $movements = [];
            $adjustmentsCount = 0;

            foreach ($request->adjustments as $adjustment) {
                $product = Product::find($adjustment['product_id']);
                
                if (!$product->manage_inventory) {
                    continue;
                }

                $currentStock = $product->current_stock;
                $newQuantity = $adjustment['new_quantity'];
                $difference = $newQuantity - $currentStock;

                if ($difference != 0) {
                    $movement = Inventory::createAdjustment([
                        'product_id' => $product->id,
                        'quantity' => $difference,
                        'unit_cost' => $product->cost_price ?? 0,
                        'reason' => $request->reason,
                        'notes' => $request->notes,
                        'user_id' => auth()->id(),
                    ]);

                    $movements[] = $movement;
                    $adjustmentsCount++;

                    // Auto-completar si no requiere aprobación
                    if (!$movement->requiresApproval()) {
                        $movement->complete();
                    }
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Se procesaron {$adjustmentsCount} ajustes de inventario",
                'data' => [
                    'movements_created' => count($movements),
                    'movements' => $movements
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error en ajuste masivo: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Stock report
     */
    public function stockReport(Request $request): JsonResponse
    {
        try {
            $query = Product::with(['category', 'supplier'])
                          ->withInventory()
                          ->select([
                              'id', 'uuid', 'code', 'name', 'current_stock', 'min_stock',
                              'reorder_point', 'cost_price', 'sale_price', 'unit_measure',
                              'category_id', 'supplier_id'
                          ]);

            // Filtros
            if ($request->filled('category_id')) {
                $query->where('category_id', $request->category_id);
            }

            if ($request->filled('supplier_id')) {
                $query->where('supplier_id', $request->supplier_id);
            }

            if ($request->filled('stock_status')) {
                switch ($request->stock_status) {
                    case 'low':
                        $query->lowStock();
                        break;
                    case 'reorder':
                        $query->needReorder();
                        break;
                    case 'out':
                        $query->where('current_stock', '<=', 0);
                        break;
                }
            }

            $products = $query->get();

            // Calcular totales
            $totals = [
                'total_products' => $products->count(),
                'total_stock_value' => $products->sum(function ($product) {
                    return $product->current_stock * $product->cost_price;
                }),
                'low_stock_count' => $products->filter(function ($product) {
                    return $product->isLowStock();
                })->count(),
                'reorder_needed_count' => $products->filter(function ($product) {
                    return $product->needsReorder();
                })->count(),
                'out_of_stock_count' => $products->filter(function ($product) {
                    return $product->current_stock <= 0;
                })->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'products' => $products,
                    'totals' => $totals,
                    'generated_at' => now(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al generar reporte de stock: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Movement report
     */
    public function movementReport(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'from_date' => 'required|date',
                'to_date' => 'required|date|after_or_equal:from_date',
                'product_id' => 'nullable|exists:products,id',
                'type' => 'nullable|in:in,out,adjustment,transfer,return,damaged',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $query = Inventory::with(['product.category', 'user'])
                            ->byDateRange($request->from_date, $request->to_date)
                            ->completed();

            if ($request->filled('product_id')) {
                $query->byProduct($request->product_id);
            }

            if ($request->filled('type')) {
                $query->byType($request->type);
            }

            $movements = $query->get();

            // Agrupar por tipo
            $groupedByType = $movements->groupBy('type')->map(function ($group, $type) {
                return [
                    'type' => $type,
                    'count' => $group->count(),
                    'total_quantity' => $group->sum('quantity'),
                    'total_cost' => $group->sum('total_cost'),
                ];
            });

            // Agrupar por producto (top 10)
            $topProducts = $movements->groupBy('product_id')
                                  ->map(function ($group) {
                                      $product = $group->first()->product;
                                      return [
                                          'product' => $product,
                                          'movements_count' => $group->count(),
                                          'total_quantity' => $group->sum('quantity'),
                                          'total_cost' => $group->sum('total_cost'),
                                      ];
                                  })
                                  ->sortByDesc('movements_count')
                                  ->take(10)
                                  ->values();

            // Totales generales
            $totals = [
                'total_movements' => $movements->count(),
                'total_cost' => $movements->sum('total_cost'),
                'incoming_quantity' => $movements->where('type', 'in')->sum('quantity'),
                'outgoing_quantity' => $movements->whereIn('type', ['out', 'transfer', 'damaged'])->sum('quantity'),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'period' => [
                        'from' => $request->from_date,
                        'to' => $request->to_date,
                    ],
                    'totals' => $totals,
                    'by_type' => $groupedByType->values(),
                    'top_products' => $topProducts,
                    'generated_at' => now(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al generar reporte de movimientos: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Low stock alerts
     */
    public function lowStockAlerts(): JsonResponse
    {
        try {
            $lowStockProducts = Product::lowStock()
                                     ->with(['category', 'supplier'])
                                     ->select([
                                         'id', 'uuid', 'code', 'name', 'current_stock',
                                         'min_stock', 'reorder_point', 'category_id', 'supplier_id'
                                     ])
                                     ->get();

            $reorderProducts = Product::needReorder()
                                    ->with(['category', 'supplier'])
                                    ->select([
                                        'id', 'uuid', 'code', 'name', 'current_stock',
                                        'min_stock', 'reorder_point', 'category_id', 'supplier_id'
                                    ])
                                    ->get();

            $outOfStockProducts = Product::withInventory()
                                       ->where('current_stock', '<=', 0)
                                       ->with(['category', 'supplier'])
                                       ->select([
                                           'id', 'uuid', 'code', 'name', 'current_stock',
                                           'category_id', 'supplier_id'
                                       ])
                                       ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'low_stock' => $lowStockProducts,
                    'need_reorder' => $reorderProducts,
                    'out_of_stock' => $outOfStockProducts,
                    'summary' => [
                        'low_stock_count' => $lowStockProducts->count(),
                        'reorder_count' => $reorderProducts->count(),
                        'out_of_stock_count' => $outOfStockProducts->count(),
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener alertas de stock: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get inventory statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_movements' => Inventory::count(),
                'movements_today' => Inventory::whereDate('created_at', today())->count(),
                'movements_this_week' => Inventory::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
                'movements_this_month' => Inventory::whereMonth('created_at', now()->month)->count(),
                'pending_movements' => Inventory::pending()->count(),
                'pending_approvals' => Inventory::requiresApproval()->count(),
                'movements_by_type' => Inventory::selectRaw('type, COUNT(*) as count')
                    ->groupBy('type')
                    ->pluck('count', 'type'),
                'total_inventory_value' => Product::withInventory()
                    ->selectRaw('SUM(current_stock * cost_price) as value')
                    ->value('value') ?? 0,
                'products_with_low_stock' => Product::lowStock()->count(),
                'products_need_reorder' => Product::needReorder()->count(),
                'products_out_of_stock' => Product::withInventory()->where('current_stock', '<=', 0)->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener estadísticas: ' . $e->getMessage()
            ], 500);
        }
    }
}