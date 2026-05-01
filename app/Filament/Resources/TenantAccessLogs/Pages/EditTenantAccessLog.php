<?php

namespace App\Filament\Resources\TenantAccessLogs\Pages;

use App\Filament\Resources\TenantAccessLogs\TenantAccessLogResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTenantAccessLog extends EditRecord
{
    protected static string $resource = TenantAccessLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
