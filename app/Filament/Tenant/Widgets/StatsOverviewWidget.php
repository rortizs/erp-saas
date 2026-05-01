<?php

namespace App\Filament\Tenant\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class StatsOverviewWidget extends BaseWidget
{
    protected ?string $pollingInterval = '30s';
    protected static bool $isLazy = true;
    protected int | string | array $columnSpan = 'full';

    // Configuración de widgets por rol
    protected function getConfigurableStats(): array
    {
        $user = Auth::user();
        $userRole = 'admin'; // Temporal: rol por defecto
        
        if ($user && method_exists($user, 'roles') && $user->roles) {
            $userRole = $user->roles->first()?->name ?? 'admin';
        }
        
        // Configuración base de stats disponibles
        $availableStats = [
            'sales_today' => $this->getSalesTodayStat(),
            'sales_month' => $this->getSalesMonthStat(),
            'products_low_stock' => $this->getLowStockStat(),
            'active_customers' => $this->getActiveCustomersStat(),
            'pending_orders' => $this->getPendingOrdersStat(),
            'revenue_comparison' => $this->getRevenueComparisonStat(),
        ];

        // Configuración por rol - qué stats puede ver cada rol
        $roleConfigs = [
            'admin' => ['sales_today', 'sales_month', 'products_low_stock', 'active_customers', 'pending_orders', 'revenue_comparison'],
            'manager' => ['sales_today', 'sales_month', 'products_low_stock', 'active_customers', 'pending_orders'],
            'supervisor' => ['sales_today', 'sales_month', 'products_low_stock', 'pending_orders'],
            'employee' => ['sales_today', 'products_low_stock', 'pending_orders'],
            'viewer' => ['sales_today', 'active_customers'],
        ];

        $allowedStats = $roleConfigs[$userRole] ?? $roleConfigs['viewer'];
        
        return array_intersect_key($availableStats, array_flip($allowedStats));
    }

    protected function getStats(): array
    {
        return array_values($this->getConfigurableStats());
    }

    private function getSalesTodayStat(): Stat
    {
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();

        $salesToday = DB::table('sales')
            ->whereDate('created_at', $today)
            ->where('status', 'completed')
            ->sum('total_amount');

        $salesYesterday = DB::table('sales')
            ->whereDate('created_at', $yesterday)
            ->where('status', 'completed')
            ->sum('total_amount');

        $change = $salesYesterday > 0 ? (($salesToday - $salesYesterday) / $salesYesterday) * 100 : 0;

        return Stat::make('Ventas Hoy', '$' . number_format($salesToday, 2))
            ->description(($change >= 0 ? '+' : '') . number_format($change, 1) . '% vs ayer')
            ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($change >= 0 ? 'success' : 'danger')
            ->chart($this->getDailySalesChart(7));
    }

    private function getSalesMonthStat(): Stat
    {
        $thisMonth = Carbon::now()->startOfMonth();
        $lastMonth = Carbon::now()->subMonth();

        $salesThisMonth = DB::table('sales')
            ->where('created_at', '>=', $thisMonth)
            ->where('status', 'completed')
            ->sum('total_amount');

        $salesLastMonth = DB::table('sales')
            ->whereBetween('created_at', [$lastMonth->startOfMonth(), $lastMonth->endOfMonth()])
            ->where('status', 'completed')
            ->sum('total_amount');

        $change = $salesLastMonth > 0 ? (($salesThisMonth - $salesLastMonth) / $salesLastMonth) * 100 : 0;

        return Stat::make('Ventas Este Mes', '$' . number_format($salesThisMonth, 2))
            ->description(($change >= 0 ? '+' : '') . number_format($change, 1) . '% vs mes anterior')
            ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($change >= 0 ? 'success' : 'danger')
            ->chart($this->getMonthlySalesChart());
    }

    private function getLowStockStat(): Stat
    {
        $lowStockCount = DB::table('products')
            ->where('status', 'active')
            ->where(function($query) {
                $query->where('stock', '<=', 0)
                      ->orWhere(function($subQuery) {
                          $subQuery->whereRaw('stock <= min_stock')
                                   ->where('min_stock', '>', 0);
                      })
                      ->orWhere(function($subQuery) {
                          $subQuery->where('stock', '<', 10)
                                   ->where(function($innerQuery) {
                                       $innerQuery->whereNull('min_stock')
                                                 ->orWhere('min_stock', '<=', 0);
                                   });
                      });
            })
            ->count();

        $totalProducts = DB::table('products')->where('status', 'active')->count();

        return Stat::make('Stock Bajo', $lowStockCount)
            ->description('De ' . $totalProducts . ' productos activos')
            ->descriptionIcon('heroicon-m-exclamation-triangle')
            ->color($lowStockCount > 5 ? 'danger' : ($lowStockCount > 0 ? 'warning' : 'success'));
    }

    private function getActiveCustomersStat(): Stat
    {
        $activeCustomers = DB::table('sales')
            ->distinct('customer_id')
            ->where('created_at', '>=', Carbon::now()->subDays(30))
            ->where('status', 'completed')
            ->count();

        $totalCustomers = DB::table('customers')->where('status', 'active')->count();
        $percentage = $totalCustomers > 0 ? ($activeCustomers / $totalCustomers) * 100 : 0;

        return Stat::make('Clientes Activos', $activeCustomers)
            ->description(number_format($percentage, 1) . '% del total (' . $totalCustomers . ')')
            ->descriptionIcon('heroicon-m-users')
            ->color('info');
    }

    private function getPendingOrdersStat(): Stat
    {
        $pendingOrders = DB::table('sales')
            ->where('status', 'pending')
            ->count();

        $pendingValue = DB::table('sales')
            ->where('status', 'pending')
            ->sum('total_amount');

        return Stat::make('Órdenes Pendientes', $pendingOrders)
            ->description('Valor: $' . number_format($pendingValue, 2))
            ->descriptionIcon('heroicon-m-clock')
            ->color($pendingOrders > 10 ? 'warning' : 'success');
    }

    private function getRevenueComparisonStat(): Stat
    {
        $currentWeek = Carbon::now()->startOfWeek();
        $lastWeek = Carbon::now()->subWeek()->startOfWeek();

        $currentWeekRevenue = DB::table('sales')
            ->where('created_at', '>=', $currentWeek)
            ->where('status', 'completed')
            ->sum('total_amount');

        $lastWeekRevenue = DB::table('sales')
            ->whereBetween('created_at', [$lastWeek, $lastWeek->copy()->endOfWeek()])
            ->where('status', 'completed')
            ->sum('total_amount');

        $change = $lastWeekRevenue > 0 ? (($currentWeekRevenue - $lastWeekRevenue) / $lastWeekRevenue) * 100 : 0;

        return Stat::make('Ingresos Semana', '$' . number_format($currentWeekRevenue, 2))
            ->description(($change >= 0 ? '+' : '') . number_format($change, 1) . '% vs semana anterior')
            ->descriptionIcon($change >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($change >= 0 ? 'success' : 'danger')
            ->chart($this->getWeeklySalesChart());
    }

    private function getDailySalesChart(int $days): array
    {
        $data = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $sales = DB::table('sales')
                ->whereDate('created_at', $date)
                ->where('status', 'completed')
                ->sum('total_amount');
            $data[] = (float) $sales;
        }
        return $data;
    }

    private function getMonthlySalesChart(): array
    {
        $data = [];
        for ($i = 5; $i >= 0; $i--) {
            $startOfMonth = Carbon::now()->subMonths($i)->startOfMonth();
            $endOfMonth = Carbon::now()->subMonths($i)->endOfMonth();
            
            $sales = DB::table('sales')
                ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                ->where('status', 'completed')
                ->sum('total_amount');
            $data[] = (float) $sales;
        }
        return $data;
    }

    private function getWeeklySalesChart(): array
    {
        $data = [];
        for ($i = 6; $i >= 0; $i--) {
            $startOfWeek = Carbon::now()->subWeeks($i)->startOfWeek();
            $endOfWeek = Carbon::now()->subWeeks($i)->endOfWeek();
            
            $sales = DB::table('sales')
                ->whereBetween('created_at', [$startOfWeek, $endOfWeek])
                ->where('status', 'completed')
                ->sum('total_amount');
            $data[] = (float) $sales;
        }
        return $data;
    }

    // Método para personalizar widgets según preferencias del usuario
    public static function canView(): bool
    {
        return Auth::check();
    }

    // Configuración avanzada de pollings según el rol
    public function getPollingInterval(): ?string
    {
        $user = Auth::user();
        $userRole = 'admin'; // Temporal: rol por defecto
        
        if ($user && method_exists($user, 'roles') && $user->roles) {
            $userRole = $user->roles->first()?->name ?? 'admin';
        }
        
        return match($userRole) {
            'admin', 'manager' => '15s',
            'supervisor' => '30s',
            default => '60s'
        };
    }
}