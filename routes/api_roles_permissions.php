<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\RoleController;
use App\Http\Controllers\API\PermissionController;
use App\Http\Controllers\API\UserRoleController;

/*
|--------------------------------------------------------------------------
| API Routes - Gestión de Roles y Permisos
|--------------------------------------------------------------------------
|
| Rutas para la gestión completa de roles, permisos y asignaciones de usuarios
| Todas las rutas requieren autenticación y permisos específicos
|
*/

// Grupo de rutas para gestión de roles y permisos con middleware tenant
Route::middleware(['tenant.auth'])->group(function () {
    
    // === GESTIÓN DE ROLES ===
    Route::prefix('roles')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('api.roles.index');
        Route::post('/', [RoleController::class, 'store'])->name('api.roles.store');
        Route::get('/{role}', [RoleController::class, 'show'])->name('api.roles.show');
        Route::put('/{role}', [RoleController::class, 'update'])->name('api.roles.update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->name('api.roles.destroy');
        
        // Gestión de permisos por rol
        Route::post('/{role}/permissions/assign', [RoleController::class, 'assignPermissions'])
            ->name('api.roles.assign-permissions');
        Route::post('/{role}/permissions/revoke', [RoleController::class, 'revokePermissions'])
            ->name('api.roles.revoke-permissions');
    });
    
    // === GESTIÓN DE PERMISOS ===
    Route::prefix('permissions')->group(function () {
        Route::get('/', [PermissionController::class, 'index'])->name('api.permissions.index');
        Route::post('/', [PermissionController::class, 'store'])->name('api.permissions.store');
        Route::get('/categories', [PermissionController::class, 'categories'])->name('api.permissions.categories');
        Route::get('/{permission}', [PermissionController::class, 'show'])->name('api.permissions.show');
        Route::put('/{permission}', [PermissionController::class, 'update'])->name('api.permissions.update');
        Route::delete('/{permission}', [PermissionController::class, 'destroy'])->name('api.permissions.destroy');
    });
    
    // === GESTIÓN DE ASIGNACIÓN USUARIO-ROL ===
    Route::prefix('user-roles')->group(function () {
        // Listar usuarios con roles
        Route::get('/', [UserRoleController::class, 'index'])->name('api.user-roles.index');
        
        // Asignar rol a usuario
        Route::post('/', [UserRoleController::class, 'store'])->name('api.user-roles.store');
        
        // Ver roles y permisos de un usuario específico
        Route::get('/{user}', [UserRoleController::class, 'show'])->name('api.user-roles.show');
        
        // Actualizar roles de un usuario (reemplazar todos)
        Route::put('/{user}', [UserRoleController::class, 'update'])->name('api.user-roles.update');
        
        // Revocar rol(es) de un usuario
        Route::delete('/{user}', [UserRoleController::class, 'destroy'])->name('api.user-roles.destroy');
        Route::delete('/{user}/roles/{role}', [UserRoleController::class, 'destroy'])->name('api.user-roles.destroy-role');
        
        // Gestión de permisos directos para usuarios
        Route::post('/{user}/permissions', [UserRoleController::class, 'assignPermission'])
            ->name('api.user-roles.assign-permission');
        Route::delete('/{user}/permissions', [UserRoleController::class, 'revokePermission'])
            ->name('api.user-roles.revoke-permission');
    });
    
});

/*
|--------------------------------------------------------------------------
| Documentación de endpoints
|--------------------------------------------------------------------------
|
| === ROLES ===
| GET    /api/roles                          - Listar roles (filtros: search, guard_name, per_page)
| POST   /api/roles                          - Crear rol
| GET    /api/roles/{id}                     - Ver rol específico
| PUT    /api/roles/{id}                     - Actualizar rol
| DELETE /api/roles/{id}                     - Eliminar rol
| POST   /api/roles/{id}/permissions/assign  - Asignar permisos a rol
| POST   /api/roles/{id}/permissions/revoke  - Revocar permisos de rol
|
| === PERMISOS ===
| GET    /api/permissions                    - Listar permisos (filtros: search, guard_name, category, per_page)
| POST   /api/permissions                    - Crear permiso
| GET    /api/permissions/categories         - Listar permisos agrupados por categoría
| GET    /api/permissions/{id}               - Ver permiso específico
| PUT    /api/permissions/{id}               - Actualizar permiso
| DELETE /api/permissions/{id}               - Eliminar permiso
|
| === USUARIO-ROLES ===
| GET    /api/user-roles                     - Listar usuarios con roles (filtros: search, role, status, per_page)
| POST   /api/user-roles                     - Asignar rol a usuario (user_id, role_id)
| GET    /api/user-roles/{user_id}           - Ver roles y permisos de usuario
| PUT    /api/user-roles/{user_id}           - Actualizar roles de usuario (roles[])
| DELETE /api/user-roles/{user_id}           - Revocar todos los roles del usuario
| DELETE /api/user-roles/{user_id}/roles/{role_id} - Revocar rol específico
| POST   /api/user-roles/{user_id}/permissions     - Asignar permiso directo (permission_id)
| DELETE /api/user-roles/{user_id}/permissions     - Revocar permiso directo (permission_id)
|
| === EJEMPLOS DE PAYLOAD ===
|
| Crear rol:
| {
|   "name": "manager",
|   "description": "Manager role",
|   "guard_name": "tenant_sanctum",
|   "permissions": [1, 2, 3]
| }
|
| Crear permiso:
| {
|   "name": "create-products",
|   "description": "Create products",
|   "category": "products",
|   "guard_name": "tenant_sanctum",
|   "roles": [1, 2]
| }
|
| Asignar rol:
| {
|   "user_id": 1,
|   "role_id": 2
| }
|
| Actualizar roles usuario:
| {
|   "roles": [1, 2, 3]
| }
|
| Asignar permisos a rol:
| {
|   "permissions": [1, 2, 3, 4]
| }
|
*/