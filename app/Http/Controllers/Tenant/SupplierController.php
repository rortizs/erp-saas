<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Supplier;
use App\Models\Tenant\Purchase;
use App\Models\Tenant\Product;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class SupplierController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenant']);
        $this->middleware('permission:suppliers.view')->only(['index', 'show']);
        $this->middleware('permission:suppliers.create')->only(['create', 'store']);
        $this->middleware('permission:suppliers.edit')->only(['edit', 'update']);
        $this->middleware('permission:suppliers.delete')->only(['destroy']);
    }

    /**
     * Display a listing of suppliers
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Supplier::with(['createdBy'])
                           ->select([
                               'id', 'uuid', 'code', 'type', 'first_name', 'last_name', 
                               'business_name', 'contact_person', 'email', 'phone', 'website',
                               'document_number', 'nit', 'payment_terms', 'credit_limit',
                               'current_balance', 'total_purchases', 'last_purchase_date',
                               'quality_rating', 'delivery_rating', 'service_rating', 
                               'is_active', 'is_preferred', 'created_at'
                           ]);

            // Filtros
            if ($request->filled('search')) {
                $query->search($request->search);
            }

            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            if ($request->filled('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            }

            if ($request->filled('is_preferred')) {
                $query->where('is_preferred', $request->boolean('is_preferred'));
            }

            if ($request->filled('payment_terms')) {
                $query->where('payment_terms', $request->payment_terms);
            }

            if ($request->filled('min_rating')) {
                $query->topRated($request->integer('min_rating'));
            }

            if ($request->filled('has_debt')) {
                if ($request->boolean('has_debt')) {
                    $query->withDebt();
                } else {
                    $query->where('current_balance', 0);
                }
            }

            // Ordenamiento
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');
            
            if ($sortBy === 'average_rating') {
                $query->selectRaw('*, ((quality_rating + delivery_rating + service_rating) / 3) as average_rating')
                      ->orderBy('average_rating', $sortDirection);
            } else {
                $query->orderBy($sortBy, $sortDirection);
            }

            // Paginación
            $perPage = $request->get('per_page', 15);
            $suppliers = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $suppliers,
                'summary' => [
                    'total_suppliers' => Supplier::count(),
                    'active_suppliers' => Supplier::active()->count(),
                    'preferred_suppliers' => Supplier::preferred()->count(),
                    'suppliers_with_debt' => Supplier::withDebt()->count(),
                    'total_debt' => Supplier::sum('current_balance'),
                    'average_quality_rating' => round(Supplier::avg('quality_rating'), 2),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener proveedores: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created supplier
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'type' => 'required|in:individual,business',
                'first_name' => 'required_if:type,individual|string|max:255',
                'last_name' => 'required_if:type,individual|string|max:255',
                'business_name' => 'required_if:type,business|string|max:255',
                'contact_person' => 'nullable|string|max:255',
                'email' => 'nullable|email|unique:suppliers,email',
                'phone' => 'nullable|string|max:20',
                'mobile' => 'nullable|string|max:20',
                'website' => 'nullable|url|max:255',
                'document_type' => 'required|in:dpi,nit,pasaporte',
                'document_number' => 'required|string|max:50|unique:suppliers,document_number',
                'nit' => 'nullable|string|max:20',
                'tax_id' => 'nullable|string|max:50',
                'address' => 'nullable|string|max:500',
                'address_2' => 'nullable|string|max:500',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'postal_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'payment_terms' => 'nullable|in:contado,15_dias,30_dias,60_dias',
                'credit_limit' => 'nullable|numeric|min:0',
                'discount_percentage' => 'nullable|numeric|min:0|max:100',
                'delivery_time_days' => 'nullable|integer|min:1',
                'minimum_order_amount' => 'nullable|numeric|min:0',
                'quality_rating' => 'nullable|integer|min:1|max:5',
                'delivery_rating' => 'nullable|integer|min:1|max:5',
                'service_rating' => 'nullable|integer|min:1|max:5',
                'bank_name' => 'nullable|string|max:100',
                'bank_account' => 'nullable|string|max:50',
                'bank_account_type' => 'nullable|string|max:50',
                'notes' => 'nullable|string|max:1000',
                'internal_notes' => 'nullable|string|max:1000',
                'tags' => 'nullable|array',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $supplierData = $validator->validated();
            $supplierData['created_by'] = auth()->id();

            $supplier = Supplier::create($supplierData);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Proveedor creado exitosamente',
                'data' => $supplier->load(['createdBy'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al crear proveedor: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified supplier
     */
    public function show(Supplier $supplier): JsonResponse
    {
        try {
            $supplier->load([
                'createdBy',
                'updatedBy',
                'products' => function ($query) {
                    $query->active()->take(10);
                }
            ]);

            // Obtener estadísticas del proveedor
            $stats = [
                'total_products' => $supplier->products()->count(),
                'active_products' => $supplier->activeProducts()->count(),
                'total_purchases' => Purchase::where('supplier_id', $supplier->id)->count(),
                'total_purchase_amount' => Purchase::where('supplier_id', $supplier->id)->sum('total_amount'),
                'average_purchase' => Purchase::where('supplier_id', $supplier->id)->avg('total_amount') ?? 0,
                'last_purchase_date' => Purchase::where('supplier_id', $supplier->id)->latest()->value('created_at'),
                'purchases_this_month' => Purchase::where('supplier_id', $supplier->id)
                    ->whereMonth('created_at', now()->month)
                    ->whereYear('created_at', now()->year)
                    ->sum('total_amount'),
                'purchases_this_year' => Purchase::where('supplier_id', $supplier->id)
                    ->whereYear('created_at', now()->year)
                    ->sum('total_amount'),
                'pending_orders' => Purchase::where('supplier_id', $supplier->id)
                    ->pending()
                    ->count(),
                'overdue_deliveries' => Purchase::where('supplier_id', $supplier->id)
                    ->overdue()
                    ->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'supplier' => $supplier,
                    'statistics' => $stats,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener proveedor: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified supplier
     */
    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'type' => 'sometimes|in:individual,business',
                'first_name' => 'required_if:type,individual|string|max:255',
                'last_name' => 'required_if:type,individual|string|max:255',
                'business_name' => 'required_if:type,business|string|max:255',
                'contact_person' => 'nullable|string|max:255',
                'email' => 'nullable|email|unique:suppliers,email,' . $supplier->id,
                'phone' => 'nullable|string|max:20',
                'mobile' => 'nullable|string|max:20',
                'website' => 'nullable|url|max:255',
                'document_type' => 'sometimes|in:dpi,nit,pasaporte',
                'document_number' => 'sometimes|string|max:50|unique:suppliers,document_number,' . $supplier->id,
                'nit' => 'nullable|string|max:20',
                'tax_id' => 'nullable|string|max:50',
                'address' => 'nullable|string|max:500',
                'address_2' => 'nullable|string|max:500',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'postal_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'payment_terms' => 'nullable|in:contado,15_dias,30_dias,60_dias',
                'credit_limit' => 'nullable|numeric|min:0',
                'discount_percentage' => 'nullable|numeric|min:0|max:100',
                'delivery_time_days' => 'nullable|integer|min:1',
                'minimum_order_amount' => 'nullable|numeric|min:0',
                'quality_rating' => 'nullable|integer|min:1|max:5',
                'delivery_rating' => 'nullable|integer|min:1|max:5',
                'service_rating' => 'nullable|integer|min:1|max:5',
                'bank_name' => 'nullable|string|max:100',
                'bank_account' => 'nullable|string|max:50',
                'bank_account_type' => 'nullable|string|max:50',
                'notes' => 'nullable|string|max:1000',
                'internal_notes' => 'nullable|string|max:1000',
                'tags' => 'nullable|array',
                'is_active' => 'boolean',
                'is_preferred' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $supplierData = $validator->validated();
            $supplierData['updated_by'] = auth()->id();

            $supplier->update($supplierData);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Proveedor actualizado exitosamente',
                'data' => $supplier->load(['createdBy', 'updatedBy'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar proveedor: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified supplier
     */
    public function destroy(Supplier $supplier): JsonResponse
    {
        try {
            // Verificar si el proveedor tiene productos o compras
            if ($supplier->products()->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar el proveedor porque tiene productos asociados'
                ], 422);
            }

            if (Purchase::where('supplier_id', $supplier->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar el proveedor porque tiene órdenes de compra asociadas'
                ], 422);
            }

            $supplier->delete();

            return response()->json([
                'success' => true,
                'message' => 'Proveedor eliminado exitosamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar proveedor: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get supplier purchase history
     */
    public function purchaseHistory(Supplier $supplier, Request $request): JsonResponse
    {
        try {
            $query = Purchase::where('supplier_id', $supplier->id)
                           ->with(['items.product', 'user']);

            // Filtros de fecha
            if ($request->filled('from_date')) {
                $query->whereDate('order_date', '>=', $request->from_date);
            }

            if ($request->filled('to_date')) {
                $query->whereDate('order_date', '<=', $request->to_date);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            $purchases = $query->latest('order_date')->paginate($request->get('per_page', 10));

            return response()->json([
                'success' => true,
                'data' => $purchases
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener historial de compras: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get supplier products
     */
    public function products(Supplier $supplier, Request $request): JsonResponse
    {
        try {
            $query = $supplier->products()->with(['category']);

            if ($request->filled('search')) {
                $query->search($request->search);
            }

            if ($request->filled('category_id')) {
                $query->where('category_id', $request->category_id);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            $products = $query->paginate($request->get('per_page', 15));

            return response()->json([
                'success' => true,
                'data' => $products
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener productos del proveedor: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update supplier ratings
     */
    public function updateRating(Request $request, Supplier $supplier): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'quality_rating' => 'required|integer|min:1|max:5',
                'delivery_rating' => 'required|integer|min:1|max:5',
                'service_rating' => 'required|integer|min:1|max:5',
                'notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $supplier->updateRating(
                $request->quality_rating,
                $request->delivery_rating,
                $request->service_rating
            );

            // Agregar nota si se proporcionó
            if ($request->filled('notes')) {
                $supplier->update([
                    'internal_notes' => $supplier->internal_notes . "\n\n[" . now() . "] Calificación actualizada por " . auth()->user()->name . ": " . $request->notes,
                    'updated_by' => auth()->id(),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Calificación actualizada exitosamente',
                'data' => [
                    'quality_rating' => $supplier->quality_rating,
                    'delivery_rating' => $supplier->delivery_rating,
                    'service_rating' => $supplier->service_rating,
                    'average_rating' => $supplier->average_rating,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar calificación: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add payment to supplier debt
     */
    public function addPayment(Request $request, Supplier $supplier): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'amount' => 'required|numeric|min:0.01|max:' . $supplier->current_balance,
                'payment_method' => 'required|in:cash,transfer,check,card',
                'reference' => 'nullable|string|max:100',
                'notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            if ($supplier->current_balance <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'El proveedor no tiene deuda pendiente'
                ], 422);
            }

            DB::beginTransaction();

            // Crear el pago
            $payment = Payment::create([
                'type' => 'purchase_payment',
                'supplier_id' => $supplier->id,
                'amount' => $request->amount,
                'payment_method' => $request->payment_method,
                'reference_number' => $request->reference,
                'notes' => $request->notes,
                'status' => 'completed',
                'payment_date' => now(),
                'user_id' => auth()->id(),
            ]);

            // Actualizar balance del proveedor
            $supplier->payDebt($request->amount);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pago registrado exitosamente',
                'data' => [
                    'payment' => $payment,
                    'new_balance' => $supplier->fresh()->current_balance,
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar pago: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Search suppliers for quick selection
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

            $suppliers = Supplier::search($term)
                               ->active()
                               ->select(['id', 'uuid', 'code', 'first_name', 'last_name', 'business_name', 'type', 'email', 'phone'])
                               ->limit($limit)
                               ->get();

            $suppliers->each(function ($supplier) {
                $supplier->display_name = $supplier->display_name;
                $supplier->full_name = $supplier->full_name;
                $supplier->contact_info = $supplier->contact_info;
            });

            return response()->json([
                'success' => true,
                'data' => $suppliers
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error en búsqueda: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get suppliers statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_suppliers' => Supplier::count(),
                'active_suppliers' => Supplier::active()->count(),
                'inactive_suppliers' => Supplier::where('is_active', false)->count(),
                'preferred_suppliers' => Supplier::preferred()->count(),
                'individual_suppliers' => Supplier::individuals()->count(),
                'business_suppliers' => Supplier::businesses()->count(),
                'suppliers_with_debt' => Supplier::withDebt()->count(),
                'total_debt' => Supplier::sum('current_balance'),
                'average_quality_rating' => round(Supplier::avg('quality_rating'), 2),
                'average_delivery_rating' => round(Supplier::avg('delivery_rating'), 2),
                'average_service_rating' => round(Supplier::avg('service_rating'), 2),
                'new_suppliers_this_month' => Supplier::whereMonth('created_at', now()->month)
                                                   ->whereYear('created_at', now()->year)
                                                   ->count(),
                'top_suppliers' => Supplier::orderBy('total_purchases', 'desc')
                                         ->limit(5)
                                         ->select(['id', 'first_name', 'last_name', 'business_name', 'type', 'total_purchases', 'quality_rating', 'delivery_rating', 'service_rating'])
                                         ->get(),
                'suppliers_by_rating' => [
                    'excellent' => Supplier::topRated(5)->count(),
                    'good' => Supplier::topRated(4)->count(),
                    'average' => Supplier::topRated(3)->count(),
                    'poor' => Supplier::where('quality_rating', '<', 3)->count(),
                ],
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
}