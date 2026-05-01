<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Models\Tenant\PosSale;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenant']);
        $this->middleware('permission:customers.view')->only(['index', 'show']);
        $this->middleware('permission:customers.create')->only(['create', 'store']);
        $this->middleware('permission:customers.edit')->only(['edit', 'update']);
        $this->middleware('permission:customers.delete')->only(['destroy']);
    }

    /**
     * Display a listing of customers
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Customer::with(['createdBy', 'department'])
                           ->select([
                               'id', 'uuid', 'code', 'type', 'first_name', 'last_name', 
                               'business_name', 'email', 'phone', 'document_number', 'nit',
                               'credit_limit', 'current_balance', 'total_purchases', 
                               'last_purchase_date', 'is_active', 'created_at'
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

            if ($request->filled('has_credit')) {
                if ($request->boolean('has_credit')) {
                    $query->withCredit();
                } else {
                    $query->where('credit_limit', 0);
                }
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
            $query->orderBy($sortBy, $sortDirection);

            // Paginación
            $perPage = $request->get('per_page', 15);
            $customers = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $customers,
                'summary' => [
                    'total_customers' => Customer::count(),
                    'active_customers' => Customer::active()->count(),
                    'customers_with_credit' => Customer::withCredit()->count(),
                    'customers_with_debt' => Customer::withDebt()->count(),
                    'total_debt' => Customer::sum('current_balance'),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener clientes: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created customer
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'type' => 'required|in:individual,business',
                'first_name' => 'required_if:type,individual|string|max:255',
                'last_name' => 'required_if:type,individual|string|max:255',
                'business_name' => 'required_if:type,business|string|max:255',
                'email' => 'nullable|email|unique:customers,email',
                'phone' => 'nullable|string|max:20',
                'mobile' => 'nullable|string|max:20',
                'document_type' => 'required|in:dpi,nit,pasaporte',
                'document_number' => 'required|string|max:50|unique:customers,document_number',
                'nit' => 'nullable|string|max:20',
                'address' => 'nullable|string|max:500',
                'address_2' => 'nullable|string|max:500',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'postal_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'birth_date' => 'nullable|date',
                'gender' => 'nullable|in:M,F,other',
                'credit_limit' => 'nullable|numeric|min:0',
                'credit_days' => 'nullable|integer|min:0',
                'discount_percentage' => 'nullable|numeric|min:0|max:100',
                'price_list_id' => 'nullable|exists:price_lists,id',
                'payment_terms' => 'nullable|string|max:50',
                'tax_exempt' => 'boolean',
                'notes' => 'nullable|string|max:1000',
                'emergency_contact_name' => 'nullable|string|max:255',
                'emergency_contact_phone' => 'nullable|string|max:20',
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

            $customerData = $validator->validated();
            $customerData['created_by'] = auth()->id();

            $customer = Customer::create($customerData);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cliente creado exitosamente',
                'data' => $customer->load(['createdBy'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al crear cliente: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified customer
     */
    public function show(Customer $customer): JsonResponse
    {
        try {
            $customer->load([
                'createdBy',
                'updatedBy',
                'sales' => function ($query) {
                    $query->latest()->take(10);
                }
            ]);

            // Obtener estadísticas del cliente
            $stats = [
                'total_sales' => $customer->sales()->count(),
                'total_amount' => $customer->sales()->sum('total'),
                'average_sale' => $customer->sales()->avg('total') ?? 0,
                'last_sale_date' => $customer->sales()->latest()->value('created_at'),
                'sales_this_month' => $customer->sales()
                    ->whereMonth('created_at', now()->month)
                    ->whereYear('created_at', now()->year)
                    ->sum('total'),
                'sales_this_year' => $customer->sales()
                    ->whereYear('created_at', now()->year)
                    ->sum('total'),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'customer' => $customer,
                    'statistics' => $stats,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener cliente: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified customer
     */
    public function update(Request $request, Customer $customer): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'type' => 'sometimes|in:individual,business',
                'first_name' => 'required_if:type,individual|string|max:255',
                'last_name' => 'required_if:type,individual|string|max:255',
                'business_name' => 'required_if:type,business|string|max:255',
                'email' => 'nullable|email|unique:customers,email,' . $customer->id,
                'phone' => 'nullable|string|max:20',
                'mobile' => 'nullable|string|max:20',
                'document_type' => 'sometimes|in:dpi,nit,pasaporte',
                'document_number' => 'sometimes|string|max:50|unique:customers,document_number,' . $customer->id,
                'nit' => 'nullable|string|max:20',
                'address' => 'nullable|string|max:500',
                'address_2' => 'nullable|string|max:500',
                'city' => 'nullable|string|max:100',
                'state' => 'nullable|string|max:100',
                'postal_code' => 'nullable|string|max:20',
                'country' => 'nullable|string|max:100',
                'birth_date' => 'nullable|date',
                'gender' => 'nullable|in:M,F,other',
                'credit_limit' => 'nullable|numeric|min:0',
                'credit_days' => 'nullable|integer|min:0',
                'discount_percentage' => 'nullable|numeric|min:0|max:100',
                'price_list_id' => 'nullable|exists:price_lists,id',
                'payment_terms' => 'nullable|string|max:50',
                'tax_exempt' => 'boolean',
                'notes' => 'nullable|string|max:1000',
                'emergency_contact_name' => 'nullable|string|max:255',
                'emergency_contact_phone' => 'nullable|string|max:20',
                'tags' => 'nullable|array',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $customerData = $validator->validated();
            $customerData['updated_by'] = auth()->id();

            $customer->update($customerData);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Cliente actualizado exitosamente',
                'data' => $customer->load(['createdBy', 'updatedBy'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar cliente: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified customer
     */
    public function destroy(Customer $customer): JsonResponse
    {
        try {
            // Verificar si el cliente tiene ventas
            if ($customer->sales()->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar el cliente porque tiene ventas asociadas'
                ], 422);
            }

            $customer->delete();

            return response()->json([
                'success' => true,
                'message' => 'Cliente eliminado exitosamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar cliente: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get customer sales history
     */
    public function salesHistory(Customer $customer, Request $request): JsonResponse
    {
        try {
            $query = $customer->sales()->with(['items.product', 'user']);

            // Filtros de fecha
            if ($request->filled('from_date')) {
                $query->whereDate('created_at', '>=', $request->from_date);
            }

            if ($request->filled('to_date')) {
                $query->whereDate('created_at', '<=', $request->to_date);
            }

            $sales = $query->latest()->paginate($request->get('per_page', 10));

            return response()->json([
                'success' => true,
                'data' => $sales
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener historial de ventas: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Manage customer credit
     */
    public function updateCredit(Request $request, Customer $customer): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'credit_limit' => 'required|numeric|min:0',
                'credit_days' => 'required|integer|min:0',
                'notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $customer->update([
                'credit_limit' => $request->credit_limit,
                'credit_days' => $request->credit_days,
                'notes' => $customer->notes . "\n\n[" . now() . "] Crédito actualizado por " . auth()->user()->name . ": " . $request->notes,
                'updated_by' => auth()->id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Límite de crédito actualizado exitosamente',
                'data' => [
                    'credit_limit' => $customer->credit_limit,
                    'current_balance' => $customer->current_balance,
                    'available_credit' => $customer->available_credit,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar crédito: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add payment to customer debt
     */
    public function addPayment(Request $request, Customer $customer): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'amount' => 'required|numeric|min:0.01|max:' . $customer->current_balance,
                'payment_method' => 'required|in:cash,transfer,check,card,mobile',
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

            if ($customer->current_balance <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'El cliente no tiene deuda pendiente'
                ], 422);
            }

            DB::beginTransaction();

            // Crear el pago
            $payment = $customer->payments()->create([
                'type' => 'customer_payment',
                'amount' => $request->amount,
                'payment_method' => $request->payment_method,
                'reference_number' => $request->reference,
                'notes' => $request->notes,
                'status' => 'completed',
                'payment_date' => now(),
                'user_id' => auth()->id(),
            ]);

            // Actualizar balance del cliente
            $customer->payDebt($request->amount);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pago registrado exitosamente',
                'data' => [
                    'payment' => $payment,
                    'new_balance' => $customer->fresh()->current_balance,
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
     * Search customers for quick selection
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

            $customers = Customer::search($term)
                              ->active()
                              ->select(['id', 'uuid', 'code', 'first_name', 'last_name', 'business_name', 'type', 'email', 'phone'])
                              ->limit($limit)
                              ->get();

            $customers->each(function ($customer) {
                $customer->display_name = $customer->display_name;
                $customer->full_name = $customer->full_name;
            });

            return response()->json([
                'success' => true,
                'data' => $customers
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error en búsqueda: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get customers statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_customers' => Customer::count(),
                'active_customers' => Customer::active()->count(),
                'inactive_customers' => Customer::where('is_active', false)->count(),
                'individual_customers' => Customer::individuals()->count(),
                'business_customers' => Customer::businesses()->count(),
                'customers_with_credit' => Customer::withCredit()->count(),
                'customers_with_debt' => Customer::withDebt()->count(),
                'total_debt' => Customer::sum('current_balance'),
                'total_credit_limit' => Customer::sum('credit_limit'),
                'new_customers_this_month' => Customer::whereMonth('created_at', now()->month)
                                                   ->whereYear('created_at', now()->year)
                                                   ->count(),
                'top_customers' => Customer::orderBy('total_purchases', 'desc')
                                         ->limit(5)
                                         ->select(['id', 'first_name', 'last_name', 'business_name', 'type', 'total_purchases'])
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
}