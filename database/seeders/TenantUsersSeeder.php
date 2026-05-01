<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Hash;
// use Spatie\Permission\Models\Role;
// use Spatie\Permission\Models\Permission;

class TenantUsersSeeder extends Seeder
{
    /**
     * Run the database seeder.
     */
    public function run(): void
    {
        // Crear usuarios según el tenant (sin roles por ahora)
        $tenantId = tenant('id');
        
        switch ($tenantId) {
            case 'empresa-guatemala':
                $this->createUsersForEmpresaGuatemala();
                break;
            case 'cafeteria-antigua':
                $this->createUsersForCafeteriaAntigua();
                break;
            case 'ferretero-mixco':
                $this->createUsersForFerreteroMixco();
                break;
        }
        
        $this->command->info("✅ Usuarios creados para tenant: {$tenantId}");
        $this->command->info("   Contraseña por defecto: password123");
    }
    
    private function createUsersForEmpresaGuatemala()
    {
        User::firstOrCreate(
            ['email' => 'admin@empresaguatemala.com'],
            [
                'name' => 'Administrador Guatemala',
                'password' => Hash::make('password123'),
                'phone' => '+502 2111-2222',
                'position' => 'Administrador General',
                'employee_code' => 'EMP-GT-001',
                'branch_id' => 1,
                'is_active' => true,
            ]
        );
        
        User::firstOrCreate(
            ['email' => 'maria@empresaguatemala.com'],
            [
                'name' => 'María González',
                'password' => Hash::make('password123'),
                'phone' => '+502 3111-2222',
                'position' => 'Cajera',
                'employee_code' => 'EMP-GT-002',
                'branch_id' => 1,
                'is_active' => true,
            ]
        );
    }
    
    private function createUsersForCafeteriaAntigua()
    {
        User::firstOrCreate(
            ['email' => 'carlos@cafeteriaantigua.com'],
            [
                'name' => 'Carlos Méndez',
                'password' => Hash::make('password123'),
                'phone' => '+502 2333-4444',
                'position' => 'Dueño',
                'employee_code' => 'CAF-ANT-001',
                'branch_id' => 1,
                'is_active' => true,
            ]
        );
        
        User::firstOrCreate(
            ['email' => 'ana@cafeteriaantigua.com'],
            [
                'name' => 'Ana Morales',
                'password' => Hash::make('password123'),
                'phone' => '+502 4333-4444',
                'position' => 'Barista',
                'employee_code' => 'CAF-ANT-002',
                'branch_id' => 1,
                'is_active' => true,
            ]
        );
    }
    
    private function createUsersForFerreteroMixco()
    {
        User::firstOrCreate(
            ['email' => 'jose@ferreteriamartillo.com'],
            [
                'name' => 'José Ramírez',
                'password' => Hash::make('password123'),
                'phone' => '+502 2555-6666',
                'position' => 'Gerente General',
                'employee_code' => 'FER-MX-001',
                'branch_id' => 1,
                'is_active' => true,
            ]
        );
        
        User::firstOrCreate(
            ['email' => 'pedro@ferreteriamartillo.com'],
            [
                'name' => 'Pedro López',
                'password' => Hash::make('password123'),
                'phone' => '+502 3555-6666',
                'position' => 'Vendedor',
                'employee_code' => 'FER-MX-002',
                'branch_id' => 1,
                'is_active' => true,
            ]
        );
    }
}
