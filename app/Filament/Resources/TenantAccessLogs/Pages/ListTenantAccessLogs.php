<?php

namespace App\Filament\Resources\TenantAccessLogs\Pages;

use App\Filament\Resources\TenantAccessLogs\TenantAccessLogResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTenantAccessLogs extends ListRecords
{
    protected static string $resource = TenantAccessLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
