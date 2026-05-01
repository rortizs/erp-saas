<?php

namespace App\Filament\Resources\Tenant\Departments\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\KeyValue;
use Filament\Schemas\Schema;
use App\Models\Tenant\User;
use App\Models\Tenant\Department;

class DepartmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Información Básica')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, $state, \Filament\Forms\Set $set) {
                                if ($operation !== 'create') {
                                    return;
                                }
                                
                                $set('code', Department::generateCode($state));
                            }),
                            
                        TextInput::make('code')
                            ->label('Código')
                            ->required()
                            ->unique(Department::class, 'code', ignoreRecord: true)
                            ->maxLength(20)
                            ->alphaDash()
                            ->uppercase(),
                            
                        Textarea::make('description')
                            ->label('Descripción')
                            ->columnSpanFull()
                            ->rows(3)
                            ->maxLength(1000),
                    ]),
                    
                Section::make('Organización')
                    ->columns(2)
                    ->schema([
                        Select::make('parent_id')
                            ->label('Departamento Padre')
                            ->relationship(
                                name: 'parent',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn ($query, $record) => 
                                    $query->active()->where('id', '!=', $record?->id ?? 0)
                            )
                            ->searchable()
                            ->preload()
                            ->nullable(),
                            
                        Select::make('manager_id')
                            ->label('Gerente')
                            ->relationship(
                                name: 'manager',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn ($query) => 
                                    $query->active()->with(['position', 'department'])
                            )
                            ->searchable(['name', 'email', 'employee_code'])
                            ->getOptionLabelFromRecordUsing(fn ($record) => 
                                "{$record->name} ({$record->employee_code}) - {$record->email}"
                            )
                            ->nullable(),
                    ]),
                    
                Section::make('Información Financiera')
                    ->columns(2)
                    ->schema([
                        TextInput::make('cost_center_code')
                            ->label('Código Centro de Costos')
                            ->maxLength(50)
                            ->alphaDash(),
                            
                        TextInput::make('budget')
                            ->label('Presupuesto')
                            ->numeric()
                            ->prefix('Q')
                            ->step(0.01)
                            ->minValue(0),
                    ]),
                    
                Section::make('Configuración Adicional')
                    ->columns(1)
                    ->schema([
                        KeyValue::make('settings')
                            ->label('Configuraciones')
                            ->keyLabel('Configuración')
                            ->valueLabel('Valor')
                            ->nullable(),
                    ]),
                    
                Section::make('Estado')
                    ->columns(1)
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Activo')
                            ->default(true)
                            ->helperText('Los departamentos inactivos no pueden tener nuevos empleados asignados'),
                    ]),
            ]);
    }
}
