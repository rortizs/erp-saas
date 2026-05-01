<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Stancl\Tenancy\Database\Models\Tenant;
use Stancl\Tenancy\Database\Models\Domain;

class TenantSeeder extends Seeder
{
    /**
     * Run the database seeder.
     */
    public function run(): void
    {
        // Crear tenant de ejemplo: Empresa Guatemala
        $tenant1 = Tenant::create([
            'id' => 'empresa-guatemala',
            'data' => [
                'company_name' => 'Empresa Guatemala S.A.',
                'nit' => '87654321-0',
                'address' => 'Zona 9, Ciudad de Guatemala',
                'phone' => '+502 2111-2222',
                'email' => 'admin@empresaguatemala.com',
                'plan' => 'premium',
                'settings' => [
                    'currency' => 'GTQ',
                    'timezone' => 'America/Guatemala',
                    'modules' => ['pos', 'accounting', 'inventory']
                ]
            ]
        ]);
        
        Domain::create([
            'domain' => 'guatemala.localhost',
            'tenant_id' => $tenant1->id
        ]);
        
        // Crear tenant de ejemplo: Cafetería Antigua
        $tenant2 = Tenant::create([
            'id' => 'cafeteria-antigua',
            'data' => [
                'company_name' => 'Cafetería La Antigua',
                'nit' => '11111111-1',
                'address' => 'Antigua Guatemala, Sacatepéquez',
                'phone' => '+502 2333-4444',
                'email' => 'info@cafeteriaantigua.com',
                'plan' => 'basic',
                'settings' => [
                    'currency' => 'GTQ',
                    'timezone' => 'America/Guatemala',
                    'modules' => ['pos', 'inventory']
                ]
            ]
        ]);
        
        Domain::create([
            'domain' => 'antigua.localhost',
            'tenant_id' => $tenant2->id
        ]);
        
        // Crear tenant de ejemplo: Ferretero Mixco
        $tenant3 = Tenant::create([
            'id' => 'ferretero-mixco',
            'data' => [
                'company_name' => 'Ferretería El Martillo',
                'nit' => '22222222-2',
                'address' => 'Mixco, Guatemala',
                'phone' => '+502 2555-6666',
                'email' => 'ventas@ferreteriamartillo.com',
                'plan' => 'standard',
                'settings' => [
                    'currency' => 'GTQ',
                    'timezone' => 'America/Guatemala',
                    'modules' => ['pos', 'accounting', 'inventory']
                ]
            ]
        ]);
        
        Domain::create([
            'domain' => 'mixco.localhost',
            'tenant_id' => $tenant3->id
        ]);
        
        $this->command->info('✅ Tenants guatemaltecos creados:');
        $this->command->info('   - guatemala.localhost (Empresa Guatemala S.A.)');
        $this->command->info('   - antigua.localhost (Cafetería La Antigua)');
        $this->command->info('   - mixco.localhost (Ferretería El Martillo)');
    }
}
