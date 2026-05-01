<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class UserRoleController extends Controller
{
    /**
     * Constructor - aplicar middleware de permisos
     */
    public function __construct()
    {
        $this->middleware(['auth:tenant_sanctum']);
        $this->middleware(['tenant.permissions:manage-user-roles,admin|super-admin'])->except(['index', 'show']);
        $this->middleware(['tenant.permissions:view-user-roles,admin|manager|super-admin'])->only(['index', 'show']);
    }

    /**
     * Listar usuarios con sus roles y permisos
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = User::with(['roles:id,name,description']);
            
            // Filtros
            if ($request->has('search')) {
                $search = $request->get('search');
                $query->where(function($q) use ($search) {
                    $q->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('email', 'LIKE', "%{$search}%");
                });
            }
            
            if ($request->has('role')) {
                $roleName = $request->get('role');
                $query->whereHas('roles', function($q) use ($roleName) {
                    $q->where('name', $roleName);
                });
            }
            
            if ($request->has('status')) {
                $query->where('is_active', $request->get('status') === 'active');
            }
            
            // Paginación
            $perPage = min($request->get('per_page', 15), 100);
            $users = $query->withCount('roles')
                          ->orderBy('name')
                          ->paginate($perPage);
            
            // Transformar datos
            $users->getCollection()->transform(function ($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active ?? true,
                    'roles_count' => $user->roles_count,
                    'roles' => $user->roles->map(function ($role) {
                        return [
                            'id' => $role->id,
                            'name' => $role->name,
                            'description' => $role->description,
                        ];
                    }),
                    'permissions' => $user->getAllPermissions()->map(function ($permission) {
                        return [
                            'id' => $permission->id,
                            'name' => $permission->name,
                            'description' => $permission->description,
                        ];
                    })->unique('id')->values(),
                    'created_at' => $user->created_at?->toISOString(),
                    'updated_at' => $user->updated_at?->toISOString(),
                ];
            });
            
            return response()->json([
                'success' => true,
                'message' => 'Usuarios con roles obtenidos exitosamente',
                'data' => $users,
                'meta' => [
                    'tenant_id' => tenant('id'),
                ],
            ]);
            
        } catch (\Exception $e) {
            Log::error('UserRoleController.index_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener usuarios con roles',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Asignar rol a usuario
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'user_id' => 'required|integer|exists:users,id',
                'role_id' => 'required|integer|exists:roles,id',
            ]);
            
            $user = User::findOrFail($validated['user_id']);
            $role = Role::findOrFail($validated['role_id']);
            
            // Verificar si ya tiene el rol
            if ($user->hasRole($role->name)) {
                return response()->json([
                    'success' => false,
                    'message' => 'El usuario ya tiene asignado este rol',
                ], 409);
            }
            
            DB::beginTransaction();
            
            $user->assignRole($role);
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions', 'users'])->flush();
            
            Log::info('UserRoleController.store_success', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'user_id' => $user->id,
                'role_id' => $role->id,
                'role_name' => $role->name,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Rol asignado exitosamente',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                    'role' => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'description' => $role->description,
                    ],
                    'assigned_at' => now()->toISOString(),
                ],
            ], 201);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('UserRoleController.store_error', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al asignar rol',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Mostrar roles y permisos de un usuario específico
     */
    public function show(string $userId): JsonResponse
    {
        try {
            $user = User::with([
                'roles:id,name,description',
                'roles.permissions:id,name,description'
            ])->findOrFail($userId);
            
            return response()->json([
                'success' => true,
                'message' => 'Usuario con roles obtenido exitosamente',
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active ?? true,
                    'roles' => $user->roles->map(function ($role) {
                        return [
                            'id' => $role->id,
                            'name' => $role->name,
                            'description' => $role->description,
                            'permissions' => $role->permissions->map(fn($p) => [
                                'id' => $p->id,
                                'name' => $p->name,
                                'description' => $p->description,
                            ]),
                        ];
                    }),
                    'all_permissions' => $user->getAllPermissions()->map(function ($permission) {
                        return [
                            'id' => $permission->id,
                            'name' => $permission->name,
                            'description' => $permission->description,
                        ];
                    })->unique('id')->values(),
                    'direct_permissions' => $user->getDirectPermissions()->map(function ($permission) {
                        return [
                            'id' => $permission->id,
                            'name' => $permission->name,
                            'description' => $permission->description,
                        ];
                    }),
                    'created_at' => $user->created_at?->toISOString(),
                    'updated_at' => $user->updated_at?->toISOString(),
                ],
            ]);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Usuario no encontrado',
            ], 404);
            
        } catch (\Exception $e) {
            Log::error('UserRoleController.show_error', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener usuario con roles',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Actualizar roles de un usuario (reemplazar todos)
     */
    public function update(Request $request, string $userId): JsonResponse
    {
        try {
            $user = User::findOrFail($userId);
            
            $validated = $request->validate([
                'roles' => 'required|array',
                'roles.*' => 'integer|exists:roles,id',
            ]);
            
            $roles = Role::whereIn('id', $validated['roles'])->get();
            
            DB::beginTransaction();
            
            // Sincronizar roles (reemplazar todos)
            $user->syncRoles($roles);
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions', 'users'])->flush();
            
            Log::info('UserRoleController.update_success', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'user_id' => $user->id,
                'roles_assigned' => $roles->pluck('name')->toArray(),
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Roles del usuario actualizados exitosamente',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                    'roles' => $user->roles->map(fn($r) => [
                        'id' => $r->id,
                        'name' => $r->name,
                        'description' => $r->description,
                    ]),
                    'updated_at' => now()->toISOString(),
                ],
            ]);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('UserRoleController.update_error', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'request_data' => $request->all(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar roles del usuario',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Remover rol específico de un usuario
     */
    public function destroy(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'user_id' => 'required|integer|exists:users,id',
                'role_id' => 'required|integer|exists:roles,id',
            ]);
            
            $user = User::findOrFail($validated['user_id']);
            $role = Role::findOrFail($validated['role_id']);
            
            // Verificar si tiene el rol
            if (!$user->hasRole($role->name)) {
                return response()->json([
                    'success' => false,
                    'message' => 'El usuario no tiene asignado este rol',
                ], 409);
            }
            
            DB::beginTransaction();
            
            $user->removeRole($role);
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions', 'users'])->flush();
            
            Log::info('UserRoleController.destroy_success', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'user_id' => $user->id,
                'role_id' => $role->id,
                'role_name' => $role->name,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Rol removido exitosamente',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                    'role_removed' => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'description' => $role->description,
                    ],
                    'removed_at' => now()->toISOString(),
                ],
            ]);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('UserRoleController.destroy_error', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al remover rol del usuario',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Asignar permisos directos a un usuario
     */
    public function permissions(Request $request, string $userId): JsonResponse
    {
        try {
            $user = User::findOrFail($userId);
            
            $validated = $request->validate([
                'permissions' => 'required|array',
                'permissions.*' => 'integer|exists:permissions,id',
                'action' => 'required|in:sync,give,revoke',
            ]);
            
            $permissions = Permission::whereIn('id', $validated['permissions'])->get();
            
            DB::beginTransaction();
            
            switch ($validated['action']) {
                case 'sync':
                    $user->syncPermissions($permissions);
                    $message = 'Permisos directos sincronizados exitosamente';
                    break;
                case 'give':
                    $user->givePermissionTo($permissions);
                    $message = 'Permisos directos otorgados exitosamente';
                    break;
                case 'revoke':
                    $user->revokePermissionTo($permissions);
                    $message = 'Permisos directos revocados exitosamente';
                    break;
            }
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions', 'users'])->flush();
            
            Log::info('UserRoleController.permissions_success', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'user_id' => $user->id,
                'action' => $validated['action'],
                'permissions_count' => count($validated['permissions']),
            ]);
            
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                    'direct_permissions' => $user->getDirectPermissions()->map(fn($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'description' => $p->description,
                    ]),
                    'all_permissions' => $user->getAllPermissions()->map(fn($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'description' => $p->description,
                    ])->unique('id')->values(),
                ],
            ]);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('UserRoleController.permissions_error', [
                'tenant_id' => tenant('id'),
                'admin_id' => auth()->id(),
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'request_data' => $request->all(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al gestionar permisos directos del usuario',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Obtener estadísticas de roles y permisos
     */
    public function stats(): JsonResponse
    {
        try {
            $stats = [
                'users_total' => User::count(),
                'users_with_roles' => User::has('roles')->count(),
                'users_without_roles' => User::doesntHave('roles')->count(),
                'roles_total' => Role::count(),
                'permissions_total' => Permission::count(),
                'roles_distribution' => Role::withCount('users')
                    ->orderByDesc('users_count')
                    ->get(['id', 'name', 'users_count'])
                    ->map(fn($role) => [
                        'role_name' => $role->name,
                        'users_count' => $role->users_count,
                    ]),
            ];
            
            return response()->json([
                'success' => true,
                'message' => 'Estadísticas obtenidas exitosamente',
                'data' => $stats,
                'meta' => [
                    'tenant_id' => tenant('id'),
                    'generated_at' => now()->toISOString(),
                ],
            ]);
            
        } catch (\Exception $e) {
            Log::error('UserRoleController.stats_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener estadísticas',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }
}