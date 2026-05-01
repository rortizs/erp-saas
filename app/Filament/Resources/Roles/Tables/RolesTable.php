<?php

namespace App\Filament\Resources\Roles\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Support\Colors\Color;
use Illuminate\Database\Eloquent\Builder;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                
                TextColumn::make('description')
                    ->label('Descripción')
                    ->searchable()
                    ->limit(50)
                    ->tooltip(function (TextColumn $column): ?string {
                        $state = $column->getState();
                        return strlen($state ?? '') > 50 ? $state : null;
                    }),
                
                TextColumn::make('guard_name')
                    ->label('Guard')
                    ->badge()
                    ->color(Color::Gray)
                    ->sortable(),
                
                TextColumn::make('permissions_count')
                    ->label('Permisos')
                    ->counts('permissions')
                    ->badge()
                    ->color(function (?int $state): string {
                        return match (true) {
                            $state === 0 => 'danger',
                            $state < 5 => 'warning',
                            default => 'success',
                        };
                    })
                    ->sortable(),
                
                TextColumn::make('users_count')
                    ->label('Usuarios')
                    ->counts('users')
                    ->sortable()
                    ->badge()
                    ->color(Color::Blue),
                
                TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                
                TextColumn::make('updated_at')
                    ->label('Actualizado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('guard_name')
                    ->label('Guard')
                    ->options([
                        'tenant_sanctum' => 'Tenant Sanctum',
                        'web' => 'Web',
                        'api' => 'API',
                    ])
                    ->multiple(),
                
                Filter::make('has_permissions')
                    ->label('Con permisos')
                    ->query(fn (Builder $query): Builder => $query->has('permissions')),
                
                Filter::make('no_permissions')
                    ->label('Sin permisos')
                    ->query(fn (Builder $query): Builder => $query->doesntHave('permissions')),
                
                Filter::make('has_users')
                    ->label('Con usuarios asignados')
                    ->query(fn (Builder $query): Builder => $query->has('users')),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver')
                    ->color(Color::Gray),
                EditAction::make()
                    ->label('Editar')
                    ->color(Color::Blue),
                DeleteAction::make()
                    ->label('Eliminar')
                    ->requiresConfirmation()
                    ->modalHeading('Eliminar rol')
                    ->modalDescription(fn ($record) => 
                        "¿Está seguro de que desea eliminar el rol '{$record->name}'? Esta acción no se puede deshacer."
                    )
                    ->visible(fn ($record) => !in_array($record->name, ['super-admin', 'admin', 'system-admin']))
                    ->before(function ($record) {
                        if ($record->users()->count() > 0) {
                            throw new \Exception(
                                "No se puede eliminar el rol '{$record->name}' porque tiene usuarios asignados."
                            );
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->requiresConfirmation()
                        ->modalHeading('Eliminar roles seleccionados')
                        ->modalDescription('¿Está seguro de que desea eliminar los roles seleccionados? Esta acción no se puede deshacer.')
                        ->before(function ($records) {
                            $systemRoles = ['super-admin', 'admin', 'system-admin'];
                            $protectedRoles = $records->whereIn('name', $systemRoles);
                            
                            if ($protectedRoles->count() > 0) {
                                throw new \Exception(
                                    'No se pueden eliminar los roles del sistema: ' . 
                                    $protectedRoles->pluck('name')->implode(', ')
                                );
                            }
                            
                            $rolesWithUsers = $records->filter(fn ($role) => $role->users()->count() > 0);
                            if ($rolesWithUsers->count() > 0) {
                                throw new \Exception(
                                    'Los siguientes roles tienen usuarios asignados y no se pueden eliminar: ' . 
                                    $rolesWithUsers->pluck('name')->implode(', ')
                                );
                            }
                        }),
                ]),
            ])
            ->defaultSort('name')
            ->striped();
    }
}
