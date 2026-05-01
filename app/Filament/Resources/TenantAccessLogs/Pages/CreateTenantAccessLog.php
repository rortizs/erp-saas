<?php

namespace App\Filament\Resources\TenantAccessLogs\Pages;

use App\Filament\Resources\TenantAccessLogs\TenantAccessLogResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTenantAccessLog extends CreateRecord
{
    protected static string $resource = TenantAccessLogResource::class;
}
