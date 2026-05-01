<?php

namespace App\Filament\Resources\TenantAccessLogResource\Widgets;

use App\Models\TenantAccessLog;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Carbon\Carbon;

class AccessLogStatsWidget extends BaseWidget
{
    protected function getStats(): array
    {
        $tenantId = tenant('id');
        $today = Carbon::today();
        $last24h = Carbon::now()->subDay();
        $last7d = Carbon::now()->subWeek();
        
        // Estadísticas de hoy
        $todayTotal = TenantAccessLog::forTenant($tenantId)
            ->whereDate('occurred_at', $today)
            ->count();
            
        $todaySuccess = TenantAccessLog::forTenant($tenantId)
            ->whereDate('occurred_at', $today)
            ->successful()
            ->count();
            
        $todayFailed = $todayTotal - $todaySuccess;
        
        // Estadísticas de últimas 24h
        $last24hTotal = TenantAccessLog::forTenant($tenantId)
            ->where('occurred_at', '>=', $last24h)
            ->count();
            
        $last24hSuccess = TenantAccessLog::forTenant($tenantId)
            ->where('occurred_at', '>=', $last24h)
            ->successful()
            ->count();
            
        // Rate de éxito
        $successRate = $todayTotal > 0 ? round(($todaySuccess / $todayTotal) * 100, 1) : 0;
        
        // Tiempo promedio de procesamiento
        $avgProcessingTime = TenantAccessLog::forTenant($tenantId)
            ->whereDate('occurred_at', $today)
            ->whereNotNull('processing_time_ms')
            ->avg('processing_time_ms') ?? 0;
            
        // Top IP con fallas
        $topFailingIp = TenantAccessLog::forTenant($tenantId)
            ->failed()
            ->where('occurred_at', '>=', $last7d)
            ->selectRaw('request_ip, count(*) as failure_count')
            ->groupBy('request_ip')
            ->orderByDesc('failure_count')
            ->first();
            
        // Requests lentos hoy
        $slowRequestsToday = TenantAccessLog::forTenant($tenantId)
            ->whereDate('occurred_at', $today)
            ->slowRequests(500)
            ->count();
        
        return [
            Stat::make('Accesos Hoy', $todayTotal)
                ->description($todaySuccess . ' exitosos, ' . $todayFailed . ' fallidos')
                ->descriptionIcon($todayFailed > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($todayFailed > ($todayTotal * 0.1) ? 'danger' : 'success')
                ->chart($this->getHourlyChart($tenantId, $today)),
                
            Stat::make('Rate de Éxito', $successRate . '%')
                ->description('Basado en accesos de hoy')
                ->descriptionIcon($successRate >= 95 ? 'heroicon-m-check-badge' : 'heroicon-m-shield-exclamation')
                ->color($successRate >= 95 ? 'success' : ($successRate >= 85 ? 'warning' : 'danger')),
                
            Stat::make('Tiempo Promedio', number_format($avgProcessingTime, 1) . 'ms')
                ->description('Tiempo de procesamiento hoy')
                ->descriptionIcon($avgProcessingTime > 1000 ? 'heroicon-m-clock' : 'heroicon-m-bolt')
                ->color($avgProcessingTime > 1000 ? 'danger' : ($avgProcessingTime > 500 ? 'warning' : 'success')),
                
            Stat::make('Últimas 24h', $last24hTotal)
                ->description($last24hSuccess . ' exitosos')
                ->descriptionIcon('heroicon-m-calendar-days')
                ->color($last24hSuccess == $last24hTotal ? 'success' : 'info'),
                
            Stat::make('Requests Lentos', $slowRequestsToday)
                ->description('Más de 500ms hoy')
                ->descriptionIcon($slowRequestsToday > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check')
                ->color($slowRequestsToday > 10 ? 'danger' : ($slowRequestsToday > 0 ? 'warning' : 'success')),
                
            Stat::make('IP con más Fallas', $topFailingIp?->request_ip ?? 'N/A')
                ->description(($topFailingIp?->failure_count ?? 0) . ' fallas en 7 días')
                ->descriptionIcon('heroicon-m-shield-exclamation')
                ->color($topFailingIp && $topFailingIp->failure_count > 50 ? 'danger' : 'info'),
        ];
    }
    
    protected function getHourlyChart(string $tenantId, Carbon $date): array
    {
        $hourlyStats = [];
        
        for ($hour = 0; $hour < 24; $hour++) {
            $count = TenantAccessLog::forTenant($tenantId)
                ->whereDate('occurred_at', $date)
                ->whereRaw('HOUR(occurred_at) = ?', [$hour])
                ->count();
                
            $hourlyStats[] = $count;
        }
        
        return $hourlyStats;
    }
    
    protected function getPollingInterval(): ?string
    {
        return '30s';
    }
}