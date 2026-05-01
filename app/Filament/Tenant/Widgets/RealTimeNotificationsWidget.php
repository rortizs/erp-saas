<?php

namespace App\Filament\Tenant\Widgets;

use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\View\View;
use Carbon\Carbon;

class RealTimeNotificationsWidget extends Widget
{
    protected string $view = 'filament.tenant.widgets.real-time-notifications';
    protected static ?int $sort = 3;
    protected int | string | array $columnSpan = [
        'md' => 1,
        'xl' => 2,
    ];

    // Configuración de polling para actualizaciones automáticas
    protected ?string $pollingInterval = '30s';
    protected ?string $maxHeight = '400px';

    // Configuración por usuario/rol
    protected array $userConfig = [];
    protected array $notifications = [];
    protected array $alertLevels = ['critical', 'warning', 'info', 'success'];

    public function mount(): void
    {
        $this->loadUserConfiguration();
        $this->loadNotifications();
    }

    public function getPollingInterval(): ?string
    {
        return $this->pollingInterval;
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
                'max_notifications' => 20,
                'show_levels' => ['critical', 'warning', 'info', 'success'],
                'auto_refresh' => true,
                'polling_interval' => '15s',
                'show_system_alerts' => true,
                'show_user_actions' => true,
                'show_sales_alerts' => true,
                'show_inventory_alerts' => true,
                'show_financial_alerts' => true,
            ],
            'manager' => [
                'max_notifications' => 15,
                'show_levels' => ['critical', 'warning', 'info'],
                'auto_refresh' => true,
                'polling_interval' => '30s',
                'show_system_alerts' => true,
                'show_user_actions' => false,
                'show_sales_alerts' => true,
                'show_inventory_alerts' => true,
                'show_financial_alerts' => false,
            ],
            'supervisor' => [
                'max_notifications' => 10,
                'show_levels' => ['critical', 'warning'],
                'auto_refresh' => true,
                'polling_interval' => '60s',
                'show_system_alerts' => false,
                'show_user_actions' => false,
                'show_sales_alerts' => true,
                'show_inventory_alerts' => true,
                'show_financial_alerts' => false,
            ],
            default => [
                'max_notifications' => 5,
                'show_levels' => ['critical'],
                'auto_refresh' => false,
                'polling_interval' => null,
                'show_system_alerts' => false,
                'show_user_actions' => false,
                'show_sales_alerts' => false,
                'show_inventory_alerts' => false,
                'show_financial_alerts' => false,
            ]
        };

        // Actualizar el polling interval según la configuración del usuario
        if ($this->userConfig['auto_refresh'] && $this->userConfig['polling_interval']) {
            $this->pollingInterval = $this->userConfig['polling_interval'];
        } else {
            $this->pollingInterval = null;
        }
    }

    protected function loadNotifications(): void
    {
        $this->notifications = [];

        // Cargar diferentes tipos de notificaciones según la configuración del usuario
        if ($this->userConfig['show_inventory_alerts']) {
            $this->notifications = array_merge($this->notifications, $this->getInventoryAlerts());
        }

        if ($this->userConfig['show_sales_alerts']) {
            $this->notifications = array_merge($this->notifications, $this->getSalesAlerts());
        }

        if ($this->userConfig['show_financial_alerts']) {
            $this->notifications = array_merge($this->notifications, $this->getFinancialAlerts());
        }

        if ($this->userConfig['show_system_alerts']) {
            $this->notifications = array_merge($this->notifications, $this->getSystemAlerts());
        }

        if ($this->userConfig['show_user_actions']) {
            $this->notifications = array_merge($this->notifications, $this->getUserActionAlerts());
        }

        // Filtrar por niveles permitidos
        $this->notifications = array_filter($this->notifications, function($notification) {
            return in_array($notification['level'], $this->userConfig['show_levels']);
        });

        // Ordenar por prioridad y fecha
        usort($this->notifications, function($a, $b) {
            $priorities = ['critical' => 4, 'warning' => 3, 'info' => 2, 'success' => 1];
            $priorityDiff = ($priorities[$b['level']] ?? 0) - ($priorities[$a['level']] ?? 0);
            
            if ($priorityDiff === 0) {
                return $b['created_at']->timestamp - $a['created_at']->timestamp;
            }
            
            return $priorityDiff;
        });

        // Limitar según la configuración del usuario
        $this->notifications = array_slice($this->notifications, 0, $this->userConfig['max_notifications']);
    }

    protected function getInventoryAlerts(): array
    {
        $alerts = [];

        // Stock bajo
        $lowStockItems = DB::table('products')
            ->where('stock', '<=', DB::raw('min_stock'))
            ->where('stock', '>', 0)
            ->select('name', 'stock', 'min_stock', 'updated_at')
            ->get();

        foreach ($lowStockItems as $item) {
            $alerts[] = [
                'id' => 'low_stock_' . md5($item->name),
                'type' => 'inventory',
                'level' => 'warning',
                'title' => 'Stock Bajo',
                'message' => "El producto '{$item->name}' tiene stock bajo ({$item->stock} unidades, mínimo {$item->min_stock})",
                'created_at' => Carbon::parse($item->updated_at),
                'icon' => 'heroicon-o-exclamation-triangle',
                'color' => 'warning',
                'action' => [
                    'label' => 'Ver Producto',
                    'url' => '#', // URL real al producto
                ]
            ];
        }

        // Stock agotado
        $outOfStockItems = DB::table('products')
            ->where('stock', '<=', 0)
            ->select('name', 'updated_at')
            ->limit(5)
            ->get();

        foreach ($outOfStockItems as $item) {
            $alerts[] = [
                'id' => 'out_of_stock_' . md5($item->name),
                'type' => 'inventory',
                'level' => 'critical',
                'title' => 'Stock Agotado',
                'message' => "El producto '{$item->name}' está agotado",
                'created_at' => Carbon::parse($item->updated_at),
                'icon' => 'heroicon-o-x-circle',
                'color' => 'danger',
                'action' => [
                    'label' => 'Reabastecer',
                    'url' => '#',
                ]
            ];
        }

        return $alerts;
    }

    protected function getSalesAlerts(): array
    {
        $alerts = [];
        $now = Carbon::now();

        // Ventas inusuales (muy altas en la última hora)
        $hourlyAverage = DB::table('sales')
            ->where('created_at', '>=', $now->copy()->subDays(7))
            ->where('status', 'completed')
            ->selectRaw('AVG(total_amount) as avg_hourly')
            ->first();

        $lastHourSales = DB::table('sales')
            ->where('created_at', '>=', $now->copy()->subHour())
            ->where('status', 'completed')
            ->sum('total_amount');

        if ($hourlyAverage && $lastHourSales > ($hourlyAverage->avg_hourly * 2)) {
            $alerts[] = [
                'id' => 'high_sales_' . $now->format('YmdH'),
                'type' => 'sales',
                'level' => 'success',
                'title' => 'Ventas Altas',
                'message' => "Las ventas de la última hora son excepcionalmente altas: $" . number_format($lastHourSales, 2),
                'created_at' => $now,
                'icon' => 'heroicon-o-trending-up',
                'color' => 'success',
            ];
        }

        // Ventas bajas (comparado con el mismo día de la semana pasada)
        $sameDayLastWeek = DB::table('sales')
            ->whereDate('created_at', $now->copy()->subWeek())
            ->where('status', 'completed')
            ->sum('total_amount');

        $today = DB::table('sales')
            ->whereDate('created_at', $now)
            ->where('status', 'completed')
            ->sum('total_amount');

        if ($sameDayLastWeek > 0 && $today < ($sameDayLastWeek * 0.7)) {
            $alerts[] = [
                'id' => 'low_sales_' . $now->format('Ymd'),
                'type' => 'sales',
                'level' => 'warning',
                'title' => 'Ventas Bajas',
                'message' => "Las ventas de hoy están 30% por debajo del mismo día de la semana pasada",
                'created_at' => $now,
                'icon' => 'heroicon-o-trending-down',
                'color' => 'warning',
            ];
        }

        return $alerts;
    }

    protected function getFinancialAlerts(): array
    {
        $alerts = [];
        $now = Carbon::now();

        // Facturas vencidas
        $overdueInvoices = DB::table('invoices')
            ->where('due_date', '<', $now)
            ->where('status', 'pending')
            ->count();

        if ($overdueInvoices > 0) {
            $alerts[] = [
                'id' => 'overdue_invoices',
                'type' => 'financial',
                'level' => 'critical',
                'title' => 'Facturas Vencidas',
                'message' => "Tienes {$overdueInvoices} factura(s) vencida(s)",
                'created_at' => $now,
                'icon' => 'heroicon-o-document-text',
                'color' => 'danger',
                'action' => [
                    'label' => 'Ver Facturas',
                    'url' => '#',
                ]
            ];
        }

        // Gastos altos del mes
        $monthlyExpenses = DB::table('expenses')
            ->whereMonth('created_at', $now->month)
            ->whereYear('created_at', $now->year)
            ->sum('amount');

        $lastMonthExpenses = DB::table('expenses')
            ->whereMonth('created_at', $now->copy()->subMonth()->month)
            ->whereYear('created_at', $now->copy()->subMonth()->year)
            ->sum('amount');

        if ($lastMonthExpenses > 0 && $monthlyExpenses > ($lastMonthExpenses * 1.2)) {
            $alerts[] = [
                'id' => 'high_expenses_' . $now->format('Ym'),
                'type' => 'financial',
                'level' => 'warning',
                'title' => 'Gastos Altos',
                'message' => "Los gastos de este mes superan en 20% los del mes pasado",
                'created_at' => $now,
                'icon' => 'heroicon-o-currency-dollar',
                'color' => 'warning',
            ];
        }

        return $alerts;
    }

    protected function getSystemAlerts(): array
    {
        $alerts = [];
        $now = Carbon::now();

        // Errores recientes en logs (simulado)
        $recentErrors = DB::table('activity_log')
            ->where('created_at', '>=', $now->copy()->subHours(2))
            ->where('log_name', 'error')
            ->count();

        if ($recentErrors > 10) {
            $alerts[] = [
                'id' => 'system_errors',
                'type' => 'system',
                'level' => 'critical',
                'title' => 'Errores del Sistema',
                'message' => "Se han detectado {$recentErrors} errores en las últimas 2 horas",
                'created_at' => $now,
                'icon' => 'heroicon-o-exclamation-circle',
                'color' => 'danger',
            ];
        }

        // Respaldo de base de datos (simulado)
        $lastBackup = Carbon::now()->subDays(2); // Simular último respaldo
        if ($lastBackup->diffInHours($now) > 24) {
            $alerts[] = [
                'id' => 'backup_needed',
                'type' => 'system',
                'level' => 'warning',
                'title' => 'Respaldo Requerido',
                'message' => "El último respaldo fue hace más de 24 horas",
                'created_at' => $now,
                'icon' => 'heroicon-o-server',
                'color' => 'warning',
            ];
        }

        return $alerts;
    }

    protected function getUserActionAlerts(): array
    {
        $alerts = [];
        $now = Carbon::now();

        // Nuevos usuarios registrados
        $newUsers = DB::table('users')
            ->where('created_at', '>=', $now->copy()->subHours(6))
            ->count();

        if ($newUsers > 0) {
            $alerts[] = [
                'id' => 'new_users_' . $now->format('YmdH'),
                'type' => 'user_action',
                'level' => 'info',
                'title' => 'Nuevos Usuarios',
                'message' => "{$newUsers} nuevo(s) usuario(s) se ha(n) registrado",
                'created_at' => $now,
                'icon' => 'heroicon-o-user-plus',
                'color' => 'info',
            ];
        }

        // Intentos de login fallidos
        $failedLogins = DB::table('activity_log')
            ->where('created_at', '>=', $now->copy()->subHour())
            ->where('description', 'LIKE', '%failed login%')
            ->count();

        if ($failedLogins > 5) {
            $alerts[] = [
                'id' => 'failed_logins',
                'type' => 'user_action',
                'level' => 'warning',
                'title' => 'Intentos de Login Fallidos',
                'message' => "{$failedLogins} intentos de login fallidos en la última hora",
                'created_at' => $now,
                'icon' => 'heroicon-o-lock-closed',
                'color' => 'warning',
            ];
        }

        return $alerts;
    }

    protected function getViewData(): array
    {
        return [
            'notifications' => $this->notifications,
            'userConfig' => $this->userConfig,
            'totalCount' => count($this->notifications),
            'criticalCount' => count(array_filter($this->notifications, fn($n) => $n['level'] === 'critical')),
            'warningCount' => count(array_filter($this->notifications, fn($n) => $n['level'] === 'warning')),
        ];
    }

    public static function canView(): bool
    {
        return Auth::check();
    }

    // Método para marcar notificación como leída
    public function markAsRead(string $notificationId): void
    {
        // En implementación real, marcar en BD
        session()->put("notification_read_{$notificationId}", true);
    }

    // Método para cerrar/descartar notificación
    public function dismissNotification(string $notificationId): void
    {
        // En implementación real, actualizar en BD
        session()->put("notification_dismissed_{$notificationId}", true);
        $this->dispatch('notification-dismissed', $notificationId);
    }
}