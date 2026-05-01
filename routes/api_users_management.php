<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\Tenant\DepartmentController;
use App\Http\Controllers\API\Tenant\PositionController;
use App\Http\Controllers\API\Tenant\UserController;

/*
|--------------------------------------------------------------------------
| User Management API Routes
|--------------------------------------------------------------------------
|
| Rutas para gestión de usuarios, departamentos y posiciones
| Requiere autenticación tenant_sanctum y permisos específicos
|
*/

Route::middleware(['auth:tenant_sanctum'])->prefix('api')->group(function () {
    
    // === DEPARTAMENTOS ===
    Route::apiResource('departments', DepartmentController::class);
    
    // === POSICIONES ===
    Route::apiResource('positions', PositionController::class);
    
    // === USUARIOS ===
    Route::apiResource('users', UserController::class);
    
    // Rutas adicionales para gestión de usuarios
    Route::prefix('users/{user}')->group(function () {
        // Gestión de estado de cuenta
        Route::post('lock', [UserController::class, 'lockAccount']);
        Route::post('unlock', [UserController::class, 'unlockAccount']);
        Route::post('deactivate', [UserController::class, 'deactivate']);
        Route::post('reactivate', [UserController::class, 'reactivate']);
        Route::post('force-password-change', [UserController::class, 'forcePasswordChange']);
        
        // Gestión de supervisión
        Route::get('subordinates', [UserController::class, 'getSubordinates']);
        Route::get('supervision-hierarchy', [UserController::class, 'getSupervisionHierarchy']);
        
        // Avatar y archivos
        Route::post('avatar', [UserController::class, 'uploadAvatar']);
        Route::delete('avatar', [UserController::class, 'deleteAvatar']);
        
        // Exportar información
        Route::get('export', [UserController::class, 'exportUserData']);
    });
    
    // Operaciones masivas
    Route::prefix('users')->group(function () {
        Route::post('bulk-activate', [UserController::class, 'bulkActivate']);
        Route::post('bulk-deactivate', [UserController::class, 'bulkDeactivate']);
        Route::post('bulk-assign-roles', [UserController::class, 'bulkAssignRoles']);
        Route::post('bulk-remove-roles', [UserController::class, 'bulkRemoveRoles']);
        Route::post('bulk-change-department', [UserController::class, 'bulkChangeDepartment']);
        Route::post('bulk-change-supervisor', [UserController::class, 'bulkChangeSupervisor']);
    });
    
    // === REPORTES Y ESTADÍSTICAS ===
    Route::prefix('reports')->group(function () {
        // Reportes de departamentos
        Route::get('departments/summary', [DepartmentController::class, 'getDepartmentsSummary']);
        Route::get('departments/{department}/org-chart', [DepartmentController::class, 'getOrgChart']);
        Route::get('departments/{department}/budget-usage', [DepartmentController::class, 'getBudgetUsage']);
        
        // Reportes de posiciones
        Route::get('positions/summary', [PositionController::class, 'getPositionsSummary']);
        Route::get('positions/vacancies', [PositionController::class, 'getVacancies']);
        Route::get('positions/salary-ranges', [PositionController::class, 'getSalaryRanges']);
        
        // Reportes de usuarios
        Route::get('users/dashboard', [UserController::class, 'getDashboardStats']);
        Route::get('users/employment-stats', [UserController::class, 'getEmploymentStats']);
        Route::get('users/turnover', [UserController::class, 'getTurnoverStats']);
        Route::get('users/upcoming-contracts', [UserController::class, 'getUpcomingContractExpirations']);
        Route::get('users/probation-ending', [UserController::class, 'getProbationEnding']);
        Route::get('users/birthdays', [UserController::class, 'getUpcomingBirthdays']);
        Route::get('users/work-anniversaries', [UserController::class, 'getWorkAnniversaries']);
    });
    
    // === UTILIDADES ===
    Route::prefix('utils')->group(function () {
        // Opciones para formularios
        Route::get('departments/options', function () {
            return response()->json([
                'success' => true,
                'data' => \App\Models\Tenant\Department::active()
                    ->select('id', 'name', 'code', 'parent_id')
                    ->orderBy('name')
                    ->get(),
                'tenant_id' => tenant('id'),
            ]);
        });
        
        Route::get('positions/options', function () {
            return response()->json([
                'success' => true,
                'data' => \App\Models\Tenant\Position::active()
                    ->with('department:id,name,code')
                    ->select('id', 'name', 'code', 'department_id', 'level')
                    ->orderBy('name')
                    ->get(),
                'tenant_id' => tenant('id'),
            ]);
        });
        
        Route::get('users/supervisors', function () {
            return response()->json([
                'success' => true,
                'data' => \App\Models\Tenant\User::active()
                    ->whereHas('roles', function ($query) {
                        $query->whereIn('name', ['supervisor', 'manager', 'director', 'admin']);
                    })
                    ->select('id', 'name', 'email', 'employee_code', 'department_id', 'position_id')
                    ->with('department:id,name', 'position:id,name')
                    ->orderBy('name')
                    ->get(),
                'tenant_id' => tenant('id'),
            ]);
        });
        
        // Constantes y opciones
        Route::get('employment-types', function () {
            return response()->json([
                'success' => true,
                'data' => [
                    ['value' => 'full_time', 'label' => 'Tiempo Completo'],
                    ['value' => 'part_time', 'label' => 'Tiempo Parcial'],
                    ['value' => 'contract', 'label' => 'Contrato'],
                    ['value' => 'intern', 'label' => 'Practicante'],
                    ['value' => 'consultant', 'label' => 'Consultor'],
                ],
                'tenant_id' => tenant('id'),
            ]);
        });
        
        Route::get('work-schedules', function () {
            return response()->json([
                'success' => true,
                'data' => [
                    ['value' => 'standard', 'label' => 'Estándar'],
                    ['value' => 'flexible', 'label' => 'Flexible'],
                    ['value' => 'remote', 'label' => 'Remoto'],
                    ['value' => 'hybrid', 'label' => 'Híbrido'],
                    ['value' => 'shift', 'label' => 'Por Turnos'],
                ],
                'tenant_id' => tenant('id'),
            ]);
        });
        
        Route::get('position-levels', function () {
            return response()->json([
                'success' => true,
                'data' => \App\Models\Tenant\Position::LEVELS,
                'tenant_id' => tenant('id'),
            ]);
        });
        
        Route::get('gender-options', function () {
            return response()->json([
                'success' => true,
                'data' => [
                    ['value' => 'M', 'label' => 'Masculino'],
                    ['value' => 'F', 'label' => 'Femenino'],
                    ['value' => 'Other', 'label' => 'Otro'],
                ],
                'tenant_id' => tenant('id'),
            ]);
        });
    });
});