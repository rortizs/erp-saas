<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Company;
use App\Models\Branch;
use Illuminate\Support\Facades\DB;

class CompanySeeder extends Seeder
{
    /**
     * Run the database seeder.
     */
    public function run(): void
    {
        // Crear empresa de ejemplo guatemalteca
        $company = Company::create([
            'name' => 'Empresa Demo ERP',
            'business_name' => 'EMPRESA DEMO ERP, SOCIEDAD ANÓNIMA',
            'tax_id' => '12345678-9', // NIT Guatemala
            'address' => 'Zona 10, Ciudad de Guatemala, Guatemala',
            'phone' => '+502 2234-5678',
            'email' => 'info@empresademo.com.gt',
            'website' => 'https://empresademo.com.gt',
            'currency_code' => 'GTQ',
            'timezone' => 'America/Guatemala',
            'settings' => [
                'fiscal_year_start' => '01-01',
                'decimal_places' => 2,
                'tax_rate' => 12.00, // IVA Guatemala
                'company_type' => 'SA', // Sociedad Anónima
                'accounting_method' => 'accrual'
            ],
            'is_active' => true,
        ]);

        // Crear sucursal principal
        Branch::create([
            'company_id' => $company->id,
            'name' => 'Sucursal Central',
            'code' => 'CENTRAL-001',
            'address' => 'Zona 10, Ciudad de Guatemala, Guatemala',
            'phone' => '+502 2234-5678',
            'email' => 'central@empresademo.com.gt',
            'manager_name' => 'Juan Pérez',
            'latitude' => 14.634915, // Guatemala City
            'longitude' => -90.506882,
            'is_active' => true,
            'is_main' => true,
            'settings' => [
                'pos_enabled' => true,
                'inventory_enabled' => true,
                'accounting_enabled' => true
            ]
        ]);

        // Crear sucursal secundaria
        Branch::create([
            'company_id' => $company->id,
            'name' => 'Sucursal Mixco',
            'code' => 'MIXCO-002',
            'address' => 'Mixco, Guatemala',
            'phone' => '+502 2345-6789',
            'email' => 'mixco@empresademo.com.gt',
            'manager_name' => 'María González',
            'is_active' => true,
            'is_main' => false,
            'settings' => [
                'pos_enabled' => true,
                'inventory_enabled' => true,
                'accounting_enabled' => false
            ]
        ]);

        $this->command->info('Empresas y sucursales guatemaltecas creadas exitosamente');
    }
}
