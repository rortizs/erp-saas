<?php

namespace App\Filament\Resources\Tenant\Departments;

use App\Filament\Resources\Tenant\Departments\Pages\CreateDepartment;
use App\Filament\Resources\Tenant\Departments\Pages\EditDepartment;
use App\Filament\Resources\Tenant\Departments\Pages\ListDepartments;
use App\Filament\Resources\Tenant\Departments\Schemas\DepartmentForm;
use App\Filament\Resources\Tenant\Departments\Tables\DepartmentsTable;
use App\Models\Tenant\Department;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static ?string $recordTitleAttribute = 'name';
    
    protected static ?string $navigationLabel = 'Departamentos';
    
    protected static ?string $modelLabel = 'Departamento';
    
    protected static ?string $pluralModelLabel = 'Departamentos';
    
    // protected static ?string $navigationGroup = 'Organización';
    
    protected static ?int $navigationSort = 1;
    
    protected static ?string $slug = 'departments';
    
    public static function getNavigationBadge(): ?string
    {
        return static::getModel()::active()->count();
    }
    
    public static function getNavigationBadgeColor(): ?string
    {
        return static::getModel()::active()->count() > 10 ? 'warning' : 'primary';
    }

    public static function form(Schema $schema): Schema
    {
        return DepartmentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DepartmentsTable::configure($table);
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
            'index' => ListDepartments::route('/'),
            'create' => CreateDepartment::route('/create'),
            'edit' => EditDepartment::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
