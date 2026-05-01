<?php

namespace App\Filament\Tenant\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use App\Filament\Tenant\Widgets\StatsOverviewWidget;
use App\Filament\Tenant\Widgets\ConfigurableSalesChart;
use App\Filament\Tenant\Widgets\RealTimeNotificationsWidget;
use App\Filament\Tenant\Widgets\ConfigurableTopProducts;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Dashboard Principal';

    public function getWidgets(): array
    {
        return [
            StatsOverviewWidget::class,
            ConfigurableSalesChart::class,
            RealTimeNotificationsWidget::class,
            ConfigurableTopProducts::class,
        ];
    }

    public function getColumns(): int | array
    {
        return [
            'md' => 2,
            'xl' => 3,
        ];
    }
}
