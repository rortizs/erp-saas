<?php

namespace App\Filament\Resources\Tenant\Departments\Pages;

use App\Filament\Resources\Tenant\Departments\DepartmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDepartment extends CreateRecord
{
    protected static string $resource = DepartmentResource::class;
}
