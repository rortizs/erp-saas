<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Supplier;
use App\Models\Tenant\Product;
use App\Models\Tenant\Category;
use App\Models\Tenant\Purchase;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\Inventory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenant']);
        $this->middleware('permission:report.view')->only(['index', 'getAvailableReports']);
        $this->middleware('permission:report.sales')->only(['salesReport']);
        $this->middleware('permission:report.inventory')->only(['inventoryReport']);
        $this->middleware('permission:report.financial')->only(['financialReport']);
        $this->middleware('permission:report.customers')->only(['customerReport']);
        $this->middleware('permission:report.suppliers')->only(['supplierReport']);
        $this->middleware('permission:report.purchases')->only(['purchaseReport']);
        $this->middleware('permission:report.export')->only(['exportReport']);
    }

    /**
     * Get available reports for the user
     */
    public function getAvailableReports(): JsonResponse
    {
        try {
            $user = auth()->user();
            $reports = [];

            // Sales Reports
            if ($user->can('report.sales')) {
                $reports['sales'] = [
                    'title' => 'Reportes de Ventas',
                    'icon' => 'chart-bar',
                    'reports' => [
                        [
                            'key' => 'sales_summary',
                            'title' => 'Resumen de Ventas',
                            'description' => 'Resumen general de ventas por período',
                        ],
                        [
                            'key' => 'sales_by_product',
                            'title' => 'Ventas por Producto',
                            'description' => 'Análisis de ventas por producto individual',
                        ],
                        [
                            'key' => 'sales_by_category',
                            'title' => 'Ventas por Categoría',
                            'description' => 'Ventas agrupadas por categoría de producto',
                        ],
                        [
                            'key' => 'sales_by_customer',
                            'title' => 'Ventas por Cliente',
                            'description' => 'Análisis de ventas por cliente',
                        ],
                        [
                            'key' => 'sales_by_user',
                            'title' => 'Ventas por Vendedor',
                            'description' => 'Rendimiento de ventas por usuario/vendedor',
                        ],
                    ]
                ];
            }

            // Inventory Reports
            if ($user->can('report.inventory')) {
                $reports['inventory'] = [
                    'title' => 'Reportes de Inventario',
                    'icon' => 'warehouse',
                    'reports' => [
                        [
                            'key' => 'inventory_summary',
                            'title' => 'Resumen de Inventario',
                            'description' => 'Estado general del inventario',
                        ],
                        [
                            'key' => 'inventory_movements',
                            'title' => 'Movimientos de Inventario',
                            'description' => 'Historial detallado de movimientos',
                        ],
                        [
                            'key' => 'low_stock',
                            'title' => 'Stock Bajo',
                            'description' => 'Productos con stock bajo o agotado',
                        ],
                        [
                            'key' => 'inventory_valuation',
                            'title' => 'Valoración de Inventario',
                            'description' => 'Valor total del inventario actual',
                        ],
                    ]
                ];
            }

            // Financial Reports
            if ($user->can('report.financial')) {
                $reports['financial'] = [
                    'title' => 'Reportes Financieros',
                    'icon' => 'dollar-sign',
                    'reports' => [
                        [
                            'key' => 'financial_summary',
                            'title' => 'Resumen Financiero',
                            'description' => 'Estado financiero general',
                        ],
                        [
                            'key' => 'accounts_receivable',
                            'title' => 'Cuentas por Cobrar',
                            'description' => 'Facturas pendientes de pago',
                        ],
                        [
                            'key' => 'accounts_payable',
                            'title' => 'Cuentas por Pagar',
                            'description' => 'Obligaciones pendientes con proveedores',
                        ],
                        [
                            'key' => 'cash_flow',
                            'title' => 'Flujo de Caja',
                            'description' => 'Análisis de ingresos y egresos',
                        ],
                    ]
                ];
            }

            // Customer Reports
            if ($user->can('report.customers')) {
                $reports['customers'] = [
                    'title' => 'Reportes de Clientes',
                    'icon' => 'users',
                    'reports' => [
                        [
                            'key' => 'customer_summary',
                            'title' => 'Resumen de Clientes',
                            'description' => 'Estadísticas generales de clientes',
                        ],
                        [
                            'key' => 'customer_analysis',
                            'title' => 'Análisis de Clientes',
                            'description' => 'Comportamiento y patrones de compra',
                        ],
                        [
                            'key' => 'customer_credit',
                            'title' => 'Estado de Crédito',
                            'description' => 'Límites y saldos de crédito',
                        ],
                    ]
                ];
            }

            // Supplier Reports
            if ($user->can('report.suppliers')) {
                $reports['suppliers'] = [
                    'title' => 'Reportes de Proveedores',
                    'icon' => 'truck',
                    'reports' => [
                        [
                            'key' => 'supplier_summary',
                            'title' => 'Resumen de Proveedores',
                            'description' => 'Estadísticas generales de proveedores',
                        ],
                        [
                            'key' => 'supplier_performance',
                            'title' => 'Rendimiento de Proveedores',
                            'description' => 'Evaluación y métricas de proveedores',
                        ],
                    ]
                ];
            }

            return response()->json([
                'success' => true,
                'data' => $reports
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener reportes disponibles'
            ], 500);
        }
    }

    /**
     * Generate sales report
     */
    public function salesReport(Request $request): JsonResponse
    {
        try {
            $reportType = $request->get('type', 'sales_summary');
            $dateRange = $this->getDateRange($request);
            $filters = $this->parseFilters($request);

            $cacheKey = "sales_report_{$reportType}_" . md5(serialize([$dateRange, $filters]));
            
            $reportData = Cache::remember($cacheKey, 1800, function () use ($reportType, $dateRange, $filters) {
                switch ($reportType) {
                    case 'sales_summary':
                        return $this->generateSalesSummaryReport($dateRange, $filters);
                    case 'sales_by_product':
                        return $this->generateSalesByProductReport($dateRange, $filters);
                    case 'sales_by_category':
                        return $this->generateSalesByCategoryReport($dateRange, $filters);
                    case 'sales_by_customer':
                        return $this->generateSalesByCustomerReport($dateRange, $filters);
                    case 'sales_by_user':
                        return $this->generateSalesByUserReport($dateRange, $filters);
                    default:
                        throw new \Exception('Tipo de reporte no válido');
                }
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'report_type' => $reportType,
                    'period' => $dateRange,
                    'filters' => $filters,
                    'generated_at' => now(),
                    'data' => $reportData,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al generar reporte de ventas: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate inventory report
     */
    public function inventoryReport(Request $request): JsonResponse
    {
        try {
            $reportType = $request->get('type', 'inventory_summary');
            $dateRange = $this->getDateRange($request);
            $filters = $this->parseFilters($request);

            $cacheKey = "inventory_report_{$reportType}_" . md5(serialize([$dateRange, $filters]));
            
            $reportData = Cache::remember($cacheKey, 900, function () use ($reportType, $dateRange, $filters) {
                switch ($reportType) {
                    case 'inventory_summary':
                        return $this->generateInventorySummaryReport($filters);
                    case 'inventory_movements':
                        return $this->generateInventoryMovementsReport($dateRange, $filters);
                    case 'low_stock':
                        return $this->generateLowStockReport($filters);
                    case 'inventory_valuation':
                        return $this->generateInventoryValuationReport($filters);
                    default:
                        throw new \Exception('Tipo de reporte no válido');
                }
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'report_type' => $reportType,
                    'period' => $dateRange,
                    'filters' => $filters,
                    'generated_at' => now(),
                    'data' => $reportData,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al generar reporte de inventario: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate financial report
     */
    public function financialReport(Request $request): JsonResponse
    {
        try {
            $reportType = $request->get('type', 'financial_summary');
            $dateRange = $this->getDateRange($request);
            $filters = $this->parseFilters($request);

            $cacheKey = "financial_report_{$reportType}_" . md5(serialize([$dateRange, $filters]));
            
            $reportData = Cache::remember($cacheKey, 1800, function () use ($reportType, $dateRange, $filters) {
                switch ($reportType) {
                    case 'financial_summary':
                        return $this->generateFinancialSummaryReport($dateRange, $filters);
                    case 'accounts_receivable':
                        return $this->generateAccountsReceivableReport($filters);
                    case 'accounts_payable':
                        return $this->generateAccountsPayableReport($filters);
                    case 'cash_flow':
                        return $this->generateCashFlowReport($dateRange, $filters);
                    default:
                        throw new \Exception('Tipo de reporte no válido');
                }
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'report_type' => $reportType,
                    'period' => $dateRange,
                    'filters' => $filters,
                    'generated_at' => now(),
                    'data' => $reportData,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al generar reporte financiero: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export report to PDF or Excel
     */
    public function exportReport(Request $request): JsonResponse
    {
        try {
            $reportType = $request->get('report_type');
            $format = $request->get('format', 'pdf'); // pdf, excel, csv
            $dateRange = $this->getDateRange($request);
            $filters = $this->parseFilters($request);

            // Generate report data
            $reportData = $this->getReportData($reportType, $dateRange, $filters);

            switch ($format) {
                case 'pdf':
                    $filePath = $this->exportToPDF($reportType, $reportData, $dateRange);
                    break;
                case 'excel':
                    $filePath = $this->exportToExcel($reportType, $reportData, $dateRange);
                    break;
                case 'csv':
                    $filePath = $this->exportToCSV($reportType, $reportData, $dateRange);
                    break;
                default:
                    throw new \Exception('Formato de exportación no válido');
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'download_url' => asset('storage/' . $filePath),
                    'filename' => basename($filePath),
                    'format' => $format,
                    'expires_at' => now()->addHours(24),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al exportar reporte: ' . $e->getMessage()
            ], 500);
        }
    }

    // Helper Methods

    protected function getDateRange(Request $request): array
    {
        $period = $request->get('period', 'month');
        
        switch ($period) {
            case 'today':
                return [
                    'start' => now()->startOfDay(),
                    'end' => now()->endOfDay(),
                    'label' => 'Hoy'
                ];
            case 'yesterday':
                return [
                    'start' => now()->subDay()->startOfDay(),
                    'end' => now()->subDay()->endOfDay(),
                    'label' => 'Ayer'
                ];
            case 'week':
                return [
                    'start' => now()->startOfWeek(),
                    'end' => now()->endOfWeek(),
                    'label' => 'Esta Semana'
                ];
            case 'month':
                return [
                    'start' => now()->startOfMonth(),
                    'end' => now()->endOfMonth(),
                    'label' => 'Este Mes'
                ];
            case 'quarter':
                return [
                    'start' => now()->startOfQuarter(),
                    'end' => now()->endOfQuarter(),
                    'label' => 'Este Trimestre'
                ];
            case 'year':
                return [
                    'start' => now()->startOfYear(),
                    'end' => now()->endOfYear(),
                    'label' => 'Este Año'
                ];
            case 'custom':
                return [
                    'start' => Carbon::parse($request->get('start_date', now()->startOfMonth())),
                    'end' => Carbon::parse($request->get('end_date', now()->endOfMonth())),
                    'label' => 'Período Personalizado'
                ];
            default:
                return [
                    'start' => now()->startOfMonth(),
                    'end' => now()->endOfMonth(),
                    'label' => 'Este Mes'
                ];
        }
    }

    protected function parseFilters(Request $request): array
    {
        return [
            'customer_id' => $request->get('customer_id'),
            'supplier_id' => $request->get('supplier_id'),
            'product_id' => $request->get('product_id'),
            'category_id' => $request->get('category_id'),
            'user_id' => $request->get('user_id'),
            'status' => $request->get('status'),
            'payment_status' => $request->get('payment_status'),
            'currency' => $request->get('currency', 'GTQ'),
        ];
    }

    protected function generateSalesSummaryReport(array $dateRange, array $filters): array
    {
        $query = Invoice::whereBetween('invoice_date', [$dateRange['start'], $dateRange['end']])
            ->where('status', '!=', 'cancelled');

        $this->applyFilters($query, $filters);

        $summary = [
            'total_sales' => $query->sum('total_amount'),
            'total_invoices' => $query->count(),
            'average_sale' => $query->avg('total_amount') ?? 0,
            'total_tax' => $query->sum('tax_amount'),
            'paid_amount' => $query->where('payment_status', 'paid')->sum('total_amount'),
            'pending_amount' => $query->where('payment_status', '!=', 'paid')->sum('balance'),
        ];

        // Daily breakdown
        $dailyBreakdown = $query->selectRaw('DATE(invoice_date) as date, COUNT(*) as count, SUM(total_amount) as amount')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(function ($item) {
                return [
                    'date' => $item->date,
                    'count' => $item->count,
                    'amount' => $item->amount,
                ];
            });

        // Payment method breakdown
        $paymentMethods = $query->selectRaw('payment_method, COUNT(*) as count, SUM(total_amount) as amount')
            ->groupBy('payment_method')
            ->get()
            ->map(function ($item) {
                return [
                    'method' => $item->payment_method,
                    'count' => $item->count,
                    'amount' => $item->amount,
                    'percentage' => 0, // Will be calculated after
                ];
            });

        // Calculate percentages
        $totalAmount = $summary['total_sales'];
        $paymentMethods = $paymentMethods->map(function ($item) use ($totalAmount) {
            $item['percentage'] = $totalAmount > 0 ? round(($item['amount'] / $totalAmount) * 100, 2) : 0;
            return $item;
        });

        return [
            'summary' => $summary,
            'daily_breakdown' => $dailyBreakdown,
            'payment_methods' => $paymentMethods,
        ];
    }

    protected function generateSalesByProductReport(array $dateRange, array $filters): array
    {
        $query = DB::table('invoice_items')
            ->join('invoices', 'invoice_items.invoice_id', '=', 'invoices.id')
            ->join('products', 'invoice_items.product_id', '=', 'products.id')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
            ->whereBetween('invoices.invoice_date', [$dateRange['start'], $dateRange['end']])
            ->where('invoices.status', '!=', 'cancelled');

        if ($filters['category_id']) {
            $query->where('products.category_id', $filters['category_id']);
        }

        if ($filters['product_id']) {
            $query->where('products.id', $filters['product_id']);
        }

        $products = $query->selectRaw('
                products.id,
                products.name,
                products.code,
                categories.name as category_name,
                SUM(invoice_items.quantity) as total_quantity,
                SUM(invoice_items.line_total) as total_amount,
                COUNT(DISTINCT invoices.id) as invoice_count,
                AVG(invoice_items.unit_price) as avg_price
            ')
            ->groupBy('products.id', 'products.name', 'products.code', 'categories.name')
            ->orderByDesc('total_amount')
            ->limit(100)
            ->get();

        $totals = [
            'total_products' => $products->count(),
            'total_quantity' => $products->sum('total_quantity'),
            'total_amount' => $products->sum('total_amount'),
        ];

        return [
            'totals' => $totals,
            'products' => $products,
        ];
    }

    protected function generateInventorySummaryReport(array $filters): array
    {
        $query = Product::where('status', 'active');

        if ($filters['category_id']) {
            $query->where('category_id', $filters['category_id']);
        }

        $products = $query->with(['category'])->get();

        $summary = [
            'total_products' => $products->count(),
            'total_stock_value' => $products->sum(function ($product) {
                return $product->current_stock * $product->cost_price;
            }),
            'low_stock_products' => $products->where('current_stock', '<=', 'min_stock')->count(),
            'out_of_stock_products' => $products->where('current_stock', '<=', 0)->count(),
            'reorder_needed' => $products->where('current_stock', '<=', 'reorder_point')->count(),
        ];

        // Stock by category
        $stockByCategory = $products->groupBy('category.name')->map(function ($categoryProducts, $categoryName) {
            return [
                'category' => $categoryName ?: 'Sin Categoría',
                'product_count' => $categoryProducts->count(),
                'total_stock' => $categoryProducts->sum('current_stock'),
                'total_value' => $categoryProducts->sum(function ($product) {
                    return $product->current_stock * $product->cost_price;
                }),
            ];
        })->values();

        return [
            'summary' => $summary,
            'stock_by_category' => $stockByCategory,
            'low_stock_products' => $products->where('current_stock', '<=', 'min_stock')->take(20),
        ];
    }

    // Additional report generation methods would go here...
    
    protected function applyFilters($query, array $filters): void
    {
        foreach ($filters as $key => $value) {
            if ($value !== null && $value !== '') {
                switch ($key) {
                    case 'customer_id':
                        $query->where('customer_id', $value);
                        break;
                    case 'user_id':
                        $query->where('user_id', $value);
                        break;
                    case 'status':
                        $query->where('status', $value);
                        break;
                    case 'payment_status':
                        $query->where('payment_status', $value);
                        break;
                }
            }
        }
    }

    protected function getReportData(string $reportType, array $dateRange, array $filters): array
    {
        // This would delegate to the appropriate report generation method
        switch ($reportType) {
            case 'sales_summary':
                return $this->generateSalesSummaryReport($dateRange, $filters);
            default:
                return [];
        }
    }

    protected function exportToPDF(string $reportType, array $data, array $dateRange): string
    {
        // Implementation for PDF export would go here
        // For now, return a placeholder path
        return 'reports/pdf/' . $reportType . '_' . now()->format('Y-m-d_H-i-s') . '.pdf';
    }

    protected function exportToExcel(string $reportType, array $data, array $dateRange): string
    {
        // Implementation for Excel export would go here
        // For now, return a placeholder path
        return 'reports/excel/' . $reportType . '_' . now()->format('Y-m-d_H-i-s') . '.xlsx';
    }

    protected function exportToCSV(string $reportType, array $data, array $dateRange): string
    {
        // Implementation for CSV export would go here
        // For now, return a placeholder path
        return 'reports/csv/' . $reportType . '_' . now()->format('Y-m-d_H-i-s') . '.csv';
    }
}