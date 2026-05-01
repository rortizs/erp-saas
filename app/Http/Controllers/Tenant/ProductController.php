<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Product;
use App\Models\Tenant\Category;
use App\Models\Tenant\Supplier;
use App\Models\Tenant\Inventory;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenant']);
        $this->middleware('permission:products.view')->only(['index', 'show']);
        $this->middleware('permission:products.create')->only(['create', 'store']);
        $this->middleware('permission:products.edit')->only(['edit', 'update']);
        $this->middleware('permission:products.delete')->only(['destroy']);
        $this->middleware('permission:inventory.manage')->only(['adjustStock', 'stockMovement']);
    }

    /**
     * Display a listing of products
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Product::with(['category', 'supplier', 'createdBy'])
                          ->select([
                              'id', 'uuid', 'code', 'sku', 'barcode', 'name', 'slug',
                              'type', 'status', 'cost_price', 'sale_price', 'wholesale_price',
                              'manage_inventory', 'current_stock', 'min_stock', 'reorder_point',
                              'unit_measure', 'category_id', 'supplier_id', 'is_featured',
                              'image_path', 'created_at'
                          ]);

            // Filtros
            if ($request->filled('search')) {
                $query->search($request->search);
            }

            if ($request->filled('category_id')) {
                $query->inCategory($request->category_id);
            }

            if ($request->filled('supplier_id')) {
                $query->where('supplier_id', $request->supplier_id);
            }

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('is_featured')) {
                $query->where('is_featured', $request->boolean('is_featured'));
            }

            if ($request->filled('low_stock')) {
                if ($request->boolean('low_stock')) {
                    $query->lowStock();
                }
            }

            if ($request->filled('need_reorder')) {
                if ($request->boolean('need_reorder')) {
                    $query->needReorder();
                }
            }

            if ($request->filled('manage_inventory')) {
                $query->where('manage_inventory', $request->boolean('manage_inventory'));
            }

            if ($request->filled('price_min')) {
                $query->where('sale_price', '>=', $request->price_min);
            }

            if ($request->filled('price_max')) {
                $query->where('sale_price', '<=', $request->price_max);
            }

            // Ordenamiento
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');
            $query->orderBy($sortBy, $sortDirection);

            // Paginación
            $perPage = $request->get('per_page', 15);
            $products = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $products,
                'summary' => [
                    'total_products' => Product::count(),
                    'active_products' => Product::active()->count(),
                    'physical_products' => Product::physical()->count(),
                    'services' => Product::services()->count(),
                    'digital_products' => Product::digital()->count(),
                    'low_stock_products' => Product::lowStock()->count(),
                    'need_reorder_products' => Product::needReorder()->count(),
                    'featured_products' => Product::featured()->count(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener productos: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created product
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'slug' => 'nullable|string|max:255|unique:products,slug',
                'sku' => 'nullable|string|max:100|unique:products,sku',
                'barcode' => 'nullable|string|max:100|unique:products,barcode',
                'description' => 'nullable|string',
                'short_description' => 'nullable|string|max:500',
                'brand' => 'nullable|string|max:100',
                'model' => 'nullable|string|max:100',
                'type' => 'required|in:product,service,digital',
                'status' => 'nullable|in:active,inactive,discontinued',
                'category_id' => 'nullable|exists:categories,id',
                'supplier_id' => 'nullable|exists:suppliers,id',
                'cost_price' => 'nullable|numeric|min:0',
                'sale_price' => 'required|numeric|min:0',
                'wholesale_price' => 'nullable|numeric|min:0',
                'min_price' => 'nullable|numeric|min:0',
                'max_price' => 'nullable|numeric|min:0',
                'profit_margin' => 'nullable|numeric|min:0',
                'manage_inventory' => 'boolean',
                'current_stock' => 'nullable|numeric|min:0',
                'min_stock' => 'nullable|numeric|min:0',
                'max_stock' => 'nullable|numeric|min:0',
                'reorder_point' => 'nullable|numeric|min:0',
                'unit_measure' => 'nullable|string|max:20',
                'tax_exempt' => 'boolean',
                'requires_serial_number' => 'boolean',
                'requires_batch_tracking' => 'boolean',
                'requires_expiry_date' => 'boolean',
                'is_featured' => 'boolean',
                'is_digital' => 'boolean',
                'download_limit' => 'nullable|integer|min:0',
                'download_expiry_days' => 'nullable|integer|min:0',
                'weight' => 'nullable|numeric|min:0',
                'length' => 'nullable|numeric|min:0',
                'width' => 'nullable|numeric|min:0',
                'height' => 'nullable|numeric|min:0',
                'warranty_months' => 'nullable|integer|min:0',
                'tags' => 'nullable|array',
                'sort_order' => 'nullable|integer',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'gallery' => 'nullable|array',
                'gallery.*' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $productData = $validator->validated();
            $productData['created_by'] = auth()->id();

            // Procesar imagen principal
            if ($request->hasFile('image')) {
                $imagePath = $request->file('image')->store('products', 'public');
                $productData['image_path'] = $imagePath;
            }

            // Procesar galería
            if ($request->hasFile('gallery')) {
                $gallery = [];
                foreach ($request->file('gallery') as $file) {
                    $gallery[] = $file->store('products/gallery', 'public');
                }
                $productData['gallery'] = $gallery;
            }

            $product = Product::create($productData);

            // Crear movimiento inicial de inventario si hay stock inicial
            if ($product->manage_inventory && $product->current_stock > 0) {
                Inventory::create([
                    'type' => 'in',
                    'product_id' => $product->id,
                    'quantity' => $product->current_stock,
                    'unit_cost' => $product->cost_price ?? 0,
                    'total_cost' => ($product->cost_price ?? 0) * $product->current_stock,
                    'reason' => 'Stock inicial del producto',
                    'status' => 'completed',
                    'completed_at' => now(),
                    'user_id' => auth()->id(),
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Producto creado exitosamente',
                'data' => $product->load(['category', 'supplier', 'createdBy'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al crear producto: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified product
     */
    public function show(Product $product): JsonResponse
    {
        try {
            $product->load([
                'category',
                'supplier',
                'createdBy',
                'updatedBy'
            ]);

            // Obtener estadísticas del producto
            $stats = [
                'total_sales' => $product->salesItems()->sum('quantity'),
                'total_revenue' => $product->salesItems()->sum('total_amount'),
                'current_stock_value' => $product->current_stock * ($product->cost_price ?? 0),
                'stock_status' => $product->stock_status,
                'needs_reorder' => $product->needsReorder(),
                'is_low_stock' => $product->isLowStock(),
                'recent_movements' => Inventory::where('product_id', $product->id)
                    ->with(['user'])
                    ->latest()
                    ->take(10)
                    ->get(),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'product' => $product,
                    'statistics' => $stats,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener producto: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified product
     */
    public function update(Request $request, Product $product): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|string|max:255',
                'slug' => 'nullable|string|max:255|unique:products,slug,' . $product->id,
                'sku' => 'nullable|string|max:100|unique:products,sku,' . $product->id,
                'barcode' => 'nullable|string|max:100|unique:products,barcode,' . $product->id,
                'description' => 'nullable|string',
                'short_description' => 'nullable|string|max:500',
                'brand' => 'nullable|string|max:100',
                'model' => 'nullable|string|max:100',
                'type' => 'sometimes|in:product,service,digital',
                'status' => 'nullable|in:active,inactive,discontinued',
                'category_id' => 'nullable|exists:categories,id',
                'supplier_id' => 'nullable|exists:suppliers,id',
                'cost_price' => 'nullable|numeric|min:0',
                'sale_price' => 'sometimes|numeric|min:0',
                'wholesale_price' => 'nullable|numeric|min:0',
                'min_price' => 'nullable|numeric|min:0',
                'max_price' => 'nullable|numeric|min:0',
                'profit_margin' => 'nullable|numeric|min:0',
                'manage_inventory' => 'boolean',
                'min_stock' => 'nullable|numeric|min:0',
                'max_stock' => 'nullable|numeric|min:0',
                'reorder_point' => 'nullable|numeric|min:0',
                'unit_measure' => 'nullable|string|max:20',
                'tax_exempt' => 'boolean',
                'requires_serial_number' => 'boolean',
                'requires_batch_tracking' => 'boolean',
                'requires_expiry_date' => 'boolean',
                'is_featured' => 'boolean',
                'is_digital' => 'boolean',
                'download_limit' => 'nullable|integer|min:0',
                'download_expiry_days' => 'nullable|integer|min:0',
                'weight' => 'nullable|numeric|min:0',
                'length' => 'nullable|numeric|min:0',
                'width' => 'nullable|numeric|min:0',
                'height' => 'nullable|numeric|min:0',
                'warranty_months' => 'nullable|integer|min:0',
                'tags' => 'nullable|array',
                'sort_order' => 'nullable|integer',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'gallery' => 'nullable|array',
                'gallery.*' => 'image|mimes:jpeg,png,jpg,gif|max:2048',
                'remove_gallery_images' => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $productData = $validator->validated();
            $productData['updated_by'] = auth()->id();

            // Procesar nueva imagen principal
            if ($request->hasFile('image')) {
                // Eliminar imagen anterior
                if ($product->image_path) {
                    Storage::disk('public')->delete($product->image_path);
                }
                $productData['image_path'] = $request->file('image')->store('products', 'public');
            }

            // Procesar galería
            $currentGallery = $product->gallery ?? [];
            
            // Eliminar imágenes seleccionadas
            if ($request->filled('remove_gallery_images')) {
                foreach ($request->remove_gallery_images as $imagePath) {
                    Storage::disk('public')->delete($imagePath);
                    $currentGallery = array_filter($currentGallery, function($item) use ($imagePath) {
                        return $item !== $imagePath;
                    });
                }
            }

            // Agregar nuevas imágenes
            if ($request->hasFile('gallery')) {
                foreach ($request->file('gallery') as $file) {
                    $currentGallery[] = $file->store('products/gallery', 'public');
                }
            }

            $productData['gallery'] = array_values($currentGallery);

            $product->update($productData);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Producto actualizado exitosamente',
                'data' => $product->load(['category', 'supplier', 'createdBy', 'updatedBy'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar producto: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified product
     */
    public function destroy(Product $product): JsonResponse
    {
        try {
            // Verificar si el producto tiene ventas
            if ($product->salesItems()->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar el producto porque tiene ventas asociadas'
                ], 422);
            }

            // Eliminar imágenes
            if ($product->image_path) {
                Storage::disk('public')->delete($product->image_path);
            }

            if ($product->gallery) {
                foreach ($product->gallery as $imagePath) {
                    Storage::disk('public')->delete($imagePath);
                }
            }

            $product->delete();

            return response()->json([
                'success' => true,
                'message' => 'Producto eliminado exitosamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar producto: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Adjust product stock
     */
    public function adjustStock(Request $request, Product $product): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'quantity' => 'required|numeric',
                'type' => 'required|in:adjustment,in,out',
                'reason' => 'required|string|max:255',
                'unit_cost' => 'nullable|numeric|min:0',
                'notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            if (!$product->manage_inventory) {
                return response()->json([
                    'success' => false,
                    'message' => 'Este producto no maneja inventario'
                ], 422);
            }

            DB::beginTransaction();

            $quantity = $request->quantity;
            $type = $request->type;
            
            // Para ajustes, calcular la diferencia
            if ($type === 'adjustment') {
                $difference = $quantity - $product->current_stock;
                $actualType = $difference >= 0 ? 'in' : 'out';
                $actualQuantity = abs($difference);
            } else {
                $actualType = $type;
                $actualQuantity = abs($quantity);
            }

            // Crear movimiento de inventario
            $movement = Inventory::create([
                'type' => $actualType,
                'product_id' => $product->id,
                'quantity' => $actualQuantity,
                'unit_cost' => $request->unit_cost ?? $product->cost_price ?? 0,
                'total_cost' => $actualQuantity * ($request->unit_cost ?? $product->cost_price ?? 0),
                'reason' => $request->reason,
                'notes' => $request->notes,
                'status' => 'completed',
                'completed_at' => now(),
                'user_id' => auth()->id(),
            ]);

            // Actualizar stock del producto
            if ($type === 'adjustment') {
                $product->update(['current_stock' => $quantity]);
            } else {
                if ($type === 'in') {
                    $product->addStock($actualQuantity, $request->reason);
                } else {
                    $product->reduceStock($actualQuantity, $request->reason);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Stock ajustado exitosamente',
                'data' => [
                    'movement' => $movement,
                    'new_stock' => $product->fresh()->current_stock,
                    'stock_status' => $product->fresh()->stock_status,
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al ajustar stock: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get product stock movements
     */
    public function stockMovements(Product $product, Request $request): JsonResponse
    {
        try {
            $query = Inventory::where('product_id', $product->id)
                           ->with(['user', 'customer', 'supplier']);

            // Filtros
            if ($request->filled('type')) {
                $query->byType($request->type);
            }

            if ($request->filled('from_date')) {
                $query->whereDate('created_at', '>=', $request->from_date);
            }

            if ($request->filled('to_date')) {
                $query->whereDate('created_at', '<=', $request->to_date);
            }

            $movements = $query->latest()->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $movements
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener movimientos: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Search products for quick selection
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $term = $request->get('q', '');
            $limit = $request->get('limit', 10);

            if (empty($term)) {
                return response()->json([
                    'success' => true,
                    'data' => []
                ]);
            }

            $query = Product::search($term)
                          ->active()
                          ->select([
                              'id', 'uuid', 'code', 'sku', 'barcode', 'name', 'type',
                              'sale_price', 'current_stock', 'unit_measure', 'image_path'
                          ]);

            if ($request->filled('category_id')) {
                $query->where('category_id', $request->category_id);
            }

            if ($request->filled('with_stock')) {
                if ($request->boolean('with_stock')) {
                    $query->where(function($q) {
                        $q->where('manage_inventory', false)
                          ->orWhere('current_stock', '>', 0);
                    });
                }
            }

            $products = $query->limit($limit)->get();

            $products->each(function ($product) {
                $product->display_name = $product->display_name;
                $product->formatted_price = $product->formatted_price;
                $product->stock_status = $product->stock_status;
            });

            return response()->json([
                'success' => true,
                'data' => $products
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error en búsqueda: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get products statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_products' => Product::count(),
                'active_products' => Product::active()->count(),
                'inactive_products' => Product::where('status', '!=', 'active')->count(),
                'physical_products' => Product::physical()->count(),
                'services' => Product::services()->count(),
                'digital_products' => Product::digital()->count(),
                'featured_products' => Product::featured()->count(),
                'low_stock_products' => Product::lowStock()->count(),
                'need_reorder_products' => Product::needReorder()->count(),
                'out_of_stock_products' => Product::withInventory()->where('current_stock', '<=', 0)->count(),
                'total_inventory_value' => Product::selectRaw('SUM(current_stock * cost_price) as value')->value('value') ?? 0,
                'categories_with_products' => Category::whereHas('products')->count(),
                'suppliers_with_products' => Supplier::whereHas('products')->count(),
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

    /**
     * Bulk update products
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'product_ids' => 'required|array|min:1',
                'product_ids.*' => 'exists:products,id',
                'action' => 'required|in:activate,deactivate,feature,unfeature,delete,update_category,update_supplier,update_prices',
                'value' => 'nullable', // Para acciones que requieren un valor
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $productIds = $request->product_ids;
            $action = $request->action;
            $value = $request->value;

            DB::beginTransaction();

            $updated = 0;

            switch ($action) {
                case 'activate':
                    $updated = Product::whereIn('id', $productIds)->update(['status' => 'active']);
                    break;

                case 'deactivate':
                    $updated = Product::whereIn('id', $productIds)->update(['status' => 'inactive']);
                    break;

                case 'feature':
                    $updated = Product::whereIn('id', $productIds)->update(['is_featured' => true]);
                    break;

                case 'unfeature':
                    $updated = Product::whereIn('id', $productIds)->update(['is_featured' => false]);
                    break;

                case 'update_category':
                    if ($value) {
                        $updated = Product::whereIn('id', $productIds)->update(['category_id' => $value]);
                    }
                    break;

                case 'update_supplier':
                    if ($value) {
                        $updated = Product::whereIn('id', $productIds)->update(['supplier_id' => $value]);
                    }
                    break;

                case 'delete':
                    // Solo eliminar productos sin ventas
                    $productsToDelete = Product::whereIn('id', $productIds)
                                            ->whereDoesntHave('salesItems')
                                            ->get();
                    
                    foreach ($productsToDelete as $product) {
                        // Eliminar imágenes
                        if ($product->image_path) {
                            Storage::disk('public')->delete($product->image_path);
                        }
                        if ($product->gallery) {
                            foreach ($product->gallery as $imagePath) {
                                Storage::disk('public')->delete($imagePath);
                            }
                        }
                        $product->delete();
                    }
                    $updated = $productsToDelete->count();
                    break;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Acción aplicada a {$updated} productos exitosamente",
                'data' => ['updated_count' => $updated]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error en actualización masiva: ' . $e->getMessage()
            ], 500);
        }
    }
}