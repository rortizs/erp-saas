<?php

namespace App\Filament\Resources\Roles\Schemas;

use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\TextInput;
use Filament\Schemas\Components\Textarea;
use Filament\Schemas\Components\Select;
use Filament\Schemas\Schema;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Información del Rol')
                    ->description('Configure los detalles básicos del rol')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255)
                            ->unique(Role::class, 'name', ignoreRecord: true)
                            ->rules(['alpha_dash'])
                            ->helperText('Use solo letras, números, guiones y guiones bajos'),
                        
                        TextInput::make('guard_name')
                            ->label('Guard')
                            ->default('tenant_sanctum')
                            ->required()
                            ->maxLength(255)
                            ->helperText('Guard de autenticación (normalmente tenant_sanctum)'),
                        
                        Textarea::make('description')
                            ->label('Descripción')
                            ->maxLength(500)
                            ->rows(3)
                            ->helperText('Descripción opcional del rol y sus responsabilidades')
                            ->columnSpanFull(),
                    ])->columns(2),
                
                Section::make('Permisos')
                    ->description('Seleccione los permisos que tendrá este rol')
                    ->schema([
                        Select::make('permissions')
                            ->label('Permisos')
                            ->multiple()
                            ->relationship('permissions', 'name')
                            ->options(function () {
                                return Permission::orderBy('name')
                                    ->pluck('name', 'id');
                            })
                            ->searchable()
                            ->preload()
                            ->helperText('Los permisos se pueden gestionar también desde la pestaña de relaciones'),
                    ])
                    ->collapsible()
                    ->collapsed(),
            ]);
    }
}
