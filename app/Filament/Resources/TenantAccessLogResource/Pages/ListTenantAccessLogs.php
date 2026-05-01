<?php

namespace App\Filament\Resources\TenantAccessLogResource\Pages;

use App\Filament\Resources\TenantAccessLogResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListTenantAccessLogs extends ListRecords
{
    protected static string $resource = TenantAccessLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('refresh')
                ->label('Actualizar')
                ->icon('heroicon-o-arrow-path')
                ->action(fn() => $this->render()),
                
            Actions\Action::make('export')
                ->label('Exportar CSV')
                ->icon('heroicon-o-document-arrow-down')
                ->action('exportCsv')
                ->color('success'),
        ];
    }
    
    public function exportCsv()
    {
        $logs = $this->getFilteredTableQuery()->get();
        
        $filename = 'tenant_access_logs_' . date('Y-m-d_H-i-s') . '.csv';
        
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];
        
        $callback = function() use ($logs) {
            $file = fopen('php://output', 'w');
            
            // Headers
            fputcsv($file, [
                'Fecha/Hora',
                'Estado',
                'Resultado', 
                'Usuario',
                'Método',
                'Ruta',
                'IP',
                'Roles',
                'Tiempo (ms)',
                'Tenant',
                'Razón'
            ]);
            
            // Data
            foreach ($logs as $log) {
                fputcsv($file, [
                    $log->occurred_at?->format('d/m/Y H:i:s'),
                    $log->success ? 'Exitoso' : 'Fallido',
                    $log->result,
                    $log->user_email,
                    $log->request_method,
                    $log->request_path,
                    $log->request_ip,
                    implode(', ', $log->user_roles ?? []),
                    $log->processing_time_ms,
                    $log->tenant_id,
                    $log->reason
                ]);
            }
            
            fclose($file);
        };
        
        return response()->streamDownload($callback, $filename, $headers);
    }
    
    protected function getHeaderWidgets(): array
    {
        return [
            TenantAccessLogResource\Widgets\AccessLogStatsWidget::class,
        ];
    }
}