<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\User;
use Illuminate\Support\Str;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Define all permissions organized by module
        $permissions = [
            // Dashboard
            'dashboard' => [
                'dashboard.view' => 'Ver dashboard principal',
                'dashboard.analytics' => 'Ver analytics y métricas',
                'dashboard.export' => 'Exportar datos del dashboard',
            ],

            // Gestión de Usuarios
            'users' => [
                'user.view' => 'Ver usuarios',
                'user.create' => 'Crear usuarios',
                'user.edit' => 'Editar usuarios',
                'user.delete' => 'Eliminar usuarios',
                'user.manage_roles' => 'Gestionar roles de usuario',
                'user.reset_password' => 'Resetear contraseñas',
                'user.impersonate' => 'Suplantar usuarios',
            ],

            // Clientes
            'customers' => [
                'customer.view' => 'Ver clientes',
                'customer.create' => 'Crear clientes',
                'customer.edit' => 'Editar clientes',
                'customer.delete' => 'Eliminar clientes',
                'customer.manage_credit' => 'Gestionar crédito de clientes',
                'customer.view_financial' => 'Ver información financiera de clientes',
                'customer.export' => 'Exportar datos de clientes',
                'customer.import' => 'Importar datos de clientes',
            ],

            // Proveedores
            'suppliers' => [
                'supplier.view' => 'Ver proveedores',
                'supplier.create' => 'Crear proveedores',
                'supplier.edit' => 'Editar proveedores',
                'supplier.delete' => 'Eliminar proveedores',
                'supplier.manage_rating' => 'Gestionar calificación de proveedores',
                'supplier.view_financial' => 'Ver información financiera de proveedores',
                'supplier.export' => 'Exportar datos de proveedores',
                'supplier.import' => 'Importar datos de proveedores',
            ],

            // Productos
            'products' => [
                'product.view' => 'Ver productos',
                'product.create' => 'Crear productos',
                'product.edit' => 'Editar productos',
                'product.delete' => 'Eliminar productos',
                'product.manage_inventory' => 'Gestionar inventario de productos',
                'product.view_costs' => 'Ver costos de productos',
                'product.edit_prices' => 'Editar precios de productos',
                'product.manage_variants' => 'Gestionar variantes de productos',
                'product.export' => 'Exportar datos de productos',
                'product.import' => 'Importar datos de productos',
            ],

            // Categorías
            'categories' => [
                'category.view' => 'Ver categorías',
                'category.create' => 'Crear categorías',
                'category.edit' => 'Editar categorías',
                'category.delete' => 'Eliminar categorías',
                'category.reorder' => 'Reordenar categorías',
            ],

            // Inventario
            'inventory' => [
                'inventory.view' => 'Ver movimientos de inventario',
                'inventory.manage' => 'Gestionar movimientos de inventario',
                'inventory.approve' => 'Aprobar movimientos de inventario',
                'inventory.reports' => 'Ver reportes de inventario',
                'inventory.adjust' => 'Hacer ajustes de inventario',
                'inventory.transfer' => 'Transferir inventario entre ubicaciones',
                'inventory.export' => 'Exportar datos de inventario',
            ],

            // Compras
            'purchases' => [
                'purchase.view' => 'Ver órdenes de compra',
                'purchase.create' => 'Crear órdenes de compra',
                'purchase.edit' => 'Editar órdenes de compra',
                'purchase.delete' => 'Eliminar órdenes de compra',
                'purchase.approve' => 'Aprobar órdenes de compra',
                'purchase.receive' => 'Recibir mercancía',
                'purchase.reports' => 'Ver reportes de compras',
                'purchase.export' => 'Exportar datos de compras',
            ],

            // Ventas
            'sales' => [
                'sale.view' => 'Ver ventas',
                'sale.create' => 'Crear ventas',
                'sale.edit' => 'Editar ventas',
                'sale.delete' => 'Eliminar ventas',
                'sale.discount' => 'Aplicar descuentos',
                'sale.refund' => 'Procesar devoluciones',
                'sale.reports' => 'Ver reportes de ventas',
                'sale.export' => 'Exportar datos de ventas',
            ],

            // Facturación
            'invoices' => [
                'invoice.view' => 'Ver facturas',
                'invoice.create' => 'Crear facturas',
                'invoice.edit' => 'Editar facturas',
                'invoice.delete' => 'Eliminar facturas',
                'invoice.cancel' => 'Cancelar facturas',
                'invoice.send' => 'Enviar facturas',
                'invoice.print' => 'Imprimir facturas',
                'invoice.reports' => 'Ver reportes de facturación',
                'invoice.export' => 'Exportar datos de facturas',
            ],

            // Pagos
            'payments' => [
                'payment.view' => 'Ver pagos',
                'payment.create' => 'Registrar pagos',
                'payment.edit' => 'Editar pagos',
                'payment.delete' => 'Eliminar pagos',
                'payment.approve' => 'Aprobar pagos',
                'payment.reconcile' => 'Conciliar pagos',
                'payment.reports' => 'Ver reportes de pagos',
                'payment.export' => 'Exportar datos de pagos',
            ],

            // Reportes
            'reports' => [
                'report.view' => 'Ver reportes',
                'report.financial' => 'Ver reportes financieros',
                'report.inventory' => 'Ver reportes de inventario',
                'report.sales' => 'Ver reportes de ventas',
                'report.purchases' => 'Ver reportes de compras',
                'report.customers' => 'Ver reportes de clientes',
                'report.suppliers' => 'Ver reportes de proveedores',
                'report.export' => 'Exportar reportes',
                'report.schedule' => 'Programar reportes automáticos',
            ],

            // Configuración del Sistema
            'settings' => [
                'setting.view' => 'Ver configuración',
                'setting.edit' => 'Editar configuración',
                'setting.system' => 'Configuración del sistema',
                'setting.company' => 'Configuración de empresa',
                'setting.tax' => 'Configuración de impuestos',
                'setting.email' => 'Configuración de email',
                'setting.backup' => 'Gestionar respaldos',
                'setting.maintenance' => 'Modo mantenimiento',
            ],

            // Auditoría y Logs
            'audit' => [
                'audit.view' => 'Ver logs de auditoría',
                'audit.export' => 'Exportar logs de auditoría',
                'audit.delete' => 'Eliminar logs antiguos',
            ],
        ];

        // Create all permissions
        $this->command->info('Creating permissions...');
        foreach ($permissions as $module => $modulePermissions) {
            foreach ($modulePermissions as $permission => $description) {
                Permission::create([
                    'name' => $permission,
                    'guard_name' => 'web',
                    'module' => $module,
                    'description' => $description,
                ]);
            }
        }

        // Define roles and their permissions
        $roles = [
            'Super Administrador' => [
                'description' => 'Acceso completo al sistema',
                'permissions' => 'all', // All permissions
                'level' => 1,
            ],
            'Administrador' => [
                'description' => 'Administrador del sistema con acceso a la mayoría de funciones',
                'permissions' => [
                    // Dashboard
                    'dashboard.view', 'dashboard.analytics', 'dashboard.export',
                    
                    // Users (limited)
                    'user.view', 'user.create', 'user.edit', 'user.reset_password',
                    
                    // All customer permissions
                    'customer.view', 'customer.create', 'customer.edit', 'customer.delete',
                    'customer.manage_credit', 'customer.view_financial', 'customer.export', 'customer.import',
                    
                    // All supplier permissions
                    'supplier.view', 'supplier.create', 'supplier.edit', 'supplier.delete',
                    'supplier.manage_rating', 'supplier.view_financial', 'supplier.export', 'supplier.import',
                    
                    // All product permissions
                    'product.view', 'product.create', 'product.edit', 'product.delete',
                    'product.manage_inventory', 'product.view_costs', 'product.edit_prices',
                    'product.manage_variants', 'product.export', 'product.import',
                    
                    // All category permissions
                    'category.view', 'category.create', 'category.edit', 'category.delete', 'category.reorder',
                    
                    // All inventory permissions
                    'inventory.view', 'inventory.manage', 'inventory.approve', 'inventory.reports',
                    'inventory.adjust', 'inventory.transfer', 'inventory.export',
                    
                    // All purchase permissions
                    'purchase.view', 'purchase.create', 'purchase.edit', 'purchase.approve',
                    'purchase.receive', 'purchase.reports', 'purchase.export',
                    
                    // All sales permissions
                    'sale.view', 'sale.create', 'sale.edit', 'sale.discount',
                    'sale.refund', 'sale.reports', 'sale.export',
                    
                    // All invoice permissions
                    'invoice.view', 'invoice.create', 'invoice.edit', 'invoice.cancel',
                    'invoice.send', 'invoice.print', 'invoice.reports', 'invoice.export',
                    
                    // All payment permissions
                    'payment.view', 'payment.create', 'payment.edit', 'payment.approve',
                    'payment.reconcile', 'payment.reports', 'payment.export',
                    
                    // All reports
                    'report.view', 'report.financial', 'report.inventory', 'report.sales',
                    'report.purchases', 'report.customers', 'report.suppliers', 'report.export',
                    
                    // Settings (limited)
                    'setting.view', 'setting.edit', 'setting.company', 'setting.tax',
                    
                    // Audit
                    'audit.view', 'audit.export',
                ],
                'level' => 2,
            ],
            'Gerente' => [
                'description' => 'Gerente con acceso a reportes y funciones operativas',
                'permissions' => [
                    // Dashboard
                    'dashboard.view', 'dashboard.analytics',
                    
                    // Customers
                    'customer.view', 'customer.create', 'customer.edit', 'customer.manage_credit',
                    'customer.view_financial', 'customer.export',
                    
                    // Suppliers
                    'supplier.view', 'supplier.create', 'supplier.edit', 'supplier.manage_rating',
                    'supplier.view_financial', 'supplier.export',
                    
                    // Products
                    'product.view', 'product.create', 'product.edit', 'product.manage_inventory',
                    'product.view_costs', 'product.edit_prices', 'product.export',
                    
                    // Categories
                    'category.view', 'category.create', 'category.edit',
                    
                    // Inventory
                    'inventory.view', 'inventory.manage', 'inventory.approve', 'inventory.reports',
                    'inventory.adjust', 'inventory.export',
                    
                    // Purchases
                    'purchase.view', 'purchase.create', 'purchase.edit', 'purchase.approve',
                    'purchase.receive', 'purchase.reports', 'purchase.export',
                    
                    // Sales
                    'sale.view', 'sale.create', 'sale.edit', 'sale.discount',
                    'sale.refund', 'sale.reports', 'sale.export',
                    
                    // Invoices
                    'invoice.view', 'invoice.create', 'invoice.edit', 'invoice.send',
                    'invoice.print', 'invoice.reports', 'invoice.export',
                    
                    // Payments
                    'payment.view', 'payment.create', 'payment.edit', 'payment.approve',
                    'payment.reports', 'payment.export',
                    
                    // Reports
                    'report.view', 'report.financial', 'report.inventory', 'report.sales',
                    'report.purchases', 'report.customers', 'report.suppliers', 'report.export',
                ],
                'level' => 3,
            ],
            'Vendedor' => [
                'description' => 'Personal de ventas con acceso limitado',
                'permissions' => [
                    // Dashboard (basic)
                    'dashboard.view',
                    
                    // Customers
                    'customer.view', 'customer.create', 'customer.edit',
                    
                    // Products (read only + basic management)
                    'product.view', 'product.manage_inventory',
                    
                    // Categories (read only)
                    'category.view',
                    
                    // Inventory (basic)
                    'inventory.view',
                    
                    // Sales
                    'sale.view', 'sale.create', 'sale.edit', 'sale.discount',
                    
                    // Invoices
                    'invoice.view', 'invoice.create', 'invoice.edit', 'invoice.send', 'invoice.print',
                    
                    // Payments (basic)
                    'payment.view', 'payment.create',
                    
                    // Reports (limited)
                    'report.view', 'report.sales', 'report.customers',
                ],
                'level' => 4,
            ],
            'Bodeguero' => [
                'description' => 'Personal de bodega con acceso a inventario y productos',
                'permissions' => [
                    // Dashboard (basic)
                    'dashboard.view',
                    
                    // Products
                    'product.view', 'product.create', 'product.edit', 'product.manage_inventory',
                    
                    // Categories
                    'category.view',
                    
                    // Inventory (full access)
                    'inventory.view', 'inventory.manage', 'inventory.reports',
                    'inventory.adjust', 'inventory.transfer', 'inventory.export',
                    
                    // Purchases (receiving)
                    'purchase.view', 'purchase.receive',
                    
                    // Suppliers (basic)
                    'supplier.view',
                    
                    // Reports (inventory only)
                    'report.view', 'report.inventory', 'report.purchases',
                ],
                'level' => 5,
            ],
            'Contador' => [
                'description' => 'Personal contable con acceso a facturación y finanzas',
                'permissions' => [
                    // Dashboard
                    'dashboard.view', 'dashboard.analytics',
                    
                    // Customers (financial focus)
                    'customer.view', 'customer.manage_credit', 'customer.view_financial',
                    
                    // Suppliers (financial focus)
                    'supplier.view', 'supplier.view_financial',
                    
                    // Products (pricing)
                    'product.view', 'product.view_costs', 'product.edit_prices',
                    
                    // Invoices (full access)
                    'invoice.view', 'invoice.create', 'invoice.edit', 'invoice.cancel',
                    'invoice.send', 'invoice.print', 'invoice.reports', 'invoice.export',
                    
                    // Payments (full access)
                    'payment.view', 'payment.create', 'payment.edit', 'payment.approve',
                    'payment.reconcile', 'payment.reports', 'payment.export',
                    
                    // Reports (financial focus)
                    'report.view', 'report.financial', 'report.sales', 'report.purchases',
                    'report.customers', 'report.suppliers', 'report.export',
                    
                    // Settings (tax)
                    'setting.view', 'setting.tax',
                ],
                'level' => 4,
            ],
            'Empleado' => [
                'description' => 'Usuario básico con acceso mínimo',
                'permissions' => [
                    // Dashboard (basic)
                    'dashboard.view',
                    
                    // Customers (read only)
                    'customer.view',
                    
                    // Products (read only)
                    'product.view',
                    
                    // Categories (read only)
                    'category.view',
                    
                    // Basic reports
                    'report.view',
                ],
                'level' => 6,
            ],
        ];

        // Create roles and assign permissions
        $this->command->info('Creating roles...');
        foreach ($roles as $roleName => $roleData) {
            $role = Role::create([
                'name' => $roleName,
                'guard_name' => 'web',
                'description' => $roleData['description'],
                'level' => $roleData['level'],
            ]);

            if ($roleData['permissions'] === 'all') {
                // Give all permissions
                $role->givePermissionTo(Permission::all());
            } else {
                // Give specific permissions
                $role->givePermissionTo($roleData['permissions']);
            }

            $this->command->info("Created role: {$roleName} with " . count($roleData['permissions'] === 'all' ? Permission::all() : $roleData['permissions']) . " permissions");
        }

        // Create admin user if it doesn't exist
        $adminUser = User::where('email', 'admin@erp-2025.com')->first();
        if (!$adminUser) {
            $adminUser = User::create([
                'uuid' => Str::uuid(),
                'first_name' => 'Administrador',
                'last_name' => 'Sistema',
                'email' => 'admin@erp-2025.com',
                'password' => bcrypt('admin123'),
                'email_verified_at' => now(),
                'employee_id' => 'EMP001',
                'position' => 'Administrador del Sistema',
                'department' => 'TI',
                'status' => 'active',
                'employment_status' => 'active',
                'hire_date' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            
            $adminUser->assignRole('Super Administrador');
            $this->command->info('Created admin user: admin@erp-2025.com / admin123');
        }

        // Create sample users for each role
        $sampleUsers = [
            [
                'first_name' => 'Juan',
                'last_name' => 'Pérez',
                'email' => 'gerente@erp-2025.com',
                'password' => 'gerente123',
                'position' => 'Gerente General',
                'department' => 'Administración',
                'role' => 'Gerente',
            ],
            [
                'first_name' => 'María',
                'last_name' => 'González',
                'email' => 'vendedor@erp-2025.com',
                'password' => 'vendedor123',
                'position' => 'Ejecutivo de Ventas',
                'department' => 'Ventas',
                'role' => 'Vendedor',
            ],
            [
                'first_name' => 'Carlos',
                'last_name' => 'Rodríguez',
                'email' => 'bodeguero@erp-2025.com',
                'password' => 'bodeguero123',
                'position' => 'Encargado de Bodega',
                'department' => 'Logística',
                'role' => 'Bodeguero',
            ],
            [
                'first_name' => 'Ana',
                'last_name' => 'Martínez',
                'email' => 'contador@erp-2025.com',
                'password' => 'contador123',
                'position' => 'Contadora',
                'department' => 'Finanzas',
                'role' => 'Contador',
            ],
        ];

        foreach ($sampleUsers as $index => $userData) {
            $role = $userData['role'];
            unset($userData['role']);

            $user = User::create(array_merge($userData, [
                'uuid' => Str::uuid(),
                'password' => bcrypt($userData['password']),
                'email_verified_at' => now(),
                'employee_id' => 'EMP' . str_pad($index + 2, 3, '0', STR_PAD_LEFT),
                'status' => 'active',
                'employment_status' => 'active',
                'hire_date' => now()->subDays(rand(30, 365)),
                'created_at' => now(),
                'updated_at' => now(),
            ]));

            $user->assignRole($role);
            $this->command->info("Created user: {$userData['email']} / {$userData['password']} with role: {$role}");
        }

        $this->command->info('Roles and permissions seeding completed!');
    }
}