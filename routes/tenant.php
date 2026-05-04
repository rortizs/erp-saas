<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use App\Http\Controllers\Tenant\AuthController;
use App\Http\Controllers\Tenant\PosController;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
*/

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    \App\Http\Middleware\SetTenantAuthGuard::class,
])->group(function () {
    
// Rutas de autenticación web (con CSRF)
    Route::prefix('auth')->name('auth.')->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });
    
    // Rutas de API (sin CSRF)
    Route::prefix('api/auth')->name('api.auth.')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
        Route::post('/register', [AuthController::class, 'register'])->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:tenant_sanctum')->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
        Route::get('/me', [AuthController::class, 'me'])->middleware('auth:tenant_sanctum');
        Route::post('/change-password', [AuthController::class, 'changePassword'])->middleware('auth:tenant_sanctum')->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
    });
    
    // Dashboard principal del tenant
    Route::get('/', function () {
        return response()->json([
            'message' => 'ERP Multi-Tenant - Dashboard',
            'tenant_id' => tenant('id'),
            'tenant_data' => tenant(),
            'modules' => [
                'pos' => '/pos',
                'accounting' => '/accounting',
                'inventory' => '/inventory'
            ]
        ]);
    })->name('tenant.dashboard');
    
    // Rutas protegidas por autenticación
    Route::middleware('auth:tenant_sanctum')->group(function () {
        
        // Rutas del módulo POS
        Route::prefix('pos')->name('pos.')->group(function () {
            Route::get('/products',              [PosController::class, 'products'])->name('products');
            Route::get('/customers',             [PosController::class, 'customers'])->name('customers');
            Route::get('/sales',                 [PosController::class, 'sales'])->name('sales');
            Route::post('/sales',                [PosController::class, 'store'])->name('store');
            Route::get('/sales/{id}',            [PosController::class, 'show'])->name('show');
            Route::post('/sales/{id}/cancel',    [PosController::class, 'cancel'])->name('cancel');
            Route::get('/statistics',            [PosController::class, 'statistics'])->name('statistics');
        });
    
    // Rutas del módulo de contabilidad
    Route::prefix('accounting')->name('accounting.')->group(function () {
        Route::get('/chart-accounts', function () {
            return response()->json([
                'module' => 'Chart of Accounts',
                'tenant' => tenant('id')
            ]);
        })->name('chart-accounts');
        
        Route::get('/journal-entries', function () {
            return response()->json([
                'module' => 'Journal Entries',
                'tenant' => tenant('id')
            ]);
        })->name('journal-entries');
    });
    
    // API info del tenant
    Route::get('/api/tenant-info', function () {
        return response()->json([
            'tenant_id' => tenant('id'),
            'tenant_data' => tenant(),
            'database' => tenant()->database ?? null,
            'connection' => app('db')->connection()->getName()
            ]);
        });
        
    }); // Fin rutas protegidas
    
    // ===== RUTAS CON MIDDLEWARE DE ROLES Y PERMISOS =====
    
    // Rutas que requieren rol específico
    Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:,admin'])->group(function () {
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('/dashboard', function () {
                return response()->json([
                    'message' => 'Panel de administración',
                    'user' => auth('tenant_sanctum')->user()->only(['id', 'name', 'email']),
                    'roles' => auth('tenant_sanctum')->user()->getRoleNames(),
                    'tenant' => tenant('id'),
                ]);
            })->name('dashboard');
            
            Route::get('/users', function () {
                return response()->json([
                    'message' => 'Gestión de usuarios (Solo admins)',
                    'users' => \App\Models\Tenant\User::with('roles')->get(),
                    'tenant' => tenant('id'),
                ]);
            })->name('users');
        });
    });
    
    // Rutas que requieren permisos específicos
    Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:manage-inventory'])->group(function () {
        Route::prefix('inventory')->name('inventory.')->group(function () {
            Route::get('/', function () {
                return response()->json([
                    'message' => 'Inventario (Requiere permiso manage-inventory)',
                    'user_permissions' => auth('tenant_sanctum')->user()->getAllPermissions()->pluck('name'),
                    'tenant' => tenant('id'),
                ]);
            })->name('index');
            
            Route::post('/products', function () {
                return response()->json([
                    'message' => 'Crear producto (Requiere permiso manage-inventory)',
                    'tenant' => tenant('id'),
                ]);
            })->name('products.store');
        });
    });
    
    // Rutas con múltiples roles (OR logic)
    Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:,admin|manager|supervisor'])->group(function () {
        Route::get('/reports', function () {
            return response()->json([
                'message' => 'Reportes (Para admin, manager o supervisor)',
                'user' => auth('tenant_sanctum')->user()->only(['name', 'email']),
                'roles' => auth('tenant_sanctum')->user()->getRoleNames(),
                'tenant' => tenant('id'),
            ]);
        })->name('reports.index');
    });
    
    // Rutas con múltiples permisos (AND logic)
    Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:view-reports&generate-reports'])->group(function () {
        Route::get('/financial-reports', function () {
            return response()->json([
                'message' => 'Reportes financieros (Requiere view-reports Y generate-reports)',
                'user_permissions' => auth('tenant_sanctum')->user()->getAllPermissions()->pluck('name'),
                'tenant' => tenant('id'),
            ]);
        })->name('financial-reports');
    });
    
    // Rutas con roles Y permisos combinados
    Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:manage-sales,admin|manager'])->group(function () {
        Route::prefix('sales-management')->name('sales.management.')->group(function () {
            Route::get('/', function () {
                return response()->json([
                    'message' => 'Gestión de ventas (Requiere manage-sales Y ser admin o manager)',
                    'user' => auth('tenant_sanctum')->user()->only(['name', 'email']),
                    'roles' => auth('tenant_sanctum')->user()->getRoleNames(),
                    'permissions' => auth('tenant_sanctum')->user()->getAllPermissions()->pluck('name'),
                    'tenant' => tenant('id'),
                ]);
            })->name('index');
            
            Route::delete('/sales/{sale}', function ($sale) {
                return response()->json([
                    'message' => "Venta {$sale} eliminada (Requiere manage-sales Y ser admin o manager)",
                    'tenant' => tenant('id'),
                ]);
            })->name('delete');
        });
    });
    
    // Rutas con opciones adicionales del middleware
    Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:view-sensitive-data,admin,bypass_cache=true'])->group(function () {
        Route::get('/sensitive-data', function () {
            return response()->json([
                'message' => 'Datos sensibles (Con bypass de cache)',
                'user' => auth('tenant_sanctum')->user()->only(['name', 'email']),
                'cache_bypassed' => true,
                'tenant' => tenant('id'),
            ]);
        })->name('sensitive-data');
    });
    
    // Ruta de prueba para verificar acceso denegado
    Route::middleware(['auth:tenant_sanctum', 'tenant.permissions:,super-admin'])->group(function () {
        Route::get('/super-admin-only', function () {
            return response()->json([
                'message' => 'Área exclusiva de super administradores',
                'user' => auth('tenant_sanctum')->user()->only(['name', 'email']),
                'tenant' => tenant('id'),
            ]);
        })->name('super-admin-only');
    });
    
    // ===== API DE GESTIÓN DE ROLES Y PERMISOS =====
    Route::prefix('api')->group(function () {
        require __DIR__.'/api_roles_permissions.php';
    });
    
    // ===== API DE GESTIÓN DE USUARIOS, DEPARTAMENTOS Y POSICIONES =====
    require __DIR__.'/api_users_management.php';
    
    // ===== API DE PLAN DE CUENTAS CONTABLES =====
    Route::prefix('api/v1')->name('api.v1.')->group(function () {

        // Chart Accounts API
        Route::apiResource('chart-accounts', \App\Http\Controllers\Api\V1\Tenant\ChartAccountController::class)
            ->parameters(['chart-accounts' => 'chartAccount']);

        // Rutas adicionales para ChartAccount
        Route::prefix('chart-accounts')->name('chart-accounts.')->group(function () {
            Route::get('/tree', [\App\Http\Controllers\Api\V1\Tenant\ChartAccountController::class, 'tree'])
                ->name('tree');
            Route::get('/{chartAccount}/hierarchy', [\App\Http\Controllers\Api\V1\Tenant\ChartAccountController::class, 'hierarchy'])
                ->name('hierarchy');
        });

        // ===== FACTURAS / INVOICES =====
        Route::prefix('invoices')->name('invoices.')->group(function () {
            Route::get('/',          [\App\Http\Controllers\Tenant\InvoiceController::class, 'index'])->name('index');
            Route::post('/',         [\App\Http\Controllers\Tenant\InvoiceController::class, 'store'])->name('store');
            Route::get('/statistics',[\App\Http\Controllers\Tenant\InvoiceController::class, 'statistics'])->name('statistics');
            Route::get('/{invoice}', [\App\Http\Controllers\Tenant\InvoiceController::class, 'show'])->name('show');
            Route::put('/{invoice}', [\App\Http\Controllers\Tenant\InvoiceController::class, 'update'])->name('update');

            // Acciones de estado
            Route::post('/{invoice}/send',        [\App\Http\Controllers\Tenant\InvoiceController::class, 'send'])->name('send');
            Route::post('/{invoice}/payment',     [\App\Http\Controllers\Tenant\InvoiceController::class, 'addPayment'])->name('payment');
            Route::post('/{invoice}/cancel',      [\App\Http\Controllers\Tenant\InvoiceController::class, 'cancel'])->name('cancel');
            Route::post('/{invoice}/void',        [\App\Http\Controllers\Tenant\InvoiceController::class, 'void'])->name('void');
        });

    });

});
