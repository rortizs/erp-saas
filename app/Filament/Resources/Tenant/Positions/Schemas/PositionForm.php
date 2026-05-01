<?php

namespace App\Filament\Resources\Tenant\Positions\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PositionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('code')
                    ->required(),
                Textarea::make('description')
                    ->columnSpanFull(),
                Select::make('department_id')
                    ->relationship('department', 'name')
                    ->required(),
                TextInput::make('level'),
                TextInput::make('min_salary')
                    ->numeric(),
                TextInput::make('max_salary')
                    ->numeric(),
                TextInput::make('requirements'),
                TextInput::make('responsibilities'),
                TextInput::make('settings'),
                Toggle::make('is_active')
                    ->required(),
            ]);
    }
}
