<?php

namespace App\Filament\Tenant\Widgets;

use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\View\View;
use Carbon\Carbon;

class ConfigurableTopProducts extends Widget
{
    protected string $view = 'filament.tenant.widgets.configurable-top-products';
    protected static ?int $sort = 4;
    protected int | string | array $columnSpan = [
        'md' => 1,
        'xl' => 2,
    ];

    // Configuración del widget
    public ?string $timeRange = 'month';
    public ?string $sortBy = 'revenue';
    public int $limit = 5;
    public bool $showEmpty = false;
    public string $category = 'all';

    // Categorías de producto (simulado)
    protected array $categories = [
        'all' => 'Todas las categorías',
        'electronics' => 'Electrónicos',
        'clothing' => 'Ropa',
        'accessories' => 'Accesorios',
        'home' => 'Hogar',
        'office' => 'Oficina',
        'food' => 'Alimentos',
    ];

    // Configuración por usuario/rol
    protected array $userConfig = [];
    protected array $products = [];

    public function mount(): void
    {
        $this->loadUserConfiguration();
        $this->loadProducts();
    }

    protected function loadUserConfiguration(): void
    {
        $user = Auth::user();
        $userRole = 'admin'; // Temporal: rol por defecto
        
        if ($user && method_exists($user, 'roles') && $user->roles) {
            $userRole = $user->roles->first()?->name ?? 'admin';
        }

        $this->userConfig = match($userRole) {
            'admin' => [
                'default_time_range' => 'month',
                'default_sort_by' => 'revenue',
                'default_limit' => 10,
                'show_empty' => true,
                'allow_category_filter' => true,
                'allow_time_range_filter' => true,
                'allow_sorting_options' => true,
                'show_stock_status' => true,
                'show_revenue' => true,
                'show_price' => true,
                'show_profit_margin' => true,
                'auto_refresh' => true,
            ],
            'manager' => [
                'default_time_range' => 'week',
                'default_sort_by' => 'revenue',
                'default_limit' => 8,
                'show_empty' => true,
                'allow_category_filter' => true,
                'allow_time_range_filter' => true,
                'allow_sorting_options' => true,
                'show_stock_status' => true,
                'show_revenue' => true,
                'show_price' => true,
                'show_profit_margin' => false,
                'auto_refresh' => true,
            ],
            'supervisor' => [
                'default_time_range' => 'week',
                'default_sort_by' => 'quantity',
                'default_limit' => 5,
                'show_empty' => false,
                'allow_category_filter' => true,
                'allow_time_range_filter' => true,
                'allow_sorting_options' => false,
                'show_stock_status' => true,
                'show_revenue' => false,
                'show_price' => true,
                'show_profit_margin' => false,
                'auto_refresh' => false,
            ],
            default => [
                'default_time_range' => 'week',
                'default_sort_by' => 'quantity',
                'default_limit' => 5,
                'show_empty' => false,
                'allow_category_filter' => false,
                'allow_time_range_filter' => false,
                'allow_sorting_options' => false,
                'show_stock_status' => true,
                'show_revenue' => false,
                'show_price' => true,
                'show_profit_margin' => false,
                'auto_refresh' => false,
            ]
        };

        // Aplicar configuración por defecto
        $this->timeRange = $this->userConfig['default_time_range'];
        $this->sortBy = $this->userConfig['default_sort_by'];
        $this->limit = $this->userConfig['default_limit'];
        $this->showEmpty = $this->userConfig['show_empty'];
    }

    protected function loadProducts(): void
    {
        // Determinar el rango de fechas
        $startDate = match($this->timeRange) {
            'today' => Carbon::today(),
            'week' => Carbon::now()->startOfWeek(),
            'month' => Carbon::now()->startOfMonth(),
            'quarter' => Carbon::now()->startOfQuarter(),
            'year' => Carbon::now()->startOfYear(),
            'all' => Carbon::createFromTimestamp(0),
            default => Carbon::now()->startOfMonth(),
        };

        $query = DB::table('sales_details')
            ->join('products', 'sales_details.product_id', '=', 'products.id')
            ->join('sales', 'sales_details.sale_id', '=', 'sales.id')
            ->select(
                'products.id',
                'products.name',
                'products.sku',
                'products.image_url',
                'products.category',
                'products.price',
                'products.stock',
                'products.cost_price',
                DB::raw('SUM(sales_details.quantity) as total_sold'),
                DB::raw('SUM(sales_details.total) as total_revenue')
            )
            ->where('sales.status', 'completed')
            ->where('sales.created_at', '>=', $startDate)
            ->groupBy('products.id');

        // Aplicar filtro de categoría
        if ($this->category !== 'all') {
            $query->where('products.category', $this->category);
        }

        // Aplicar ordenamiento
        $query->orderBy(
            match($this->sortBy) {
                'revenue' => 'total_revenue',
                'quantity' => 'total_sold',
                'profit' => DB::raw('(total_revenue - (products.cost_price * total_sold))'),
                'profit_margin' => DB::raw('(total_revenue - (products.cost_price * total_sold)) / total_revenue'),
                default => 'total_revenue',
            },
            'desc'
        );

        // Incluir productos sin ventas si está habilitado
        if ($this->showEmpty) {
            // Esta es una simplificación. En una aplicación real, usaríamos una subconsulta o UNION
            $productsWithNoSales = DB::table('products')
                ->leftJoin('sales_details', 'products.id', '=', 'sales_details.product_id')
                ->whereNull('sales_details.id')
                ->select(
                    'products.id',
                    'products.name',
                    'products.sku',
                    'products.image_url',
                    'products.category',
                    'products.price',
                    'products.stock',
                    'products.cost_price',
                    DB::raw('0 as total_sold'),
                    DB::raw('0 as total_revenue')
                );

            if ($this->category !== 'all') {
                $productsWithNoSales->where('products.category', $this->category);
            }

            $productsWithNoSales = $productsWithNoSales->limit(5)->get();
        }

        // Obtener resultados finales
        $products = $query->limit($this->limit)->get();
        
        // Combinar resultados si es necesario
        if ($this->showEmpty && isset($productsWithNoSales)) {
            $products = $products->concat($productsWithNoSales);
        }

        // Calcular métricas adicionales para cada producto
        $products = $products->map(function ($product) {
            $product->profit = $product->total_revenue - ($product->cost_price * $product->total_sold);
            $product->profit_margin = $product->total_revenue > 0 
                ? ($product->profit / $product->total_revenue) * 100 
                : 0;

            $product->stock_status = match(true) {
                $product->stock <= 0 => 'out_of_stock',
                $product->stock < 5 => 'low_stock',
                $product->stock < 20 => 'medium_stock',
                default => 'in_stock',
            };

            return $product;
        });

        // Ordenar de nuevo después de añadir los productos sin ventas
        if ($this->showEmpty) {
            $sortBy = $this->sortBy;
            $products = $products->sortByDesc(function($product) use ($sortBy) {
                return match($sortBy) {
                    'revenue' => $product->total_revenue,
                    'quantity' => $product->total_sold,
                    'profit' => $product->profit,
                    'profit_margin' => $product->profit_margin,
                    default => $product->total_revenue,
                };
            })->take($this->limit);
        }

        $this->products = $products->values()->all();
    }

    protected function getViewData(): array
    {
        // Convertir productos a array para la vista
        $productsArray = collect($this->products)->map(function($product) {
            return (array) $product;
        })->toArray();

        return [
            'products' => $productsArray,
            'timeRanges' => [
                'today' => 'Hoy',
                'week' => 'Esta Semana',
                'month' => 'Este Mes',
                'quarter' => 'Este Trimestre',
                'year' => 'Este Año',
                'all' => 'Todo el tiempo',
            ],
            'sortOptions' => [
                'revenue' => 'Por Ingresos',
                'quantity' => 'Por Cantidad',
                'profit' => 'Por Ganancia',
                'profit_margin' => 'Por Margen',
            ],
            'categories' => $this->categories,
            'userConfig' => $this->userConfig,
            'currentTimeRange' => $this->timeRange,
            'currentSortBy' => $this->sortBy,
            'currentCategory' => $this->category,
            'showEmpty' => $this->showEmpty,
        ];
    }

    // Métodos para actualizar filtros
    public function updateTimeRange(string $range): void
    {
        if ($this->userConfig['allow_time_range_filter']) {
            $this->timeRange = $range;
            $this->loadProducts();
        }
    }

    public function updateSortBy(string $sort): void
    {
        if ($this->userConfig['allow_sorting_options']) {
            $this->sortBy = $sort;
            $this->loadProducts();
        }
    }

    public function updateCategory(string $category): void
    {
        if ($this->userConfig['allow_category_filter']) {
            $this->category = $category;
            $this->loadProducts();
        }
    }

    public function toggleShowEmpty(): void
    {
        $this->showEmpty = !$this->showEmpty;
        $this->loadProducts();
    }

    public static function canView(): bool
    {
        return Auth::check();
    }
}