<?php

namespace App\Filament\Resources\Tenant\Users\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required(),
                TextInput::make('personal_email')
                    ->email(),
                DateTimePicker::make('email_verified_at'),
                TextInput::make('password')
                    ->password()
                    ->required(),
                TextInput::make('phone')
                    ->tel(),
                TextInput::make('mobile_phone')
                    ->tel(),
                TextInput::make('work_phone_ext')
                    ->tel(),
                TextInput::make('avatar'),
                TextInput::make('position'),
                TextInput::make('employee_code'),
                TextInput::make('salary')
                    ->numeric(),
                TextInput::make('hourly_rate')
                    ->numeric(),
                TextInput::make('benefits'),
                TextInput::make('skills'),
                TextInput::make('certifications'),
                TextInput::make('education'),
                DatePicker::make('hire_date'),
                Select::make('employment_type')
                    ->options([
            'full_time' => 'Full time',
            'part_time' => 'Part time',
            'contract' => 'Contract',
            'intern' => 'Intern',
            'consultant' => 'Consultant',
        ])
                    ->default('full_time')
                    ->required(),
                Select::make('work_schedule')
                    ->options([
            'standard' => 'Standard',
            'flexible' => 'Flexible',
            'remote' => 'Remote',
            'hybrid' => 'Hybrid',
            'shift' => 'Shift',
        ])
                    ->default('standard')
                    ->required(),
                DatePicker::make('contract_end_date'),
                DatePicker::make('probation_end_date'),
                Textarea::make('job_description')
                    ->columnSpanFull(),
                DatePicker::make('birth_date'),
                Select::make('gender')
                    ->options(['M' => 'M', 'F' => 'F', 'Other' => 'Other']),
                TextInput::make('marital_status'),
                TextInput::make('national_id'),
                TextInput::make('passport_number'),
                DatePicker::make('passport_expiry'),
                Textarea::make('address')
                    ->columnSpanFull(),
                TextInput::make('emergency_contact'),
                TextInput::make('emergency_contact_relationship'),
                TextInput::make('emergency_contact_2'),
                TextInput::make('emergency_phone_2')
                    ->tel(),
                TextInput::make('emergency_contact_2_relationship'),
                TextInput::make('emergency_phone')
                    ->tel(),
                Select::make('branch_id')
                    ->relationship('branch', 'name'),
                Select::make('department_id')
                    ->relationship('department', 'name'),
                Select::make('position_id')
                    ->relationship('position', 'name'),
                Select::make('supervisor_id')
                    ->relationship('supervisor', 'name'),
                Toggle::make('is_active')
                    ->required(),
                DateTimePicker::make('last_login_at'),
                DateTimePicker::make('password_changed_at'),
                Toggle::make('force_password_change')
                    ->required(),
                DateTimePicker::make('account_locked_until'),
                TextInput::make('failed_login_attempts')
                    ->required()
                    ->numeric()
                    ->default(0),
                Textarea::make('deactivation_reason')
                    ->columnSpanFull(),
                DateTimePicker::make('deactivated_at'),
                TextInput::make('deactivated_by')
                    ->numeric(),
                TextInput::make('settings'),
                TextInput::make('preferred_language')
                    ->required()
                    ->default('es'),
                TextInput::make('timezone')
                    ->required()
                    ->default('America/Guatemala'),
                TextInput::make('notification_preferences'),
                TextInput::make('ui_preferences'),
            ]);
    }
}
