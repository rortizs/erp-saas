<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Carbon\Carbon;

class MobileSalesController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:sanctum']);
        $this->middleware(['mobile.api.guard']);
        $this->middleware(['tenant.permissions:mobile-sales']);
    }

    /**
     * Listar ventas con filtros optimizados para móvil
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'status' => 'nullable|string|in:completed,pending,cancelled',
                'payment_method' => 'nullable|string|in:cash,card,transfer,mobile',
                'customer_id' => 'nullable|integer|exists:customers,id',
                'user_id' => 'nullable|integer|exists:users,id',
                'date_from' => 'nullable|date',
                'date_to' => 'nullable|date',
                'amount_min' => 'nullable|numeric|min:0',
                'amount_max' => 'nullable|numeric|min:0',
                'sale_type' => 'nullable|string|in:mobile,web,pos',
                'my_sales_only' => 'nullable|boolean',
                'sort_by' => 'nullable|string|in:created_at,total,sale_number,customer_name',
                'sort_direction' => 'nullable|string|in:asc,desc',
                'per_page' => 'nullable|integer|min:1|max:100',
                'include_items' => 'nullable|boolean',
            ]);

            $query = Sale::with(['customer:id,name,email', 'user:id,name']);

            // Filtros básicos
            if (isset($validated['status'])) {
                $query->where('status', $validated['status']);
            }

            if (isset($validated['payment_method'])) {
                $query->where('payment_method', $validated['payment_method']);
            }

            if (isset($validated['customer_id'])) {
                $query->where('customer_id', $validated['customer_id']);
            }

            if (isset($validated['user_id'])) {
                $query->where('user_id', $validated['user_id']);
            }

            if (isset($validated['sale_type'])) {
                $query->where('sale_type', $validated['sale_type']);
            }

            // Solo mis ventas
            if ($validated['my_sales_only'] ?? false) {
                $query->where('user_id', auth()->id());
            }

            // Filtros por fechas
            if (isset($validated['date_from'])) {
                $query->whereDate('created_at', '>=', $validated['date_from']);
            }

            if (isset($validated['date_to'])) {
                $query->whereDate('created_at', '<=', $validated['date_to']);
            }

            // Filtros por monto
            if (isset($validated['amount_min'])) {
                $query->where('total', '>=', $validated['amount_min']);
            }

            if (isset($validated['amount_max'])) {
                $query->where('total', '<=', $validated['amount_max']);
            }

            // Incluir items si se requiere
            if ($validated['include_items'] ?? false) {
                $query->with(['items:id,sale_id,product_name,quantity,unit_price,total']);
            } else {
                $query->withCount('items');
            }

            // Ordenamiento
            $sortBy = $validated['sort_by'] ?? 'created_at';
            $sortDirection = $validated['sort_direction'] ?? 'desc';

            if ($sortBy === 'customer_name') {
                $query->leftJoin('customers', 'sales.customer_id', '=', 'customers.id')
                      ->orderBy('customers.name', $sortDirection)
                      ->select('sales.*');
            } else {
                $query->orderBy($sortBy, $sortDirection);
            }

            // Paginación
            $perPage = min($validated['per_page'] ?? 20, 100);
            $sales = $query->paginate($perPage);

            // Transformar datos
            $sales->getCollection()->transform(function ($sale) use ($validated) {
                $data = [
                    'id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'total' => (float) $sale->total,
                    'subtotal' => (float) $sale->subtotal,
                    'tax_amount' => (float) $sale->tax_amount,
                    'discount_amount' => (float) $sale->discount_amount,
                    'discount_percentage' => (float) $sale->discount_percentage,
                    'payment_method' => $sale->payment_method,
                    'payment_reference' => $sale->payment_reference,
                    'status' => $sale->status,
                    'sale_type' => $sale->sale_type,
                    'notes' => $sale->notes,
                    'customer' => $sale->customer ? [
                        'id' => $sale->customer->id,
                        'name' => $sale->customer->name,
                        'email' => $sale->customer->email,
                    ] : null,
                    'user' => [
                        'id' => $sale->user->id,
                        'name' => $sale->user->name,
                    ],
                    'sold_at' => $sale->sold_at?->toISOString(),
                    'created_at' => $sale->created_at->toISOString(),
                ];

                // Incluir items si se solicitó
                if ($validated['include_items'] ?? false) {
                    $data['items'] = $sale->items->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'product_name' => $item->product_name,
                            'product_sku' => $item->product_sku,
                            'quantity' => (float) $item->quantity,
                            'unit_price' => (float) $item->unit_price,
                            'discount_amount' => (float) $item->discount_amount,
                            'tax_amount' => (float) $item->tax_amount,
                            'total' => (float) $item->total,
                        ];
                    });
                } else {
                    $data['items_count'] = $sale->items_count;
                }

                return $data;
            });

            // Calcular estadísticas adicionales
            $stats = null;
            if ($request->has('include_stats')) {
                $baseQuery = clone $query;
                $stats = [
                    'total_sales' => $baseQuery->count(),
                    'total_amount' => (float) $baseQuery->sum('total'),
                    'avg_sale_amount' => (float) $baseQuery->avg('total'),
                ];
            }

            return response()->json([
                'success' => true,
                'message' => 'Ventas obtenidas exitosamente',
                'data' => $sales,
                'meta' => [
                    'filters_applied' => array_filter([
                        'status' => $validated['status'] ?? null,
                        'payment_method' => $validated['payment_method'] ?? null,
                        'customer_id' => $validated['customer_id'] ?? null,
                        'date_range' => isset($validated['date_from']) || isset($validated['date_to']),
                        'amount_range' => isset($validated['amount_min']) || isset($validated['amount_max']),
                        'my_sales_only' => $validated['my_sales_only'] ?? null,
                    ]),
                    'sort' => [
                        'by' => $sortBy,
                        'direction' => $sortDirection,
                    ],
                    'includes_items' => $validated['include_items'] ?? false,
                    'stats' => $stats,
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile sales index error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener ventas',
            ], 500);
        }
    }

    /**
     * Obtener venta por ID con detalles completos
     */
    public function show(Request $request, int $saleId): JsonResponse
    {
        try {
            $sale = Sale::with([
                'customer:id,name,email,phone,identification',
                'user:id,name,email',
                'items.product:id,name,sku,image'
            ])->find($saleId);

            if (!$sale) {
                return response()->json([
                    'success' => false,
                    'message' => 'Venta no encontrada',
                ], 404);
            }

            $data = [
                'id' => $sale->id,
                'sale_number' => $sale->sale_number,
                'total' => (float) $sale->total,
                'subtotal' => (float) $sale->subtotal,
                'tax_amount' => (float) $sale->tax_amount,
                'discount_amount' => (float) $sale->discount_amount,
                'discount_percentage' => (float) $sale->discount_percentage,
                'payment_method' => $sale->payment_method,
                'payment_reference' => $sale->payment_reference,
                'status' => $sale->status,
                'sale_type' => $sale->sale_type,
                'notes' => $sale->notes,
                'offline_id' => $sale->offline_id,
                'customer' => $sale->customer ? [
                    'id' => $sale->customer->id,
                    'name' => $sale->customer->name,
                    'email' => $sale->customer->email,
                    'phone' => $sale->customer->phone,
                    'identification' => $sale->customer->identification,
                ] : null,
                'user' => [
                    'id' => $sale->user->id,
                    'name' => $sale->user->name,
                    'email' => $sale->user->email,
                ],
                'items' => $sale->items->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product_name,
                        'product_sku' => $item->product_sku,
                        'quantity' => (float) $item->quantity,
                        'unit_price' => (float) $item->unit_price,
                        'discount_percentage' => (float) $item->discount_percentage,
                        'discount_amount' => (float) $item->discount_amount,
                        'tax_rate' => (float) $item->tax_rate,
                        'tax_amount' => (float) $item->tax_amount,
                        'total' => (float) $item->total,
                        'product' => $item->product ? [
                            'id' => $item->product->id,
                            'name' => $item->product->name,
                            'sku' => $item->product->sku,
                            'image' => $item->product->image,
                        ] : null,
                    ];
                }),
                'totals' => [
                    'items_count' => $sale->items->count(),
                    'total_quantity' => (float) $sale->items->sum('quantity'),
                    'subtotal' => (float) $sale->subtotal,
                    'discount' => (float) $sale->discount_amount,
                    'tax' => (float) $sale->tax_amount,
                    'total' => (float) $sale->total,
                ],
                'sold_at' => $sale->sold_at?->toISOString(),
                'created_at' => $sale->created_at->toISOString(),
                'updated_at' => $sale->updated_at->toISOString(),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Venta obtenida exitosamente',
                'data' => $data,
            ]);

        } catch (\Exception $e) {
            Log::error('Mobile sale show error', [
                'error' => $e->getMessage(),
                'sale_id' => $saleId,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener venta',
            ], 500);
        }
    }

    /**
     * Obtener estadísticas de ventas
     */
    public function stats(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'period' => 'nullable|string|in:today,week,month,quarter,year',
                'user_id' => 'nullable|integer|exists:users,id',
                'compare_with_previous' => 'nullable|boolean',
            ]);

            $period = $validated['period'] ?? 'month';
            $userId = $validated['user_id'] ?? auth()->id();
            $compareWithPrevious = $validated['compare_with_previous'] ?? false;

            // Determinar rango de fechas actual
            $currentRange = $this->getDateRange($period);
            $previousRange = $compareWithPrevious ? $this->getDateRange($period, true) : null;

            $baseQuery = Sale::where('status', 'completed')->where('user_id', $userId);

            // Estadísticas del período actual
            $currentStats = $this->calculateSalesStats(
                clone $baseQuery, 
                $currentRange[0], 
                $currentRange[1]
            );

            // Estadísticas del período anterior (si se solicita comparación)
            $previousStats = null;
            $comparison = null;

            if ($compareWithPrevious && $previousRange) {
                $previousStats = $this->calculateSalesStats(
                    clone $baseQuery,
                    $previousRange[0],
                    $previousRange[1]
                );

                $comparison = $this->calculateComparison($currentStats, $previousStats);
            }

            // Top productos del período
            $topProducts = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
                ->where('sales.status', 'completed')
                ->where('sales.user_id', $userId)
                ->whereBetween('sales.created_at', [$currentRange[0], $currentRange[1]])
                ->groupBy('sale_items.product_id', 'sale_items.product_name')
                ->selectRaw('
                    sale_items.product_id,
                    sale_items.product_name,
                    SUM(sale_items.quantity) as total_quantity,
                    SUM(sale_items.total) as total_revenue,
                    COUNT(DISTINCT sales.id) as sales_count
                ')
                ->orderByDesc('total_revenue')
                ->limit(10)
                ->get();

            // Ventas por método de pago
            $paymentMethods = Sale::where('status', 'completed')
                ->where('user_id', $userId)
                ->whereBetween('created_at', [$currentRange[0], $currentRange[1]])
                ->groupBy('payment_method')
                ->selectRaw('payment_method, COUNT(*) as count, SUM(total) as total')
                ->orderByDesc('total')
                ->get();

            // Ventas por día (últimos 7 días para tendencias)
            $dailySales = Sale::where('status', 'completed')
                ->where('user_id', $userId)
                ->whereBetween('created_at', [now()->subDays(6), now()])
                ->groupBy(DB::raw('DATE(created_at)'))
                ->selectRaw('DATE(created_at) as date, COUNT(*) as sales_count, SUM(total) as total')
                ->orderBy('date')
                ->get();

            $data = [
                'period' => $period,
                'date_range' => [
                    'from' => $currentRange[0]->toISOString(),
                    'to' => $currentRange[1]->toISOString(),
                ],
                'current_stats' => $currentStats,
                'previous_stats' => $previousStats,
                'comparison' => $comparison,
                'top_products' => $topProducts->map(function ($product) {
                    return [
                        'product_id' => $product->product_id,
                        'product_name' => $product->product_name,
                        'total_quantity' => (float) $product->total_quantity,
                        'total_revenue' => (float) $product->total_revenue,
                        'sales_count' => (int) $product->sales_count,
                        'avg_price' => $product->total_quantity > 0 
                            ? round($product->total_revenue / $product->total_quantity, 2) 
                            : 0,
                    ];
                }),
                'payment_methods' => $paymentMethods->map(function ($payment) {
                    return [
                        'method' => $payment->payment_method,
                        'sales_count' => (int) $payment->count,
                        'total_amount' => (float) $payment->total,
                        'percentage' => 0, // Se calculará en el frontend
                    ];
                }),
                'daily_trend' => $dailySales->map(function ($day) {
                    return [
                        'date' => $day->date,
                        'sales_count' => (int) $day->sales_count,
                        'total_amount' => (float) $day->total,
                    ];
                }),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Estadísticas de ventas obtenidas',
                'data' => $data,
                'meta' => [
                    'user_id' => $userId,
                    'generated_at' => now()->toISOString(),
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile sales stats error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener estadísticas de ventas',
            ], 500);
        }
    }

    /**
     * Resumen de ventas por período
     */
    public function summary(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'date_from' => 'nullable|date',
                'date_to' => 'nullable|date',
                'group_by' => 'nullable|string|in:day,week,month',
                'user_id' => 'nullable|integer|exists:users,id',
            ]);

            $dateFrom = isset($validated['date_from']) 
                ? Carbon::parse($validated['date_from']) 
                : now()->subMonth();
            $dateTo = isset($validated['date_to']) 
                ? Carbon::parse($validated['date_to']) 
                : now();
            $groupBy = $validated['group_by'] ?? 'day';
            $userId = $validated['user_id'] ?? auth()->id();

            $query = Sale::where('status', 'completed')
                        ->where('user_id', $userId)
                        ->whereBetween('created_at', [$dateFrom, $dateTo]);

            // Agrupar por el período solicitado
            $dateFormat = match ($groupBy) {
                'day' => 'Y-m-d',
                'week' => 'Y-W',
                'month' => 'Y-m',
                default => 'Y-m-d',
            };

            $summary = $query->groupBy(DB::raw("DATE_FORMAT(created_at, '{$this->getMySqlDateFormat($groupBy)}')"))
                           ->selectRaw("
                               DATE_FORMAT(created_at, '{$this->getMySqlDateFormat($groupBy)}') as period,
                               COUNT(*) as sales_count,
                               SUM(total) as total_amount,
                               AVG(total) as avg_amount,
                               SUM(tax_amount) as total_tax,
                               SUM(discount_amount) as total_discount
                           ")
                           ->orderBy('period')
                           ->get();

            // Calcular totales generales
            $totalStats = [
                'total_sales' => $summary->sum('sales_count'),
                'total_amount' => (float) $summary->sum('total_amount'),
                'avg_sale_amount' => $summary->avg('avg_amount'),
                'total_tax' => (float) $summary->sum('total_tax'),
                'total_discount' => (float) $summary->sum('total_discount'),
                'date_range' => [
                    'from' => $dateFrom->toISOString(),
                    'to' => $dateTo->toISOString(),
                ],
                'days_count' => $dateFrom->diffInDays($dateTo) + 1,
            ];

            return response()->json([
                'success' => true,
                'message' => 'Resumen de ventas obtenido',
                'data' => [
                    'summary_by_period' => $summary->map(function ($item) {
                        return [
                            'period' => $item->period,
                            'sales_count' => (int) $item->sales_count,
                            'total_amount' => (float) $item->total_amount,
                            'avg_amount' => (float) $item->avg_amount,
                            'total_tax' => (float) $item->total_tax,
                            'total_discount' => (float) $item->total_discount,
                        ];
                    }),
                    'totals' => $totalStats,
                ],
                'meta' => [
                    'group_by' => $groupBy,
                    'user_id' => $userId,
                    'periods_count' => $summary->count(),
                ],
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            Log::error('Mobile sales summary error', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener resumen de ventas',
            ], 500);
        }
    }

    /**
     * Cancelar venta (si se tiene permiso)
     */
    public function cancel(Request $request, int $saleId): JsonResponse
    {
        try {
            $sale = Sale::find($saleId);

            if (!$sale) {
                return response()->json([
                    'success' => false,
                    'message' => 'Venta no encontrada',
                ], 404);
            }

            // Verificar permisos (solo el creador o admin pueden cancelar)
            if ($sale->user_id !== auth()->id() && !auth()->user()->can('cancel-any-sale')) {
                return response()->json([
                    'success' => false,
                    'message' => 'No tienes permisos para cancelar esta venta',
                ], 403);
            }

            // Verificar si la venta ya está cancelada
            if ($sale->status === 'cancelled') {
                return response()->json([
                    'success' => false,
                    'message' => 'La venta ya está cancelada',
                ], 409);
            }

            $validated = $request->validate([
                'reason' => 'required|string|max:500',
            ]);

            DB::beginTransaction();

            // Actualizar estado de la venta
            $sale->update([
                'status' => 'cancelled',
                'cancellation_reason' => $validated['reason'],
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
            ]);

            // Restaurar inventario
            foreach ($sale->items as $item) {
                if ($item->product && $item->product->inventory) {
                    $item->product->inventory->increment('current_stock', $item->quantity);
                }
            }

            DB::commit();

            Log::info('Sale cancelled from mobile', [
                'sale_id' => $sale->id,
                'sale_number' => $sale->sale_number,
                'reason' => $validated['reason'],
                'cancelled_by' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Venta cancelada exitosamente',
                'data' => [
                    'id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'status' => $sale->status,
                    'cancellation_reason' => $sale->cancellation_reason,
                    'cancelled_at' => $sale->cancelled_at->toISOString(),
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
            
            Log::error('Mobile sale cancel error', [
                'error' => $e->getMessage(),
                'sale_id' => $saleId,
                'user_id' => auth()->id(),
                'tenant_id' => tenant('id'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al cancelar venta',
            ], 500);
        }
    }

    /**
     * Obtener rango de fechas según el período
     */
    private function getDateRange(string $period, bool $previous = false): array
    {
        $now = now();
        
        $ranges = match ($period) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'week' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'quarter' => [$now->copy()->startOfQuarter(), $now->copy()->endOfQuarter()],
            'year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };

        if ($previous) {
            $diff = $ranges[1]->diffInDays($ranges[0]) + 1;
            $ranges[0] = $ranges[0]->copy()->subDays($diff);
            $ranges[1] = $ranges[1]->copy()->subDays($diff);
        }

        return $ranges;
    }

    /**
     * Calcular estadísticas de ventas para un rango de fechas
     */
    private function calculateSalesStats(Builder $query, Carbon $from, Carbon $to): array
    {
        $sales = $query->whereBetween('created_at', [$from, $to])->get();

        return [
            'total_sales' => $sales->count(),
            'total_amount' => (float) $sales->sum('total'),
            'avg_sale_amount' => $sales->count() > 0 ? (float) $sales->avg('total') : 0,
            'total_tax' => (float) $sales->sum('tax_amount'),
            'total_discount' => (float) $sales->sum('discount_amount'),
            'min_sale' => $sales->count() > 0 ? (float) $sales->min('total') : 0,
            'max_sale' => $sales->count() > 0 ? (float) $sales->max('total') : 0,
        ];
    }

    /**
     * Calcular comparación entre dos períodos
     */
    private function calculateComparison(array $current, array $previous): array
    {
        $comparison = [];

        foreach ($current as $key => $value) {
            if (is_numeric($value) && isset($previous[$key]) && $previous[$key] > 0) {
                $change = (($value - $previous[$key]) / $previous[$key]) * 100;
                $comparison[$key] = [
                    'change_percentage' => round($change, 2),
                    'change_absolute' => $value - $previous[$key],
                    'trend' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'stable'),
                ];
            }
        }

        return $comparison;
    }

    /**
     * Obtener formato de fecha MySQL según el agrupamiento
     */
    private function getMySqlDateFormat(string $groupBy): string
    {
        return match ($groupBy) {
            'day' => '%Y-%m-%d',
            'week' => '%Y-%u',
            'month' => '%Y-%m',
            default => '%Y-%m-%d',
        };
    }
}