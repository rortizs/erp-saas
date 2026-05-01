<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Purchase;
use App\Models\Tenant\PurchaseDetail;
use App\Models\Tenant\Supplier;
use App\Models\Tenant\Product;
use App\Models\Tenant\Inventory;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PurchaseController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'tenant']);
        $this->middleware('permission:purchase.view')->only(['index', 'show', 'reports']);
        $this->middleware('permission:purchase.create')->only(['store']);
        $this->middleware('permission:purchase.edit')->only(['update']);
        $this->middleware('permission:purchase.approve')->only(['approve', 'reject']);
        $this->middleware('permission:purchase.receive')->only(['receive', 'partialReceive']);
        $this->middleware('permission:purchase.reports')->only(['reports', 'supplierReport']);
    }

    /**
     * Display a listing of purchases
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Purchase::with(['supplier', 'user', 'approvedBy'])
                           ->select([
                               'id', 'uuid', 'purchase_number', 'status', 'type',
                               'supplier_id', 'user_id', 'approved_by',
                               'subtotal', 'tax_amount', 'discount_amount', 'total_amount',
                               'purchase_date', 'expected_date', 'received_date',
                               'approved_at', 'created_at'
                           ]);

            // Filtros
            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('purchase_number', 'LIKE', '%' . $request->search . '%')
                      ->orWhereHas('supplier', function ($sq) use ($request) {
                          $sq->where('name', 'LIKE', '%' . $request->search . '%')
                            ->orWhere('company_name', 'LIKE', '%' . $request->search . '%');
                      });
                });
            }

            if ($request->filled('status')) {
                $query->byStatus($request->status);
            }

            if ($request->filled('type')) {
                $query->byType($request->type);
            }

            if ($request->filled('supplier_id')) {
                $query->bySupplier($request->supplier_id);
            }

            if ($request->filled('from_date')) {
                $query->whereDate('purchase_date', '>=', $request->from_date);
            }

            if ($request->filled('to_date')) {
                $query->whereDate('purchase_date', '<=', $request->to_date);
            }

            if ($request->filled('pending_approval')) {
                if ($request->boolean('pending_approval')) {
                    $query->pendingApproval();
                }
            }

            if ($request->filled('pending_receive')) {
                if ($request->boolean('pending_receive')) {
                    $query->pendingReceive();
                }
            }

            // Ordenamiento
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');
            $query->orderBy($sortBy, $sortDirection);

            // Paginación
            $perPage = $request->get('per_page', 15);
            $purchases = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $purchases,
                'summary' => [
                    'total_purchases' => Purchase::count(),
                    'pending_approval' => Purchase::pendingApproval()->count(),
                    'pending_receive' => Purchase::pendingReceive()->count(),
                    'completed_purchases' => Purchase::completed()->count(),
                    'total_amount_pending' => Purchase::pendingApproval()->sum('total_amount'),
                    'purchases_this_month' => Purchase::whereMonth('purchase_date', now()->month)->count(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener compras: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created purchase
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'supplier_id' => 'required|exists:suppliers,id',
                'type' => 'required|in:order,direct,return',
                'purchase_date' => 'required|date',
                'expected_date' => 'nullable|date|after_or_equal:purchase_date',
                'payment_terms' => 'nullable|string|max:100',
                'payment_method' => 'nullable|string|max:50',
                'currency' => 'nullable|string|size:3',
                'exchange_rate' => 'nullable|numeric|min:0',
                'discount_type' => 'nullable|in:percentage,fixed',
                'discount_amount' => 'nullable|numeric|min:0',
                'tax_rate' => 'nullable|numeric|min:0|max:100',
                'notes' => 'nullable|string|max:1000',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.unit_cost' => 'required|numeric|min:0',
                'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
                'items.*.discount_amount' => 'nullable|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $supplier = Supplier::find($request->supplier_id);

            DB::beginTransaction();

            // Crear la compra
            $purchaseData = $validator->validated();
            $purchaseData['user_id'] = auth()->id();
            $purchaseData['currency'] = $purchaseData['currency'] ?? 'GTQ';
            $purchaseData['exchange_rate'] = $purchaseData['exchange_rate'] ?? 1;
            
            $purchase = Purchase::create($purchaseData);

            $subtotal = 0;
            $taxAmount = 0;

            // Crear detalles de compra
            foreach ($request->items as $item) {
                $product = Product::find($item['product_id']);
                
                $itemTaxRate = $item['tax_rate'] ?? $purchase->tax_rate ?? 0;
                $itemDiscount = $item['discount_amount'] ?? 0;
                
                $lineTotal = ($item['quantity'] * $item['unit_cost']) - $itemDiscount;
                $lineTax = $lineTotal * ($itemTaxRate / 100);
                
                PurchaseDetail::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'quantity_received' => 0,
                    'unit_cost' => $item['unit_cost'],
                    'tax_rate' => $itemTaxRate,
                    'discount_amount' => $itemDiscount,
                    'line_total' => $lineTotal + $lineTax,
                ]);
                
                $subtotal += $lineTotal;
                $taxAmount += $lineTax;
            }

            // Calcular descuento general
            $generalDiscount = 0;
            if ($purchase->discount_amount > 0) {
                if ($purchase->discount_type === 'percentage') {
                    $generalDiscount = $subtotal * ($purchase->discount_amount / 100);
                } else {
                    $generalDiscount = $purchase->discount_amount;
                }
            }

            // Actualizar totales
            $purchase->update([
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'discount_amount' => $generalDiscount,
                'total_amount' => $subtotal + $taxAmount - $generalDiscount,
            ]);

            // Si es compra directa, marcar como aprobada automáticamente
            if ($purchase->type === 'direct' && $purchase->total_amount <= config('purchase.auto_approve_limit', 1000)) {
                $purchase->approve(auth()->id());
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Compra creada exitosamente',
                'data' => $purchase->load(['supplier', 'details.product', 'user'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al crear compra: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified purchase
     */
    public function show(Purchase $purchase): JsonResponse
    {
        try {
            $purchase->load([
                'supplier',
                'user',
                'approvedBy',
                'details.product.category',
                'receivedItems'
            ]);

            return response()->json([
                'success' => true,
                'data' => $purchase
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener compra: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified purchase
     */
    public function update(Request $request, Purchase $purchase): JsonResponse
    {
        try {
            if (!$purchase->canBeUpdated()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta compra no puede ser modificada'
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'supplier_id' => 'sometimes|exists:suppliers,id',
                'expected_date' => 'sometimes|date|after_or_equal:purchase_date',
                'payment_terms' => 'sometimes|string|max:100',
                'payment_method' => 'sometimes|string|max:50',
                'notes' => 'sometimes|string|max:1000',
                'items' => 'sometimes|array|min:1',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.unit_cost' => 'required|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            // Actualizar compra
            $purchaseData = $validator->validated();
            unset($purchaseData['items']); // Los items se actualizan por separado
            $purchase->update($purchaseData);

            // Si se enviaron items, actualizarlos
            if ($request->has('items')) {
                // Eliminar items existentes
                $purchase->details()->delete();

                $subtotal = 0;
                $taxAmount = 0;

                // Crear nuevos items
                foreach ($request->items as $item) {
                    $itemTaxRate = $item['tax_rate'] ?? $purchase->tax_rate ?? 0;
                    $itemDiscount = $item['discount_amount'] ?? 0;
                    
                    $lineTotal = ($item['quantity'] * $item['unit_cost']) - $itemDiscount;
                    $lineTax = $lineTotal * ($itemTaxRate / 100);
                    
                    PurchaseDetail::create([
                        'purchase_id' => $purchase->id,
                        'product_id' => $item['product_id'],
                        'quantity' => $item['quantity'],
                        'quantity_received' => 0,
                        'unit_cost' => $item['unit_cost'],
                        'tax_rate' => $itemTaxRate,
                        'discount_amount' => $itemDiscount,
                        'line_total' => $lineTotal + $lineTax,
                    ]);
                    
                    $subtotal += $lineTotal;
                    $taxAmount += $lineTax;
                }

                // Recalcular totales
                $generalDiscount = 0;
                if ($purchase->discount_amount > 0) {
                    if ($purchase->discount_type === 'percentage') {
                        $generalDiscount = $subtotal * ($purchase->discount_amount / 100);
                    } else {
                        $generalDiscount = $purchase->discount_amount;
                    }
                }

                $purchase->update([
                    'subtotal' => $subtotal,
                    'tax_amount' => $taxAmount,
                    'total_amount' => $subtotal + $taxAmount - $generalDiscount,
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Compra actualizada exitosamente',
                'data' => $purchase->fresh(['supplier', 'details.product', 'user'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar compra: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve a purchase
     */
    public function approve(Request $request, Purchase $purchase): JsonResponse
    {
        try {
            if (!$purchase->canBeApproved()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta compra no puede ser aprobada'
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $purchase->approve(auth()->id(), $request->notes);

            return response()->json([
                'success' => true,
                'message' => 'Compra aprobada exitosamente',
                'data' => $purchase->fresh(['approvedBy'])
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al aprobar compra: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject a purchase
     */
    public function reject(Request $request, Purchase $purchase): JsonResponse
    {
        try {
            if (!$purchase->canBeRejected()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta compra no puede ser rechazada'
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'reason' => 'required|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $purchase->reject(auth()->id(), $request->reason);

            return response()->json([
                'success' => true,
                'message' => 'Compra rechazada exitosamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al rechazar compra: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Receive purchased items (complete receipt)
     */
    public function receive(Request $request, Purchase $purchase): JsonResponse
    {
        try {
            if (!$purchase->canBeReceived()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta compra no puede ser recibida'
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'received_date' => 'nullable|date',
                'notes' => 'nullable|string|max:500',
                'create_inventory_movements' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $receivedDate = $request->received_date ?? now();
            $createInventoryMovements = $request->boolean('create_inventory_movements', true);

            // Marcar todos los items como recibidos
            foreach ($purchase->details as $detail) {
                $detail->update([
                    'quantity_received' => $detail->quantity,
                    'received_at' => $receivedDate,
                ]);

                // Crear movimiento de inventario si está habilitado
                if ($createInventoryMovements && $detail->product->manage_inventory) {
                    Inventory::create([
                        'type' => 'in',
                        'product_id' => $detail->product_id,
                        'quantity' => $detail->quantity,
                        'unit_cost' => $detail->unit_cost,
                        'total_cost' => $detail->quantity * $detail->unit_cost,
                        'reason' => 'Recepción de compra: ' . $purchase->purchase_number,
                        'supplier_id' => $purchase->supplier_id,
                        'user_id' => auth()->id(),
                        'reference_number' => $purchase->purchase_number,
                        'status' => 'completed',
                        'completed_at' => $receivedDate,
                    ]);
                }
            }

            // Actualizar estado de la compra
            $purchase->update([
                'status' => 'received',
                'received_date' => $receivedDate,
                'notes' => $purchase->notes . ($request->notes ? "\n\nNotas de recepción: " . $request->notes : ''),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Compra recibida exitosamente',
                'data' => $purchase->fresh(['details.product'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al recibir compra: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Partial receipt of purchased items
     */
    public function partialReceive(Request $request, Purchase $purchase): JsonResponse
    {
        try {
            if (!$purchase->canBeReceived()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta compra no puede ser recibida'
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'items' => 'required|array|min:1',
                'items.*.detail_id' => 'required|exists:purchase_details,id',
                'items.*.quantity_received' => 'required|numeric|min:0.01',
                'received_date' => 'nullable|date',
                'notes' => 'nullable|string|max:500',
                'create_inventory_movements' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            $receivedDate = $request->received_date ?? now();
            $createInventoryMovements = $request->boolean('create_inventory_movements', true);

            foreach ($request->items as $item) {
                $detail = PurchaseDetail::find($item['detail_id']);
                
                if ($detail->purchase_id !== $purchase->id) {
                    continue;
                }

                $quantityToReceive = min($item['quantity_received'], $detail->quantity - $detail->quantity_received);
                
                if ($quantityToReceive > 0) {
                    $detail->update([
                        'quantity_received' => $detail->quantity_received + $quantityToReceive,
                        'received_at' => $receivedDate,
                    ]);

                    // Crear movimiento de inventario
                    if ($createInventoryMovements && $detail->product->manage_inventory) {
                        Inventory::create([
                            'type' => 'in',
                            'product_id' => $detail->product_id,
                            'quantity' => $quantityToReceive,
                            'unit_cost' => $detail->unit_cost,
                            'total_cost' => $quantityToReceive * $detail->unit_cost,
                            'reason' => 'Recepción parcial de compra: ' . $purchase->purchase_number,
                            'supplier_id' => $purchase->supplier_id,
                            'user_id' => auth()->id(),
                            'reference_number' => $purchase->purchase_number,
                            'status' => 'completed',
                            'completed_at' => $receivedDate,
                        ]);
                    }
                }
            }

            // Verificar si la compra está completamente recibida
            $totalQuantity = $purchase->details()->sum('quantity');
            $totalReceived = $purchase->details()->sum('quantity_received');

            if ($totalReceived >= $totalQuantity) {
                $purchase->update([
                    'status' => 'received',
                    'received_date' => $receivedDate,
                ]);
            } else {
                $purchase->update([
                    'status' => 'partially_received',
                ]);
            }

            if ($request->notes) {
                $purchase->update([
                    'notes' => $purchase->notes . "\n\nNotas de recepción parcial: " . $request->notes
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Recepción parcial registrada exitosamente',
                'data' => [
                    'purchase' => $purchase->fresh(),
                    'received_percentage' => round(($totalReceived / $totalQuantity) * 100, 2)
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error en recepción parcial: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Cancel a purchase
     */
    public function cancel(Request $request, Purchase $purchase): JsonResponse
    {
        try {
            if (!$purchase->canBeCancelled()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta compra no puede ser cancelada'
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'reason' => 'required|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $purchase->cancel(auth()->id(), $request->reason);

            return response()->json([
                'success' => true,
                'message' => 'Compra cancelada exitosamente'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al cancelar compra: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Purchase statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_purchases' => Purchase::count(),
                'purchases_this_month' => Purchase::whereMonth('purchase_date', now()->month)->count(),
                'purchases_today' => Purchase::whereDate('purchase_date', today())->count(),
                'pending_approval' => Purchase::pendingApproval()->count(),
                'pending_receive' => Purchase::pendingReceive()->count(),
                'total_amount_this_month' => Purchase::whereMonth('purchase_date', now()->month)
                    ->where('status', '!=', 'cancelled')
                    ->sum('total_amount'),
                'purchases_by_status' => Purchase::selectRaw('status, COUNT(*) as count')
                    ->groupBy('status')
                    ->pluck('count', 'status'),
                'top_suppliers' => Purchase::join('suppliers', 'purchases.supplier_id', '=', 'suppliers.id')
                    ->selectRaw('suppliers.name, COUNT(*) as purchase_count, SUM(purchases.total_amount) as total_amount')
                    ->whereMonth('purchases.purchase_date', now()->month)
                    ->groupBy('suppliers.id', 'suppliers.name')
                    ->orderByDesc('total_amount')
                    ->limit(5)
                    ->get(),
                'average_order_value' => Purchase::where('status', '!=', 'cancelled')->avg('total_amount') ?? 0,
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
     * Supplier purchase report
     */
    public function supplierReport(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'supplier_id' => 'nullable|exists:suppliers,id',
                'from_date' => 'required|date',
                'to_date' => 'required|date|after_or_equal:from_date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors()
                ], 422);
            }

            $query = Purchase::with(['supplier'])
                           ->whereBetween('purchase_date', [$request->from_date, $request->to_date])
                           ->where('status', '!=', 'cancelled');

            if ($request->filled('supplier_id')) {
                $query->bySupplier($request->supplier_id);
            }

            $purchases = $query->get();

            // Agrupar por proveedor
            $supplierData = $purchases->groupBy('supplier_id')->map(function ($group) {
                $supplier = $group->first()->supplier;
                return [
                    'supplier' => $supplier,
                    'purchase_count' => $group->count(),
                    'total_amount' => $group->sum('total_amount'),
                    'average_order_value' => $group->avg('total_amount'),
                    'purchases' => $group->map(function ($purchase) {
                        return $purchase->only(['uuid', 'purchase_number', 'purchase_date', 'total_amount', 'status']);
                    })
                ];
            })->values();

            $totals = [
                'total_purchases' => $purchases->count(),
                'total_amount' => $purchases->sum('total_amount'),
                'unique_suppliers' => $purchases->unique('supplier_id')->count(),
                'average_order_value' => $purchases->avg('total_amount'),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'period' => [
                        'from' => $request->from_date,
                        'to' => $request->to_date,
                    ],
                    'totals' => $totals,
                    'suppliers' => $supplierData,
                    'generated_at' => now(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al generar reporte: ' . $e->getMessage()
            ], 500);
        }
    }
}