<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class PermissionController extends Controller
{
    /**
     * Constructor - aplicar middleware de permisos
     */
    public function __construct()
    {
        $this->middleware(['auth:tenant_sanctum']);
        $this->middleware(['tenant.permissions:manage-permissions,admin|super-admin'])->except(['index', 'show']);
        $this->middleware(['tenant.permissions:view-permissions,admin|manager|super-admin'])->only(['index', 'show']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Permission::query();
            
            // Filtros
            if ($request->has('search')) {
                $search = $request->get('search');
                $query->where('name', 'LIKE', "%{$search}%")
                      ->orWhere('description', 'LIKE', "%{$search}%");
            }
            
            if ($request->has('guard_name')) {
                $query->where('guard_name', $request->get('guard_name'));
            }
            
            // Filtrar por categoría/módulo
            if ($request->has('category')) {
                $category = $request->get('category');
                $query->where('name', 'LIKE', "{$category}-%")
                      ->orWhere('name', 'LIKE', "{$category}.%");
            }
            
            // Paginación
            $perPage = min($request->get('per_page', 15), 100);
            $permissions = $query->with(['roles:id,name'])
                                ->orderBy('name')
                                ->paginate($perPage);
            
            // Transformar datos
            $permissions->getCollection()->transform(function ($permission) {
                return [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'description' => $permission->description ?? null,
                    'guard_name' => $permission->guard_name,
                    'category' => $this->extractCategory($permission->name),
                    'roles_count' => $permission->roles->count(),
                    'roles' => $permission->roles->map(function ($role) {
                        return [
                            'id' => $role->id,
                            'name' => $role->name,
                        ];
                    }),
                    'created_at' => $permission->created_at?->toISOString(),
                    'updated_at' => $permission->updated_at?->toISOString(),
                ];
            });
            
            return response()->json([
                'success' => true,
                'message' => 'Permisos obtenidos exitosamente',
                'data' => $permissions,
                'meta' => [
                    'tenant_id' => tenant('id'),
                ],
            ]);
            
        } catch (\Exception $e) {
            Log::error('PermissionController.index_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener permisos',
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
                'name' => 'required|string|max:255|unique:permissions,name',
                'description' => 'nullable|string|max:500',
                'guard_name' => 'nullable|string|max:255',
                'category' => 'nullable|string|max:100',
                'roles' => 'nullable|array',
                'roles.*' => 'integer|exists:roles,id',
            ]);
            
            DB::beginTransaction();
            
            // Formatear nombre del permiso
            $permissionName = $this->formatPermissionName(
                $validated['name'], 
                $validated['category'] ?? null
            );
            
            // Crear el permiso
            $permission = Permission::create([
                'name' => $permissionName,
                'description' => $validated['description'] ?? null,
                'guard_name' => $validated['guard_name'] ?? 'tenant_sanctum',
            ]);
            
            // Asignar a roles si se proporcionaron
            if (!empty($validated['roles'])) {
                $roles = Role::whereIn('id', $validated['roles'])->get();
                $permission->assignRole($roles);
            }
            
            DB::commit();
            
            // Limpiar cache
            Cache::tags(['roles', 'permissions'])->flush();
            
            Log::info('PermissionController.store_success', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'permission_id' => $permission->id,
                'permission_name' => $permission->name,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Permiso creado exitosamente',
                'data' => [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'description' => $permission->description,
                    'guard_name' => $permission->guard_name,
                    'category' => $this->extractCategory($permission->name),
                    'roles' => $permission->roles->map(fn($r) => [
                        'id' => $r->id,
                        'name' => $r->name,
                    ]),
                    'created_at' => $permission->created_at->toISOString(),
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
            
            Log::error('PermissionController.store_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al crear el permiso',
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
            $permission = Permission::with(['roles:id,name,description'])
                                  ->findOrFail($id);
            
            return response()->json([
                'success' => true,
                'message' => 'Permiso obtenido exitosamente',
                'data' => [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'description' => $permission->description,
                    'guard_name' => $permission->guard_name,
                    'category' => $this->extractCategory($permission->name),
                    'roles_count' => $permission->roles->count(),
                    'roles' => $permission->roles->map(fn($r) => [
                        'id' => $r->id,
                        'name' => $r->name,
                        'description' => $r->description,
                    ]),
                    'created_at' => $permission->created_at?->toISOString(),
                    'updated_at' => $permission->updated_at?->toISOString(),
                ],
            ]);
            
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Permiso no encontrado',
            ], 404);
            
        } catch (\Exception $e) {
            Log::error('PermissionController.show_error', [
                'tenant_id' => tenant('id'),
                'user_id' => auth()->id(),
                'permission_id' => $id,
                'error' => $e->getMessage(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener el permiso',
                'error' => app()->environment('local') ? $e->getMessage() : 'Error interno del servidor',
            ], 500);
        }
    }
    
    /**
     * Extraer categoría del nombre del permiso
     */
    private function extractCategory(string $permissionName): ?string
    {
        // Buscar patrones como "category-action" o "category.action"
        if (preg_match('/^([a-z-_]+)[\-\.]/', $permissionName, $matches)) {
            return $matches[1];
        }
        
        return null;
    }
    
    /**
     * Formatear nombre del permiso
     */
    private function formatPermissionName(string $name, ?string $category = null): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/[^a-z0-9\-_]/', '-', $name);
        $name = preg_replace('/\-+/', '-', $name);
        $name = trim($name, '-');
        
        if ($category && !str_starts_with($name, $category . '-')) {
            $category = strtolower(trim($category));
            $category = preg_replace('/[^a-z0-9\-_]/', '-', $category);
            $name = $category . '-' . $name;
        }
        
        return $name;
    }
}