<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class RoleController extends Controller
{
    /**
     * Constructor - aplicar middleware de permisos
     */
    public function __construct()
    {
        $this->middleware(['auth:tenant_sanctum']);
        $this->middleware(['tenant.permissions:manage-roles,admin|super-admin'])->except(['index', 'show']);
        $this->middleware(['tenant.permissions:view-roles,admin|manager|super-admin'])->only(['index', 'show']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Role::query();
            
            // Filtros
            if ($request->has('search')) {
                $search = $request->get('search');
                $query->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('description', 'LIKE', "%{$search}%");
            }
            
            if ($request->has('guard_name')) {
                $query->where('guard_name', $request->get('guard_name'));
            }
            
            // Paginación
            $perPage = min($request->get('per_page', 15), 100);
            $roles = $query->with(['permissions:id,name,description'])
                          ->withCount('users')
                          ->orderBy('name')
                          ->paginate($perPage);
            
            // Transformar datos
            $roles->getCollection()->transform(function ($role) {
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'description' => $role->description ?? null,
                    'guard_name' => $role->guard_name,
                    'permissions_count' => $role->permissions->count(),
                    'users_count' => $role->users_count,
                    'permissions' => $role->permissions->map(function ($permission) {
                        return [
                            'id' => $permission->id,
                            'name' => $permission->name,
                            'description' => $permission->description ?? null,
                        ];
                    }),
                    'created_at' => $role->created_at?->toISOString(),
                    'updated_at' => $role->updated_at?->toISOString(),
                ];
            });
            
            return response()->json([
                'success' => true,
                'message' => 'Roles obtenidos exitosamente',
                'data' => $roles,
                'meta' => [
                    'tenant_id' => tenant('id'),
                ],
            ]);
            
        } catch (\Exception $e) {
            Log::error('RoleController.index_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener roles',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string|max:255|unique:roles,name',
                'description' => 'nullable|string|max:500',
                'guard_name' => 'nullable|string|max:255',
                'permissions' => 'nullable|array',
                'permissions.*' => 'integer|exists:permissions,id',
            ]);
            
            DB::beginTransaction();
            
            // Crear el rol
            $role = Role::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'guard_name' => $validated['guard_name'] ?? 'tenant_sanctum',
            ]);
            
            // Asignar permisos si se proporcionaron
            if (!empty($validated['permissions'])) {
                $permissions = Permission::whereIn('id', $validated['permissions'])->get();
                $role->syncPermissions($permissions);
            }
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions'])->flush();
            
            Log::info('RoleController.store_success', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'role_id' => $role->id,
                'role_name' => $role->name,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Rol creado exitosamente',
                'data' => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'description' => $role->description,
                    'guard_name' => $role->guard_name,
                    'permissions' => $role->permissions->map(fn($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'description' => $p->description,
                    ]),
                    'created_at' => $role->created_at->toISOString(),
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
            
            Log::error('RoleController.store_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al crear el rol',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $role = Role::with([
                'permissions:id,name,description', 
                'users:id,name,email'
            ])->findOrFail($id);
            
            return response()->json([
                'success' => true,
                'message' => 'Rol obtenido exitosamente',
                'data' => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'description' => $role->description,
                    'guard_name' => $role->guard_name,
                    'permissions' => $role->permissions->map(fn($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'description' => $p->description,
                    ]),
                    'users_count' => $role->users->count(),
                    'users' => $role->users->map(fn($u) => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'email' => $u->email,
                    ]),
                    'created_at' => $role->created_at?->toISOString(),
                    'updated_at' => $role->updated_at?->toISOString(),
                ],
            ]);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Rol no encontrado',
            ], 404);
            
        } catch (\Exception $e) {
            Log::error('RoleController.show_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'role_id' => $id,
                'error' => $e->getMessage(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener el rol',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $role = Role::findOrFail($id);
            
            // Prevenir modificación de roles del sistema
            if ($this->isSystemRole($role->name)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede modificar un rol del sistema',
                ], 403);
            }
            
            $validated = $request->validate([
                'name' => 'required|string|max:255|unique:roles,name,' . $id,
                'description' => 'nullable|string|max:500',
                'permissions' => 'nullable|array',
                'permissions.*' => 'integer|exists:permissions,id',
            ]);
            
            DB::beginTransaction();
            
            // Actualizar el rol
            $role->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
            ]);
            
            // Actualizar permisos
            if (isset($validated['permissions'])) {
                $permissions = Permission::whereIn('id', $validated['permissions'])->get();
                $role->syncPermissions($permissions);
            }
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions'])->flush();
            
            Log::info('RoleController.update_success', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'role_id' => $role->id,
                'role_name' => $role->name,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Rol actualizado exitosamente',
                'data' => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'description' => $role->description,
                    'guard_name' => $role->guard_name,
                    'permissions' => $role->permissions->map(fn($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                    ]),
                    'updated_at' => $role->updated_at->toISOString(),
                ],
            ]);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Datos de validación incorrectos',
                'errors' => $e->errors(),
            ], 422);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Rol no encontrado',
            ], 404);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('RoleController.update_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'role_id' => $id,
                'error' => $e->getMessage(),
                'request_data' => $request->all(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar el rol',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $role = Role::findOrFail($id);
            
            // Prevenir eliminación de roles del sistema
            if ($this->isSystemRole($role->name)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar un rol del sistema',
                ], 403);
            }
            
            // Verificar si está siendo usado por usuarios
            $usersCount = $role->users()->count();
            if ($usersCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "No se puede eliminar el rol. Está asignado a {$usersCount} usuario(s)",
                    'users_count' => $usersCount,
                ], 409);
            }
            
            DB::beginTransaction();
            
            $roleName = $role->name;
            $role->delete();
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions'])->flush();
            
            Log::info('RoleController.destroy_success', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'role_id' => $id,
                'role_name' => $roleName,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Rol eliminado exitosamente',
            ]);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Rol no encontrado',
            ], 404);
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('RoleController.destroy_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'role_id' => $id,
                'error' => $e->getMessage(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el rol',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Asignar/remover permisos de un rol
     */
    public function permissions(Request $request, string $id): JsonResponse
    {
        try {
            $role = Role::findOrFail($id);
            
            $validated = $request->validate([
                'permissions' => 'required|array',
                'permissions.*' => 'integer|exists:permissions,id',
                'action' => 'required|in:sync,give,revoke',
            ]);
            
            $permissions = Permission::whereIn('id', $validated['permissions'])->get();
            
            DB::beginTransaction();
            
            switch ($validated['action']) {
                case 'sync':
                    $role->syncPermissions($permissions);
                    $message = 'Permisos sincronizados exitosamente';
                    break;
                case 'give':
                    $role->givePermissionTo($permissions);
                    $message = 'Permisos otorgados exitosamente';
                    break;
                case 'revoke':
                    $role->revokePermissionTo($permissions);
                    $message = 'Permisos revocados exitosamente';
                    break;
            }
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions'])->flush();
            
            Log::info('RoleController.permissions_success', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'role_id' => $role->id,
                'action' => $validated['action'],
                'permissions_count' => count($validated['permissions']),
            ]);
            
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'role' => [
                        'id' => $role->id,
                        'name' => $role->name,
                    ],
                    'permissions' => $role->permissions->map(fn($p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                    ]),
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
            
            Log::error('RoleController.permissions_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'role_id' => $id,
                'error' => $e->getMessage(),
                'request_data' => $request->all(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al gestionar permisos del rol',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }

    /**
     * Verificar si es un rol del sistema
     */
    private function isSystemRole(string $roleName): bool
    {
        $systemRoles = [
            'super-admin',
            'system-admin',
            'admin',
        ];
        
        return in_array($roleName, $systemRoles);
    }
}