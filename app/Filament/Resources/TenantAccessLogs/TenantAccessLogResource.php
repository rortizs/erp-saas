<?php

namespace App\Filament\Resources\TenantAccessLogs;

use App\Filament\Resources\TenantAccessLogs\Pages\CreateTenantAccessLog;
use App\Filament\Resources\TenantAccessLogs\Pages\EditTenantAccessLog;
use App\Filament\Resources\TenantAccessLogs\Pages\ListTenantAccessLogs;
use App\Filament\Resources\TenantAccessLogs\Schemas\TenantAccessLogForm;
use App\Filament\Resources\TenantAccessLogs\Tables\TenantAccessLogsTable;
use App\Models\TenantAccessLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class TenantAccessLogResource extends Resource
{
    protected static ?string $model = TenantAccessLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'tenantAccessLog';

    public static function form(Schema $schema): Schema
    {
        return TenantAccessLogForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TenantAccessLogsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenantAccessLogs::route('/'),
            'create' => CreateTenantAccessLog::route('/create'),
            'edit' => EditTenantAccessLog::route('/{record}/edit'),
        ];
    }
}
