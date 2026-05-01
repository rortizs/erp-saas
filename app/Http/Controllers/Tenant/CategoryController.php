<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Category;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CategoryController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenant']);
        $this->middleware('permission:categories.view')->only(['index', 'show']);
        $this->middleware('permission:categories.create')->only(['create', 'store']);
        $this->middleware('permission:categories.edit')->only(['edit', 'update']);
        $this->middleware('permission:categories.delete')->only(['destroy']);
    }

    /**
     * Display a listing of categories
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Category::with(['parent', 'createdBy'])
                           ->withCount('products')
                           ->select([
                               'id', 'uuid', 'code', 'name', 'slug', 'description',
                               'parent_id', 'level', 'icon', 'color', 'image',
                               'is_active', 'is_featured', 'sort_order', 'created_at'
                           ]);

            // Filtros
            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('name', 'LIKE', '%' . $request->search . '%')
                      ->orWhere('description', 'LIKE', '%' . $request->search . '%')
                      ->orWhere('code', 'LIKE', '%' . $request->search . '%');
                });
            }

            if ($request->filled('parent_id')) {
                if ($request->parent_id === 'root') {
                    $query->rootCategories();
                } else {
                    $query->where('parent_id', $request->parent_id);
                }
            }

            if ($request->filled('level')) {
                $query->ofLevel($request->level);
            }

            if ($request->filled('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            }

            if ($request->filled('is_featured')) {
                $query->where('is_featured', $request->boolean('is_featured'));
            }

            if ($request->filled('with_products')) {
                if ($request->boolean('with_products')) {
                    $query->has('products');
                } else {
                    $query->doesntHave('products');
                }
            }

            // Ordenamiento
            if ($request->get('hierarchy', false)) {
                // Mostrar en jerarquía
                $query->rootCategories()->ordered();
                $categories = $query->with(['allChildren' => function ($q) {
                    $q->withCount('products')->ordered();
                }])->get();
            } else {
                // Lista plana
                $sortBy = $request->get('sort_by', 'sort_order');
                $sortDirection = $request->get('sort_direction', 'asc');
                $query->orderBy($sortBy, $sortDirection);

                // Paginación
                $perPage = $request->get('per_page', 15);
                $categories = $query->paginate($perPage);
            }

            return response()->json([
                'success' => true,
                'data' => $categories,
                'summary' => [
                    'total_categories' => Category::count(),
                    'active_categories' => Category::active()->count(),
                    'root_categories' => Category::rootCategories()->count(),
                    'featured_categories' => Category::featured()->count(),
                    'categories_with_products' => Category::has('products')->count(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener categorías: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created category
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'slug' => 'nullable|string|max:255|unique:categories,slug',
                'description' => 'nullable|string|max:1000',
                'parent_id' => 'nullable|exists:categories,id',
                'icon' => 'nullable|string|max:100',
                'color' => 'nullable|string|max:7',
                'is_active' => 'boolean',
                'is_featured' => 'boolean',
                'requires_serial_number' => 'boolean',
                'requires_batch_tracking' => 'boolean',
                'requires_expiry_date' => 'boolean',
                'is_taxable' => 'boolean',
                'tax_settings' => 'nullable|array',
                'inventory_settings' => 'nullable|array',
                'pricing_settings' => 'nullable|array',
                'sort_order' => 'nullable|integer|min:0',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'metadata' => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $categoryData = $validator->validated();
            $categoryData['created_by'] = auth()->id();

            // Calcular nivel basado en el padre
            if ($categoryData['parent_id']) {
                $parent = Category::find($categoryData['parent_id']);
                $categoryData['level'] = $parent->level + 1;
                $categoryData['path'] = $parent->path . ',' . $parent->id;
            } else {
                $categoryData['level'] = 1;
                $categoryData['path'] = '';
            }

            // Procesar imagen
            if ($request->hasFile('image')) {
                $imagePath = $request->file('image')->store('categories', 'public');
                $categoryData['image'] = $imagePath;
            }

            // Asignar sort_order si no se especifica
            if (!isset($categoryData['sort_order'])) {
                $maxOrder = Category::where('parent_id', $categoryData['parent_id'] ?? null)
                                  ->max('sort_order') ?? 0;
                $categoryData['sort_order'] = $maxOrder + 1;
            }

            $category = Category::create($categoryData);

            // Actualizar path con el ID de la categoría creada
            if ($category->path) {
                $category->update(['path' => $category->path . ',' . $category->id]);
            } else {
                $category->update(['path' => (string) $category->id]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Categoría creada exitosamente',
                'data' => $category->load(['parent', 'createdBy'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al crear categoría: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified category
     */
    public function show(Category $category): JsonResponse
    {
        try {
            $category->load([
                'parent',
                'children' => function ($query) {
                    $query->active()->withCount('products')->ordered();
                },
                'createdBy',
                'updatedBy'
            ])->loadCount('products');

            // Obtener estadísticas de la categoría
            $stats = [
                'total_products' => $category->products()->count(),
                'active_products' => $category->activeProducts()->count(),
                'direct_children' => $category->children()->count(),
                'all_descendants' => $this->countAllDescendants($category),
                'hierarchy_path' => $category->getHierarchyPath(),
                'recent_products' => $category->products()
                    ->with(['supplier'])
                    ->latest()
                    ->take(5)
                    ->get(),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'category' => $category,
                    'statistics' => $stats,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener categoría: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified category
     */
    public function update(Request $request, Category $category): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|string|max:255',
                'slug' => 'nullable|string|max:255|unique:categories,slug,' . $category->id,
                'description' => 'nullable|string|max:1000',
                'parent_id' => 'nullable|exists:categories,id',
                'icon' => 'nullable|string|max:100',
                'color' => 'nullable|string|max:7',
                'is_active' => 'boolean',
                'is_featured' => 'boolean',
                'requires_serial_number' => 'boolean',
                'requires_batch_tracking' => 'boolean',
                'requires_expiry_date' => 'boolean',
                'is_taxable' => 'boolean',
                'tax_settings' => 'nullable|array',
                'inventory_settings' => 'nullable|array',
                'pricing_settings' => 'nullable|array',
                'sort_order' => 'nullable|integer|min:0',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'remove_image' => 'boolean',
                'metadata' => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Validar que no se convierta en hijo de sí misma
            if (isset($request->parent_id) && $request->parent_id == $category->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Una categoría no puede ser padre de sí misma'
                ], 422);
            }

            DB::beginTransaction();

            $categoryData = $validator->validated();
            $categoryData['updated_by'] = auth()->id();

            // Si cambia el padre, recalcular nivel y path
            if (isset($categoryData['parent_id']) && $categoryData['parent_id'] != $category->parent_id) {
                if ($categoryData['parent_id']) {
                    $parent = Category::find($categoryData['parent_id']);
                    
                    // Validar que el nuevo padre no sea descendiente de esta categoría
                    if ($this->isDescendant($category, $parent)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'No se puede mover una categoría a uno de sus descendientes'
                        ], 422);
                    }
                    
                    $categoryData['level'] = $parent->level + 1;
                    $categoryData['path'] = $parent->path . ',' . $parent->id;
                } else {
                    $categoryData['level'] = 1;
                    $categoryData['path'] = '';
                }
            }

            // Procesar imagen
            if ($request->hasFile('image')) {
                // Eliminar imagen anterior
                if ($category->image) {
                    Storage::disk('public')->delete($category->image);
                }
                $categoryData['image'] = $request->file('image')->store('categories', 'public');
            } elseif ($request->boolean('remove_image')) {
                if ($category->image) {
                    Storage::disk('public')->delete($category->image);
                }
                $categoryData['image'] = null;
            }

            $category->update($categoryData);

            // Actualizar path si cambió el padre
            if (isset($categoryData['parent_id']) && $categoryData['parent_id'] != $category->getOriginal('parent_id')) {
                if ($category->path) {
                    $category->update(['path' => $category->path . ',' . $category->id]);
                } else {
                    $category->update(['path' => (string) $category->id]);
                }
                
                // Actualizar paths de todos los descendientes
                $this->updateDescendantsPaths($category);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Categoría actualizada exitosamente',
                'data' => $category->load(['parent', 'createdBy', 'updatedBy'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar categoría: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified category
     */
    public function destroy(Category $category): JsonResponse
    {
        try {
            // Verificar si tiene productos asociados
            if ($category->products()->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar la categoría porque tiene productos asociados'
                ], 422);
            }

            // Verificar si tiene subcategorías
            if ($category->hasChildren()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar la categoría porque tiene subcategorías'
                ], 422);
            }

            // Eliminar imagen si existe
            if ($category->image) {
                Storage::disk('public')->delete($category->image);
            }

            $category->delete();

            return response()->json([
                'success' => true,
                'message' => 'Categoría eliminada exitosamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar categoría: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get category tree structure
     */
    public function tree(Request $request): JsonResponse
    {
        try {
            $query = Category::rootCategories()
                           ->active()
                           ->withCount('products')
                           ->ordered();

            $categories = $query->with(['allChildren' => function ($q) {
                $q->active()->withCount('products')->ordered();
            }])->get();

            // Formatear para árbol
            $tree = $this->formatCategoryTree($categories);

            return response()->json([
                'success' => true,
                'data' => $tree
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener árbol de categorías: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get category products
     */
    public function products(Category $category, Request $request): JsonResponse
    {
        try {
            $query = $category->products()->with(['supplier']);

            // Filtros
            if ($request->filled('search')) {
                $query->search($request->search);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('supplier_id')) {
                $query->where('supplier_id', $request->supplier_id);
            }

            // Incluir productos de subcategorías
            if ($request->boolean('include_subcategories')) {
                $descendantIds = $this->getAllDescendantIds($category);
                $descendantIds[] = $category->id;
                $query = $category->products()
                                 ->whereIn('category_id', $descendantIds)
                                 ->with(['supplier', 'category']);
            }

            $products = $query->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $products
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener productos de la categoría: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reorder categories
     */
    public function reorder(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'categories' => 'required|array',
                'categories.*.id' => 'required|exists:categories,id',
                'categories.*.sort_order' => 'required|integer|min:0',
                'parent_id' => 'nullable|exists:categories,id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            foreach ($request->categories as $categoryData) {
                Category::where('id', $categoryData['id'])
                      ->update(['sort_order' => $categoryData['sort_order']]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Orden de categorías actualizado exitosamente'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al reordenar categorías: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get categories statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_categories' => Category::count(),
                'active_categories' => Category::active()->count(),
                'inactive_categories' => Category::where('is_active', false)->count(),
                'root_categories' => Category::rootCategories()->count(),
                'featured_categories' => Category::featured()->count(),
                'categories_with_products' => Category::has('products')->count(),
                'empty_categories' => Category::doesntHave('products')->count(),
                'categories_by_level' => Category::selectRaw('level, COUNT(*) as count')
                    ->groupBy('level')
                    ->pluck('count', 'level'),
                'top_categories_by_products' => Category::withCount('products')
                    ->orderBy('products_count', 'desc')
                    ->limit(5)
                    ->select(['id', 'name', 'products_count'])
                    ->get(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener estadísticas: ' . $e->getMessage()
            ], 500);
        }
    }

    // === MÉTODOS AUXILIARES ===

    private function formatCategoryTree($categories)
    {
        return $categories->map(function ($category) {
            return [
                'id' => $category->id,
                'uuid' => $category->uuid,
                'name' => $category->name,
                'slug' => $category->slug,
                'level' => $category->level,
                'products_count' => $category->products_count,
                'is_active' => $category->is_active,
                'children' => $this->formatCategoryTree($category->allChildren),
            ];
        });
    }

    private function countAllDescendants(Category $category): int
    {
        $count = $category->children->count();
        foreach ($category->children as $child) {
            $count += $this->countAllDescendants($child);
        }
        return $count;
    }

    private function getAllDescendantIds(Category $category): array
    {
        $ids = [];
        foreach ($category->children as $child) {
            $ids[] = $child->id;
            $ids = array_merge($ids, $this->getAllDescendantIds($child));
        }
        return $ids;
    }

    private function isDescendant(Category $ancestor, Category $potential_descendant): bool
    {
        $current = $potential_descendant;
        while ($current->parent) {
            if ($current->parent_id == $ancestor->id) {
                return true;
            }
            $current = $current->parent;
        }
        return false;
    }

    private function updateDescendantsPaths(Category $category)
    {
        foreach ($category->children as $child) {
            $child->update([
                'level' => $category->level + 1,
                'path' => $category->path . ',' . $category->id . ',' . $child->id,
            ]);
            $this->updateDescendantsPaths($child);
        }
    }
}