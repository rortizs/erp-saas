<?php

namespace App\Filament\Tenant\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class ConfigurableSalesChart extends ChartWidget
{
    protected ?string $heading = 'Análisis de Ventas';
    protected string $color = 'info';
    protected static ?int $sort = 2;
    protected int | string | array $columnSpan = [
        'md' => 2,
        'xl' => 3,
    ];

    public ?string $filter = 'last_30_days';
    
    // Configuración personalizable por usuario
    protected array $userPreferences = [];

    public function mount(): void
    {
        $this->loadUserPreferences();
    }

    protected function loadUserPreferences(): void
    {
        $user = Auth::user();
        
        // En una implementación real, esto vendría de la base de datos
        // Por ahora usamos configuración por defecto basada en el rol
        $userRole = 'admin'; // Temporal: rol por defecto
        
        if ($user && method_exists($user, 'roles') && $user->roles) {
            $userRole = $user->roles->first()?->name ?? 'admin';
        }
        
        $this->userPreferences = match($userRole) {
            'admin' => [
                'default_filter' => 'last_30_days',
                'chart_type' => 'line',
                'show_comparison' => true,
                'show_orders' => true,
                'auto_refresh' => true,
            ],
            'manager' => [
                'default_filter' => 'last_7_days',
                'chart_type' => 'bar',
                'show_comparison' => true,
                'show_orders' => false,
                'auto_refresh' => true,
            ],
            'supervisor' => [
                'default_filter' => 'last_7_days',
                'chart_type' => 'line',
                'show_comparison' => false,
                'show_orders' => false,
                'auto_refresh' => false,
            ],
            default => [
                'default_filter' => 'today',
                'chart_type' => 'bar',
                'show_comparison' => false,
                'show_orders' => false,
                'auto_refresh' => false,
            ]
        };

        $this->filter = $this->userPreferences['default_filter'];
    }

    protected function getFilters(): ?array
    {
        $user = Auth::user();
        $userRole = 'admin'; // Temporal: rol por defecto
        
        if ($user && method_exists($user, 'roles') && $user->roles) {
            $userRole = $user->roles->first()?->name ?? 'admin';
        }

        // Filtros disponibles según el rol
        $allFilters = [
            'today' => 'Hoy (por horas)',
            'yesterday' => 'Ayer',
            'last_7_days' => 'Últimos 7 días',
            'last_30_days' => 'Últimos 30 días',
            'last_3_months' => 'Últimos 3 meses',
            'last_6_months' => 'Últimos 6 meses',
            'last_12_months' => 'Últimos 12 meses',
            'this_year' => 'Este año (por meses)',
            'custom' => 'Rango personalizado',
        ];

        $roleFilters = match($userRole) {
            'admin' => $allFilters,
            'manager' => array_slice($allFilters, 0, 7, true),
            'supervisor' => array_slice($allFilters, 0, 5, true),
            default => array_slice($allFilters, 0, 3, true)
        };

        return $roleFilters;
    }

    protected function getData(): array
    {
        $filter = $this->filter ?? $this->userPreferences['default_filter'];
        
        switch ($filter) {
            case 'today':
                return $this->getTodayData();
            case 'yesterday':
                return $this->getYesterdayData();
            case 'last_7_days':
                return $this->getLastDaysData(7);
            case 'last_30_days':
                return $this->getLastDaysData(30);
            case 'last_3_months':
                return $this->getLastMonthsData(3);
            case 'last_6_months':
                return $this->getLastMonthsData(6);
            case 'last_12_months':
                return $this->getLastMonthsData(12);
            case 'this_year':
                return $this->getThisYearData();
            default:
                return $this->getLastDaysData(7);
        }
    }

    private function getTodayData(): array
    {
        $labels = [];
        $salesData = [];
        $ordersData = [];

        for ($hour = 8; $hour <= 22; $hour++) { // Horario comercial
            $labels[] = sprintf('%02d:00', $hour);
            
            $startHour = Carbon::today()->addHours($hour);
            $endHour = $startHour->copy()->addHour();
            
            $sales = DB::table('sales')
                ->whereBetween('created_at', [$startHour, $endHour])
                ->where('status', 'completed')
                ->sum('total_amount');
                
            $salesData[] = (float) $sales;

            if ($this->userPreferences['show_orders']) {
                $orders = DB::table('sales')
                    ->whereBetween('created_at', [$startHour, $endHour])
                    ->where('status', 'completed')
                    ->count();
                $ordersData[] = (int) $orders;
            }
        }

        $datasets = [
            [
                'label' => 'Ventas ($)',
                'data' => $salesData,
                'backgroundColor' => 'rgba(59, 130, 246, 0.1)',
                'borderColor' => 'rgb(59, 130, 246)',
                'fill' => false,
            ]
        ];

        if ($this->userPreferences['show_orders']) {
            $datasets[] = [
                'label' => 'Órdenes',
                'data' => $ordersData,
                'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                'borderColor' => 'rgb(16, 185, 129)',
                'fill' => false,
                'yAxisID' => 'y1',
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $labels,
        ];
    }

    private function getYesterdayData(): array
    {
        $yesterday = Carbon::yesterday();
        $labels = [];
        $salesData = [];

        for ($hour = 8; $hour <= 22; $hour++) {
            $labels[] = sprintf('%02d:00', $hour);
            
            $startHour = $yesterday->copy()->addHours($hour);
            $endHour = $startHour->copy()->addHour();
            
            $sales = DB::table('sales')
                ->whereBetween('created_at', [$startHour, $endHour])
                ->where('status', 'completed')
                ->sum('total_amount');
                
            $salesData[] = (float) $sales;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Ventas Ayer ($)',
                    'data' => $salesData,
                    'backgroundColor' => 'rgba(75, 85, 99, 0.1)',
                    'borderColor' => 'rgb(75, 85, 99)',
                    'fill' => true,
                ]
            ],
            'labels' => $labels,
        ];
    }

    private function getLastDaysData(int $days): array
    {
        $labels = [];
        $salesData = [];
        $comparisonData = [];

        // Datos actuales
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $labels[] = $date->format('d/m');
            
            $sales = DB::table('sales')
                ->whereDate('created_at', $date)
                ->where('status', 'completed')
                ->sum('total_amount');
                
            $salesData[] = (float) $sales;
        }

        $datasets = [
            [
                'label' => 'Ventas ($)',
                'data' => $salesData,
                'backgroundColor' => 'rgba(59, 130, 246, 0.1)',
                'borderColor' => 'rgb(59, 130, 246)',
                'fill' => true,
            ]
        ];

        // Datos de comparación (período anterior)
        if ($this->userPreferences['show_comparison']) {
            for ($i = ($days * 2) - 1; $i >= $days; $i--) {
                $date = Carbon::today()->subDays($i);
                $sales = DB::table('sales')
                    ->whereDate('created_at', $date)
                    ->where('status', 'completed')
                    ->sum('total_amount');
                $comparisonData[] = (float) $sales;
            }

            $datasets[] = [
                'label' => 'Período Anterior ($)',
                'data' => $comparisonData,
                'backgroundColor' => 'rgba(156, 163, 175, 0.1)',
                'borderColor' => 'rgb(156, 163, 175)',
                'fill' => true,
                'borderDash' => [5, 5],
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => $labels,
        ];
    }

    private function getLastMonthsData(int $months): array
    {
        $labels = [];
        $salesData = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $startOfMonth = Carbon::now()->subMonths($i)->startOfMonth();
            $endOfMonth = Carbon::now()->subMonths($i)->endOfMonth();
            $labels[] = $startOfMonth->format('M Y');
            
            $sales = DB::table('sales')
                ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                ->where('status', 'completed')
                ->sum('total_amount');
                
            $salesData[] = (float) $sales;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Ventas Mensuales ($)',
                    'data' => $salesData,
                    'backgroundColor' => 'rgba(139, 69, 19, 0.1)',
                    'borderColor' => 'rgb(139, 69, 19)',
                    'fill' => true,
                ]
            ],
            'labels' => $labels,
        ];
    }

    private function getThisYearData(): array
    {
        $labels = [];
        $salesData = [];

        for ($month = 1; $month <= 12; $month++) {
            $startOfMonth = Carbon::create(Carbon::now()->year, $month, 1)->startOfMonth();
            $endOfMonth = Carbon::create(Carbon::now()->year, $month, 1)->endOfMonth();
            $labels[] = $startOfMonth->format('M');
            
            $sales = DB::table('sales')
                ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                ->where('status', 'completed')
                ->sum('total_amount');
                
            $salesData[] = (float) $sales;
        }

        return [
            'datasets' => [
                [
                    'label' => 'Ventas ' . Carbon::now()->year . ' ($)',
                    'data' => $salesData,
                    'backgroundColor' => 'rgba(34, 197, 94, 0.1)',
                    'borderColor' => 'rgb(34, 197, 94)',
                    'fill' => true,
                ]
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return $this->userPreferences['chart_type'] ?? 'line';
    }

    protected function getOptions(): array
    {
        $options = [
            'plugins' => [
                'legend' => [
                    'display' => true,
                    'position' => 'top',
                ],
                'tooltip' => [
                    'mode' => 'index',
                    'intersect' => false,
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'position' => 'left',
                    'title' => [
                        'display' => true,
                        'text' => 'Ventas ($)',
                    ],
                ],
            ],
            'interaction' => [
                'mode' => 'index',
                'axis' => 'x',
                'intersect' => false,
            ],
        ];

        // Configuración para doble eje Y si se muestran órdenes
        if ($this->userPreferences['show_orders'] && $this->filter === 'today') {
            $options['scales']['y1'] = [
                'type' => 'linear',
                'display' => true,
                'position' => 'right',
                'title' => [
                    'display' => true,
                    'text' => 'Órdenes',
                ],
                'grid' => [
                    'drawOnChartArea' => false,
                ],
            ];
        }

        return $options;
    }

    public static function canView(): bool
    {
        return Auth::check();
    }

    // Método para actualizar preferencias del usuario (futuro)
    public function updateUserPreferences(array $preferences): void
    {
        // En una implementación completa, esto guardaría las preferencias en la BD
        $this->userPreferences = array_merge($this->userPreferences, $preferences);
    }
}