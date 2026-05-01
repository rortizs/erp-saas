<?php

namespace App\Filament\Resources\Roles\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\CreateAction;
use Filament\Support\Colors\Color;
use Spatie\Permission\Models\Permission;
use Illuminate\Database\Eloquent\Builder;

class PermissionsRelationManager extends RelationManager
{
    protected static string $relationship = 'permissions';
    
    protected static ?string $recordTitleAttribute = 'name';
    
    protected static ?string $title = 'Permisos';
    
    protected static ?string $modelLabel = 'Permiso';
    
    protected static ?string $pluralModelLabel = 'Permisos';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                
                Tables\Columns\TextColumn::make('description')
                    ->label('Descripción')
                    ->searchable()
                    ->limit(50)
                    ->tooltip(function (Tables\Columns\TextColumn $column): ?string {
                        $state = $column->getState();
                        return strlen($state ?? '') > 50 ? $state : null;
                    }),
                
                Tables\Columns\TextColumn::make('guard_name')
                    ->label('Guard')
                    ->badge()
                    ->color(Color::Gray)
                    ->sortable(),
                
                Tables\Columns\TextColumn::make('category')
                    ->label('Categoría')
                    ->getStateUsing(function ($record): ?string {
                        // Extraer categoría del nombre del permiso
                        if (preg_match('/^([a-z-_]+)[\-\.]/', $record->name, $matches)) {
                            return $matches[1];
                        }
                        return 'general';
                    })
                    ->badge()
                    ->color(Color::Blue),
                
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('guard_name')
                    ->label('Guard')
                    ->options([
                        'tenant_sanctum' => 'Tenant Sanctum',
                        'web' => 'Web',
                        'api' => 'API',
                    ])
                    ->multiple(),
                
                Tables\Filters\Filter::make('category')
                    ->label('Categoría')
                    ->form([
                        \Filament\Forms\Components\Select::make('category')
                            ->label('Categoría')
                            ->options(function () {
                                return Permission::all()
                                    ->map(function ($permission) {
                                        if (preg_match('/^([a-z-_]+)[\-\.]/', $permission->name, $matches)) {
                                            return $matches[1];
                                        }
                                        return 'general';
                                    })
                                    ->unique()
                                    ->sort()
                                    ->mapWithKeys(fn ($cat) => [$cat => ucwords(str_replace(['-', '_'], ' ', $cat))]);
                            })
                            ->multiple(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (!empty($data['category'])) {
                            $query->where(function (Builder $q) use ($data) {
                                foreach ($data['category'] as $category) {
                                    $q->orWhere('name', 'LIKE', "{$category}-%")
                                      ->orWhere('name', 'LIKE', "{$category}.%");
                                }
                            });
                        }
                        
                        return $query;
                    }),
            ])
            ->headerActions([
                Tables\Actions\AttachAction::make()
                    ->label('Asignar permiso')
                    ->form(fn (Tables\Actions\AttachAction $action): array => [
                        $action->getRecordSelect()
                            ->searchable()
                            ->preload()
                            ->getSearchResultsUsing(function (string $search): array {
                                return Permission::where('name', 'like', "%{$search}%")
                                    ->orWhere('description', 'like', "%{$search}%")
                                    ->limit(50)
                                    ->pluck('name', 'id')
                                    ->toArray();
                            })
                            ->getOptionLabelUsing(fn ($value): ?string => 
                                Permission::find($value)?->name
                            ),
                    ])
                    ->preloadRecordSelect()
                    ->successNotificationTitle('Permiso asignado exitosamente'),
                    
                Tables\Actions\CreateAction::make()
                    ->label('Crear permiso')
                    ->form([
                        \Filament\Forms\Components\TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255)
                            ->unique(Permission::class, 'name')
                            ->rules(['alpha_dash'])
                            ->helperText('Use solo letras, números, guiones y guiones bajos'),
                        
                        \Filament\Forms\Components\TextInput::make('guard_name')
                            ->label('Guard')
                            ->default('tenant_sanctum')
                            ->required()
                            ->maxLength(255),
                        
                        \Filament\Forms\Components\Textarea::make('description')
                            ->label('Descripción')
                            ->maxLength(500)
                            ->rows(3),
                    ])
                    ->mutateFormDataUsing(function (array $data): array {
                        // Auto-formatear nombre del permiso
                        $data['name'] = strtolower(trim($data['name']));
                        $data['name'] = preg_replace('/[^a-z0-9\-_]/', '-', $data['name']);
                        $data['name'] = preg_replace('/\-+/', '-', $data['name']);
                        $data['name'] = trim($data['name'], '-');
                        
                        return $data;
                    })
                    ->successNotificationTitle('Permiso creado y asignado exitosamente'),
            ])
            ->actions([
                Tables\Actions\DetachAction::make()
                    ->label('Desasignar')
                    ->requiresConfirmation()
                    ->modalHeading('Desasignar permiso')
                    ->modalDescription(fn ($record) => 
                        "¿Está seguro de que desea desasignar el permiso '{$record->name}' de este rol?"
                    )
                    ->successNotificationTitle('Permiso desasignado exitosamente'),
                    
                Tables\Actions\Action::make('view')
                    ->label('Ver detalles')
                    ->icon('heroicon-o-eye')
                    ->color(Color::Gray)
                    ->modalHeading(fn ($record) => "Permiso: {$record->name}")
                    ->modalContent(function ($record) {
                        $category = 'general';
                        if (preg_match('/^([a-z-_]+)[\-\.]/', $record->name, $matches)) {
                            $category = $matches[1];
                        }
                        
                        $rolesCount = $record->roles()->count();
                        
                        return view('filament.permission-details', [
                            'permission' => $record,
                            'category' => $category,
                            'rolesCount' => $rolesCount,
                        ]);
                    })
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DetachBulkAction::make()
                        ->label('Desasignar seleccionados')
                        ->requiresConfirmation()
                        ->modalHeading('Desasignar permisos seleccionados')
                        ->modalDescription('¿Está seguro de que desea desasignar los permisos seleccionados de este rol?')
                        ->successNotificationTitle('Permisos desasignados exitosamente'),
                ]),
            ])
            ->defaultSort('name')
            ->striped();
    }
    
    /**
     * Determinar si el usuario puede ver esta relación
     */
    public static function canViewForRecord(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view-permissions') ?? false;
    }
    
    /**
     * Determinar si el usuario puede gestionar esta relación
     */
    public function canAttach(): bool
    {
        return auth()->user()?->can('manage-permissions') ?? false;
    }
    
    public function canDetach(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->can('manage-permissions') ?? false;
    }
    
    public function canCreate(): bool
    {
        return auth()->user()?->can('manage-permissions') ?? false;
    }
}