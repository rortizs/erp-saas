<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Hash;

class TenantUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Este seeder debe ejecutarse en contexto de cada tenant
        // Los usuarios se crean según el tenant actual
        
        $tenantId = tenant('id');
        
        switch ($tenantId) {
            case 'empresa-guatemala':
                User::firstOrCreate(
                    ['email' => 'admin@empresaguatemala.com'],
                    [
                        'name' => 'Administrador Guatemala',
                        'password' => Hash::make('password123'),
                        'email_verified_at' => now()
                    ]
                );
                break;
                
            case 'cafeteria-antigua':
                User::firstOrCreate(
                    ['email' => 'carlos@cafeteriaantigua.com'],
                    [
                        'name' => 'Carlos Herrera',
                        'password' => Hash::make('password123'),
                        'email_verified_at' => now()
                    ]
                );
                break;
                
            case 'ferretero-mixco':
                User::firstOrCreate(
                    ['email' => 'jose@ferreteriamartillo.com'],
                    [
                        'name' => 'José Martillo',
                        'password' => Hash::make('password123'),
                        'email_verified_at' => now()
                    ]
                );
                break;
        }
    }
}
