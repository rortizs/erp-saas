<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Supplier;
use App\Models\Tenant\Product;
use App\Models\Tenant\Purchase;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\Inventory;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenant']);
        $this->middleware('permission:dashboard.view')->only(['index', 'getWidgets']);
        $this->middleware('permission:dashboard.analytics')->only(['getAnalytics', 'getChartData']);
        $this->middleware('permission:dashboard.export')->only(['exportData']);
    }

    /**
     * Display the dashboard
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $dateRange = $this->getDateRange($request);
            
            // Cache key personalizado por usuario y rango de fechas
            $cacheKey = "dashboard_{$user->id}_" . md5(serialize($dateRange));
            
            $dashboardData = Cache::remember($cacheKey, 300, function () use ($user, $dateRange) {
                return [
                    'kpis' => $this->getKPIs($dateRange),
                    'charts' => $this->getChartData($dateRange),
                    'recent_activities' => $this->getRecentActivities($user),
                    'alerts' => $this->getAlerts($user),
                    'quick_stats' => $this->getQuickStats($dateRange),
                    'user_metrics' => $this->getUserMetrics($user, $dateRange),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $dashboardData,
                'generated_at' => now(),
                'cache_expires_at' => now()->addMinutes(5),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al cargar el dashboard: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get KPIs (Key Performance Indicators)
     */
    protected function getKPIs(array $dateRange): array
    {
        $currentPeriod = $dateRange;
        $previousPeriod = $this->getPreviousPeriod($dateRange);

        return [
            'sales' => [
                'current' => $this->getSalesKPI($currentPeriod),
                'previous' => $this->getSalesKPI($previousPeriod),
                'growth_rate' => $this->calculateGrowthRate(
                    $this->getSalesKPI($currentPeriod)['total_amount'],
                    $this->getSalesKPI($previousPeriod)['total_amount']
                ),
            ],
            'customers' => [
                'current' => $this->getCustomersKPI($currentPeriod),
                'previous' => $this->getCustomersKPI($previousPeriod),
                'growth_rate' => $this->calculateGrowthRate(
                    $this->getCustomersKPI($currentPeriod)['new_customers'],
                    $this->getCustomersKPI($previousPeriod)['new_customers']
                ),
            ],
            'inventory' => [
                'current' => $this->getInventoryKPI(),
                'alerts' => [
                    'low_stock' => Product::lowStock()->count(),
                    'out_of_stock' => Product::where('current_stock', '<=', 0)->count(),
                    'reorder_needed' => Product::needReorder()->count(),
                ],
            ],
            'purchases' => [
                'current' => $this->getPurchasesKPI($currentPeriod),
                'previous' => $this->getPurchasesKPI($previousPeriod),
                'pending_approval' => Purchase::pendingApproval()->count(),
                'pending_receive' => Purchase::pendingReceive()->count(),
            ],
            'financial' => [
                'current' => $this->getFinancialKPI($currentPeriod),
                'previous' => $this->getFinancialKPI($previousPeriod),
                'accounts_receivable' => Invoice::where('payment_status', '!=', 'paid')->sum('balance'),
                'overdue_invoices' => Invoice::where('due_date', '<', now())->where('payment_status', '!=', 'paid')->count(),
            ],
        ];
    }

    /**
     * Get chart data for visualizations
     */
    protected function getChartData(array $dateRange): array
    {
        return [
            'sales_trend' => $this->getSalesTrendData($dateRange),
            'top_products' => $this->getTopProductsData($dateRange),
            'customer_growth' => $this->getCustomerGrowthData($dateRange),
            'inventory_status' => $this->getInventoryStatusData(),
            'payment_status' => $this->getPaymentStatusData($dateRange),
            'sales_by_category' => $this->getSalesByCategoryData($dateRange),
            'monthly_comparison' => $this->getMonthlyComparisonData(),
        ];
    }

    /**
     * Get recent activities
     */
    protected function getRecentActivities(User $user): array
    {
        $activities = [];

        // Facturas recientes
        $recentInvoices = Invoice::with('customer')
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($invoice) {
                return [
                    'type' => 'invoice',
                    'title' => "Factura {$invoice->invoice_number}",
                    'description' => "Cliente: {$invoice->customer_name}",
                    'amount' => $invoice->total_amount,
                    'status' => $invoice->status,
                    'created_at' => $invoice->created_at,
                    'url' => route('invoices.show', $invoice),
                ];
            });

        // Órdenes de compra recientes
        $recentPurchases = Purchase::with('supplier')
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($purchase) {
                return [
                    'type' => 'purchase',
                    'title' => "Orden {$purchase->purchase_number}",
                    'description' => "Proveedor: {$purchase->supplier->name}",
                    'amount' => $purchase->total_amount,
                    'status' => $purchase->status,
                    'created_at' => $purchase->created_at,
                    'url' => route('purchases.show', $purchase),
                ];
            });

        // Movimientos de inventario recientes
        $recentInventoryMovements = Inventory::with(['product', 'user'])
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($movement) {
                return [
                    'type' => 'inventory',
                    'title' => "Movimiento {$movement->type}",
                    'description' => "Producto: {$movement->product->name}",
                    'quantity' => $movement->quantity,
                    'status' => $movement->status,
                    'created_at' => $movement->created_at,
                    'user' => $movement->user->first_name . ' ' . $movement->user->last_name,
                ];
            });

        return collect()
            ->concat($recentInvoices)
            ->concat($recentPurchases)
            ->concat($recentInventoryMovements)
            ->sortByDesc('created_at')
            ->take(10)
            ->values()
            ->toArray();
    }

    /**
     * Get system alerts
     */
    protected function getAlerts(User $user): array
    {
        $alerts = [];

        // Alertas de inventario
        $lowStockCount = Product::lowStock()->count();
        if ($lowStockCount > 0) {
            $alerts[] = [
                'type' => 'warning',
                'category' => 'inventory',
                'title' => 'Stock Bajo',
                'message' => "{$lowStockCount} productos con stock bajo",
                'action_url' => route('inventory.low-stock-alerts'),
                'priority' => 'medium',
            ];
        }

        $outOfStockCount = Product::where('current_stock', '<=', 0)->count();
        if ($outOfStockCount > 0) {
            $alerts[] = [
                'type' => 'danger',
                'category' => 'inventory',
                'title' => 'Sin Stock',
                'message' => "{$outOfStockCount} productos sin stock",
                'action_url' => route('inventory.low-stock-alerts'),
                'priority' => 'high',
            ];
        }

        // Alertas de compras
        $pendingApprovalsCount = Purchase::pendingApproval()->count();
        if ($pendingApprovalsCount > 0 && $user->can('purchase.approve')) {
            $alerts[] = [
                'type' => 'info',
                'category' => 'purchases',
                'title' => 'Compras Pendientes',
                'message' => "{$pendingApprovalsCount} órdenes requieren aprobación",
                'action_url' => route('purchases.index', ['status' => 'pending_approval']),
                'priority' => 'medium',
            ];
        }

        // Alertas de facturas vencidas
        $overdueInvoicesCount = Invoice::where('due_date', '<', now())
            ->where('payment_status', '!=', 'paid')
            ->count();
        
        if ($overdueInvoicesCount > 0) {
            $alerts[] = [
                'type' => 'warning',
                'category' => 'invoices',
                'title' => 'Facturas Vencidas',
                'message' => "{$overdueInvoicesCount} facturas vencidas",
                'action_url' => route('invoices.index', ['status' => 'overdue']),
                'priority' => 'high',
            ];
        }

        // Alertas de clientes con crédito excedido
        $creditExceededCount = Customer::whereColumn('current_balance', '>', 'credit_limit')
            ->where('credit_limit', '>', 0)
            ->count();
        
        if ($creditExceededCount > 0) {
            $alerts[] = [
                'type' => 'danger',
                'category' => 'customers',
                'title' => 'Crédito Excedido',
                'message' => "{$creditExceededCount} clientes han excedido su límite de crédito",
                'action_url' => route('customers.index', ['credit_status' => 'blocked']),
                'priority' => 'high',
            ];
        }

        // Ordenar por prioridad
        usort($alerts, function ($a, $b) {
            $priorities = ['high' => 3, 'medium' => 2, 'low' => 1];
            return $priorities[$b['priority']] - $priorities[$a['priority']];
        });

        return array_slice($alerts, 0, 8); // Limitar a 8 alertas
    }

    /**
     * Get quick stats
     */
    protected function getQuickStats(array $dateRange): array
    {
        return [
            'total_customers' => Customer::count(),
            'active_customers' => Customer::where('status', 'active')->count(),
            'total_products' => Product::count(),
            'active_products' => Product::where('status', 'active')->count(),
            'total_suppliers' => Supplier::count(),
            'active_suppliers' => Supplier::where('status', 'active')->count(),
            'total_users' => User::count(),
            'active_users' => User::where('status', 'active')->count(),
            'pending_orders' => Purchase::whereIn('status', ['pending_approval', 'approved'])->count(),
            'inventory_value' => Product::selectRaw('SUM(current_stock * cost_price) as value')
                ->value('value') ?? 0,
        ];
    }

    /**
     * Get user-specific metrics
     */
    protected function getUserMetrics(User $user, array $dateRange): array
    {
        $metrics = [
            'role' => $user->roles->first()?->name,
            'department' => $user->department,
            'login_count' => Cache::get("user_logins_{$user->id}", 0),
        ];

        // Métricas específicas por rol
        if ($user->hasRole(['Vendedor', 'Gerente'])) {
            $metrics['sales_metrics'] = [
                'total_sales' => $user->total_sales,
                'monthly_sales' => $user->monthly_sales,
                'sales_target' => $user->sales_target,
                'achievement_rate' => $user->sales_target > 0 
                    ? round(($user->monthly_sales / $user->sales_target) * 100, 2)
                    : 0,
            ];
        }

        if ($user->hasRole(['Bodeguero', 'Gerente'])) {
            $metrics['inventory_metrics'] = [
                'movements_processed' => Inventory::where('user_id', $user->id)
                    ->whereBetween('created_at', [$dateRange['start'], $dateRange['end']])
                    ->count(),
                'adjustments_made' => Inventory::where('user_id', $user->id)
                    ->where('type', 'adjustment')
                    ->whereBetween('created_at', [$dateRange['start'], $dateRange['end']])
                    ->count(),
            ];
        }

        return $metrics;
    }

    /**
     * Get widgets data for customizable dashboard
     */
    public function getWidgets(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $widgets = $user->dashboard_layout ?? $this->getDefaultWidgets();
            
            $widgetData = [];
            
            foreach ($widgets as $widget) {
                $widgetData[] = [
                    'id' => $widget['id'],
                    'type' => $widget['type'],
                    'title' => $widget['title'],
                    'data' => $this->getWidgetData($widget['type']),
                    'config' => $widget['config'] ?? [],
                    'position' => $widget['position'] ?? ['x' => 0, 'y' => 0],
                    'size' => $widget['size'] ?? ['w' => 4, 'h' => 3],
                ];
            }

            return response()->json([
                'success' => true,
                'data' => $widgetData
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al cargar widgets: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Save widget configuration
     */
    public function saveWidgetConfig(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $widgets = $request->input('widgets', []);
            
            $user->update([
                'dashboard_layout' => $widgets
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Configuración guardada exitosamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al guardar configuración: ' . $e->getMessage()
            ], 500);
        }
    }

    // Helper methods...

    protected function getDateRange(Request $request): array
    {
        $period = $request->get('period', 'month');
        
        switch ($period) {
            case 'today':
                return [
                    'start' => now()->startOfDay(),
                    'end' => now()->endOfDay(),
                ];
            case 'week':
                return [
                    'start' => now()->startOfWeek(),
                    'end' => now()->endOfWeek(),
                ];
            case 'month':
                return [
                    'start' => now()->startOfMonth(),
                    'end' => now()->endOfMonth(),
                ];
            case 'quarter':
                return [
                    'start' => now()->startOfQuarter(),
                    'end' => now()->endOfQuarter(),
                ];
            case 'year':
                return [
                    'start' => now()->startOfYear(),
                    'end' => now()->endOfYear(),
                ];
            case 'custom':
                return [
                    'start' => Carbon::parse($request->get('start_date', now()->startOfMonth())),
                    'end' => Carbon::parse($request->get('end_date', now()->endOfMonth())),
                ];
            default:
                return [
                    'start' => now()->startOfMonth(),
                    'end' => now()->endOfMonth(),
                ];
        }
    }

    protected function getPreviousPeriod(array $currentPeriod): array
    {
        $start = Carbon::parse($currentPeriod['start']);
        $end = Carbon::parse($currentPeriod['end']);
        $diff = $start->diffInDays($end);

        return [
            'start' => $start->copy()->subDays($diff + 1),
            'end' => $start->copy()->subDay(),
        ];
    }

    protected function calculateGrowthRate($current, $previous): float
    {
        if ($previous == 0) {
            return $current > 0 ? 100 : 0;
        }
        
        return round((($current - $previous) / $previous) * 100, 2);
    }

    protected function getSalesKPI(array $dateRange): array
    {
        return [
            'total_amount' => Invoice::whereBetween('invoice_date', [$dateRange['start'], $dateRange['end']])
                ->where('status', '!=', 'cancelled')
                ->sum('total_amount'),
            'count' => Invoice::whereBetween('invoice_date', [$dateRange['start'], $dateRange['end']])
                ->where('status', '!=', 'cancelled')
                ->count(),
            'average_order_value' => Invoice::whereBetween('invoice_date', [$dateRange['start'], $dateRange['end']])
                ->where('status', '!=', 'cancelled')
                ->avg('total_amount') ?? 0,
        ];
    }

    protected function getCustomersKPI(array $dateRange): array
    {
        return [
            'new_customers' => Customer::whereBetween('created_at', [$dateRange['start'], $dateRange['end']])
                ->count(),
            'active_customers' => Customer::where('status', 'active')->count(),
            'repeat_customers' => Customer::has('invoices', '>', 1)->count(),
        ];
    }

    protected function getInventoryKPI(): array
    {
        return [
            'total_products' => Product::count(),
            'total_stock_value' => Product::selectRaw('SUM(current_stock * cost_price) as value')
                ->value('value') ?? 0,
            'low_stock_items' => Product::lowStock()->count(),
            'out_of_stock_items' => Product::where('current_stock', '<=', 0)->count(),
        ];
    }

    protected function getPurchasesKPI(array $dateRange): array
    {
        return [
            'total_amount' => Purchase::whereBetween('purchase_date', [$dateRange['start'], $dateRange['end']])
                ->where('status', '!=', 'cancelled')
                ->sum('total_amount'),
            'count' => Purchase::whereBetween('purchase_date', [$dateRange['start'], $dateRange['end']])
                ->where('status', '!=', 'cancelled')
                ->count(),
        ];
    }

    protected function getFinancialKPI(array $dateRange): array
    {
        return [
            'revenue' => Invoice::whereBetween('invoice_date', [$dateRange['start'], $dateRange['end']])
                ->where('payment_status', 'paid')
                ->sum('total_amount'),
            'pending_payments' => Invoice::whereBetween('invoice_date', [$dateRange['start'], $dateRange['end']])
                ->where('payment_status', '!=', 'paid')
                ->sum('balance'),
        ];
    }

    protected function getSalesTrendData(array $dateRange): array
    {
        // Implementation for sales trend chart data
        return [];
    }

    protected function getTopProductsData(array $dateRange): array
    {
        // Implementation for top products chart data
        return [];
    }

    protected function getCustomerGrowthData(array $dateRange): array
    {
        // Implementation for customer growth chart data
        return [];
    }

    protected function getInventoryStatusData(): array
    {
        // Implementation for inventory status chart data
        return [];
    }

    protected function getPaymentStatusData(array $dateRange): array
    {
        // Implementation for payment status chart data
        return [];
    }

    protected function getSalesByCategoryData(array $dateRange): array
    {
        // Implementation for sales by category chart data
        return [];
    }

    protected function getMonthlyComparisonData(): array
    {
        // Implementation for monthly comparison chart data
        return [];
    }

    protected function getDefaultWidgets(): array
    {
        return [
            [
                'id' => 'sales-kpi',
                'type' => 'kpi',
                'title' => 'Ventas',
                'position' => ['x' => 0, 'y' => 0],
                'size' => ['w' => 3, 'h' => 2],
            ],
            [
                'id' => 'customers-kpi',
                'type' => 'kpi',
                'title' => 'Clientes',
                'position' => ['x' => 3, 'y' => 0],
                'size' => ['w' => 3, 'h' => 2],
            ],
            [
                'id' => 'inventory-kpi',
                'type' => 'kpi',
                'title' => 'Inventario',
                'position' => ['x' => 6, 'y' => 0],
                'size' => ['w' => 3, 'h' => 2],
            ],
            [
                'id' => 'sales-chart',
                'type' => 'chart',
                'title' => 'Tendencia de Ventas',
                'position' => ['x' => 0, 'y' => 2],
                'size' => ['w' => 6, 'h' => 4],
            ],
            [
                'id' => 'top-products',
                'type' => 'table',
                'title' => 'Productos más Vendidos',
                'position' => ['x' => 6, 'y' => 2],
                'size' => ['w' => 3, 'h' => 4],
            ],
        ];
    }

    protected function getWidgetData(string $type): array
    {
        // Implementation for different widget types
        return [];
    }
}