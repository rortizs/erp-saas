<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessFelJob;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Inventory;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\InvoiceItem;
use App\Models\Tenant\PosSale;
use App\Models\Tenant\PosSalesItem;
use App\Models\Tenant\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * PosController — Punto de Venta (Caja)
 *
 * Flujo principal (replicado del legacy caja.php):
 *   1.  GET  /pos/products   → catálogo rápido para buscar productos
 *   2.  GET  /pos/customers  → búsqueda rápida de clientes
 *   3.  POST /pos/sales      → cerrar venta: descuenta inventario, crea PosSale + Invoice + ProcessFelJob
 *   4.  GET  /pos/sales      → historial de ventas del día (con filtros)
 *   5.  GET  /pos/sales/{id} → detalle de una venta
 *   6.  POST /pos/sales/{id}/cancel → anular venta (restaura inventario)
 *   7.  GET  /pos/statistics → resumen de caja para cierre de turno
 */
class PosController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:tenant_sanctum']);
        $this->middleware('permission:pos.view')->only(['sales', 'show', 'statistics']);
        $this->middleware('permission:pos.sell')->only(['store']);
        $this->middleware('permission:pos.cancel')->only(['cancel']);
        $this->middleware('permission:pos.products')->only(['products']);
        $this->middleware('permission:pos.customers')->only(['customers']);
    }

    // =========================================================================
    // CATÁLOGO DE PRODUCTOS
    // =========================================================================

    /**
     * GET /pos/products
     *
     * Retorna productos activos con stock > 0, optimizados para búsqueda rápida en caja.
     * Filtrables por: search (nombre/código), category_id.
     */
    public function products(Request $request): JsonResponse
    {
        try {
            $query = Product::query()
                ->with(['category:id,name'])
                ->select([
                    'id', 'name', 'sku', 'barcode', 'description',
                    'sale_price', 'cost_price', 'tax_rate',
                    'category_id', 'unit_of_measure', 'status',
                ])
                ->where('status', 'active')
                ->where('stock_quantity', '>', 0);

            if ($request->filled('search')) {
                $term = $request->search;
                $query->where(function ($q) use ($term) {
                    $q->where('name', 'LIKE', "%{$term}%")
                      ->orWhere('sku', 'LIKE', "%{$term}%")
                      ->orWhere('barcode', 'LIKE', "%{$term}%");
                });
            }

            if ($request->filled('category_id')) {
                $query->where('category_id', $request->category_id);
            }

            $products = $query->orderBy('name')->limit(100)->get();

            return response()->json([
                'data'    => $products,
                'total'   => $products->count(),
                'tenant'  => tenant('id'),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Error al obtener productos.', 'error' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // CLIENTES
    // =========================================================================

    /**
     * GET /pos/customers
     *
     * Búsqueda rápida de clientes por nombre o NIT.
     * Si no hay búsqueda, retorna los 20 clientes más recientes.
     */
    public function customers(Request $request): JsonResponse
    {
        try {
            $query = Customer::query()
                ->select(['id', 'first_name', 'last_name', 'nit', 'email', 'phone', 'address', 'credit_balance'])
                ->where('status', 'active');

            if ($request->filled('search')) {
                $term = $request->search;
                $query->where(function ($q) use ($term) {
                    $q->where('first_name', 'LIKE', "%{$term}%")
                      ->orWhere('last_name',  'LIKE', "%{$term}%")
                      ->orWhere('nit',        'LIKE', "%{$term}%")
                      ->orWhere('email',      'LIKE', "%{$term}%");
                });
            }

            $customers = $query->orderBy('first_name')->limit(50)->get();

            return response()->json([
                'data'   => $customers,
                'total'  => $customers->count(),
                'tenant' => tenant('id'),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Error al obtener clientes.', 'error' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // CERRAR VENTA (CORE)
    // =========================================================================

    /**
     * POST /pos/sales
     *
     * Crea una venta POS completa:
     *   - Valida stock para cada ítem
     *   - Descuenta inventario
     *   - Crea PosSale + PosSalesItems
     *   - Crea Invoice + InvoiceItems (para FEL)
     *   - Despacha ProcessFelJob (async)
     *
     * Body esperado:
     * {
     *   "customer_id": 1,              // opcional — si no viene, CF (consumidor final)
     *   "payment_method": "cash",      // cash | card | transfer | mixed
     *   "paid_amount": 150.00,
     *   "discount_percentage": 0,
     *   "notes": "",
     *   "items": [
     *     { "product_id": 5, "quantity": 2, "unit_price": 50.00, "discount": 0 }
     *   ]
     * }
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'items'                    => 'required|array|min:1',
            'items.*.product_id'       => 'required|integer|exists:products,id',
            'items.*.quantity'         => 'required|numeric|min:0.01',
            'items.*.unit_price'       => 'required|numeric|min:0',
            'items.*.discount'         => 'nullable|numeric|min:0|max:100',
            'payment_method'           => 'required|in:cash,card,transfer,mixed',
            'paid_amount'              => 'required|numeric|min:0',
            'customer_id'              => 'nullable|integer|exists:customers,id',
            'discount_percentage'      => 'nullable|numeric|min:0|max:100',
            'notes'                    => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos.', 'errors' => $validator->errors()], 422);
        }

        DB::beginTransaction();
        try {
            $items              = $request->items;
            $discountPercentage = $request->discount_percentage ?? 0;
            $customer           = $request->customer_id
                ? Customer::find($request->customer_id)
                : null;

            // --- 1. Validar stock antes de tocar nada ---
            foreach ($items as $item) {
                $product = Product::lockForUpdate()->find($item['product_id']);
                if (!$product) {
                    DB::rollBack();
                    return response()->json(['message' => "Producto ID {$item['product_id']} no encontrado."], 404);
                }
                if ($product->stock_quantity < $item['quantity']) {
                    DB::rollBack();
                    return response()->json([
                        'message' => "Stock insuficiente para '{$product->name}'. Disponible: {$product->stock_quantity}.",
                    ], 422);
                }
            }

            // --- 2. Calcular totales ---
            $subtotal = 0;
            foreach ($items as $item) {
                $lineTotal  = $item['unit_price'] * $item['quantity'];
                $lineDiscount = isset($item['discount']) ? ($lineTotal * $item['discount'] / 100) : 0;
                $subtotal += ($lineTotal - $lineDiscount);
            }

            if ($discountPercentage > 0) {
                $discountAmount = $subtotal * $discountPercentage / 100;
                $subtotal -= $discountAmount;
            } else {
                $discountAmount = 0;
            }

            // IVA incluido en precio (Guatemala: precio ya incluye 12% IVA)
            $gravable   = round($subtotal / 1.12, 2);
            $taxAmount  = round($subtotal - $gravable, 2);
            $total      = $subtotal;
            $change     = max(0, $request->paid_amount - $total);

            // --- 3. Crear PosSale ---
            $posSale = PosSale::create([
                'sale_number'         => $this->generateSaleNumber(),
                'sale_date'           => now(),
                'customer_id'         => $customer?->id,
                'user_id'             => auth()->id(),
                'subtotal'            => $gravable,
                'tax_amount'          => $taxAmount,
                'discount_amount'     => $discountAmount,
                'discount_percentage' => $discountPercentage,
                'total_amount'        => $total,
                'paid_amount'         => $request->paid_amount,
                'change_amount'       => $change,
                'payment_method'      => $request->payment_method,
                'status'              => 'completed',
                'sale_type'           => 'direct',
                'is_invoiced'         => false,
                'notes'               => $request->notes,
            ]);

            // --- 4. Crear ítems y descontar inventario ---
            foreach ($items as $item) {
                $product    = Product::find($item['product_id']);
                $lineTotal  = $item['unit_price'] * $item['quantity'];
                $lineDiscount = isset($item['discount']) ? ($lineTotal * $item['discount'] / 100) : 0;

                PosSalesItem::create([
                    'pos_sale_id'  => $posSale->id,
                    'product_id'   => $product->id,
                    'product_name' => $product->name,
                    'sku'          => $product->sku,
                    'quantity'     => $item['quantity'],
                    'unit_price'   => $item['unit_price'],
                    'discount'     => $item['discount'] ?? 0,
                    'subtotal'     => $lineTotal - $lineDiscount,
                ]);

                // Descontar stock
                $product->decrement('stock_quantity', $item['quantity']);

                // Actualizar Inventory si existe
                Inventory::where('product_id', $product->id)->decrement('quantity', $item['quantity']);
            }

            // --- 5. Crear Invoice para FEL ---
            $invoice = Invoice::create([
                'uuid'                => Str::uuid(),
                'invoice_number'      => $this->generateInvoiceNumber(),
                'status'              => 'sent',
                'type'                => 'invoice',
                'customer_id'         => $customer?->id,
                'pos_sale_id'         => $posSale->id,
                'user_id'             => auth()->id(),
                'issue_date'          => now(),
                'due_date'            => now(),
                'payment_terms'       => 'immediate',
                'currency'            => 'GTQ',
                'exchange_rate'       => 1.0,
                'subtotal'            => $gravable,
                'tax_amount'          => $taxAmount,
                'tax_percentage'      => 12.00,
                'total_amount'        => $total,
                'paid_amount'         => $total,
                'balance_due'         => 0,
                'discount_amount'     => $discountAmount,
                'discount_percentage' => $discountPercentage,
                'customer_name'       => $customer?->full_name ?? 'Consumidor Final',
                'customer_nit'        => $customer?->nit ?? 'CF',
                'customer_email'      => $customer?->email,
                'notes'               => $request->notes,
            ]);

            // Crear InvoiceItems
            foreach ($items as $item) {
                $product   = Product::find($item['product_id']);
                $lineTotal = $item['unit_price'] * $item['quantity'];
                $lineDiscount = isset($item['discount']) ? ($lineTotal * $item['discount'] / 100) : 0;

                InvoiceItem::create([
                    'invoice_id'   => $invoice->id,
                    'product_id'   => $product->id,
                    'description'  => $product->name,
                    'quantity'     => $item['quantity'],
                    'unit_price'   => $item['unit_price'],
                    'discount'     => $item['discount'] ?? 0,
                    'subtotal'     => $lineTotal - $lineDiscount,
                    'tax_rate'     => $product->tax_rate ?? 12.00,
                ]);
            }

            // Marcar PosSale como facturada
            $posSale->update(['is_invoiced' => true, 'invoice_number' => $invoice->invoice_number]);

            // --- 6. Despachar FEL async ---
            ProcessFelJob::dispatch($invoice->id, tenant('id'));

            DB::commit();

            return response()->json([
                'message'  => 'Venta registrada exitosamente.',
                'sale'     => $posSale->load('items'),
                'invoice'  => $invoice->only(['id', 'invoice_number', 'total_amount', 'status', 'fel_uuid']),
                'change'   => $change,
                'tenant'   => tenant('id'),
            ], 201);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al procesar la venta.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    // =========================================================================
    // HISTORIAL DE VENTAS
    // =========================================================================

    /**
     * GET /pos/sales
     *
     * Historial paginado con filtros: date, status, payment_method, search.
     * Por defecto retorna las ventas del día.
     */
    public function sales(Request $request): JsonResponse
    {
        try {
            $query = PosSale::with(['customer:id,first_name,last_name,nit', 'items'])
                ->select([
                    'id', 'sale_number', 'sale_date', 'customer_id',
                    'total_amount', 'paid_amount', 'change_amount',
                    'payment_method', 'status', 'is_invoiced', 'invoice_number',
                    'user_id', 'created_at',
                ])
                ->orderByDesc('sale_date');

            // Por defecto: ventas de hoy
            if (!$request->filled('date_from') && !$request->filled('date_to')) {
                $query->whereDate('sale_date', today());
            }

            if ($request->filled('date_from')) {
                $query->whereDate('sale_date', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->whereDate('sale_date', '<=', $request->date_to);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('payment_method')) {
                $query->where('payment_method', $request->payment_method);
            }

            if ($request->filled('search')) {
                $term = $request->search;
                $query->where(function ($q) use ($term) {
                    $q->where('sale_number', 'LIKE', "%{$term}%")
                      ->orWhere('invoice_number', 'LIKE', "%{$term}%")
                      ->orWhereHas('customer', fn ($cq) =>
                          $cq->where('first_name', 'LIKE', "%{$term}%")
                             ->orWhere('nit', 'LIKE', "%{$term}%")
                      );
                });
            }

            $perPage = min($request->get('per_page', 20), 100);
            $sales   = $query->paginate($perPage);

            return response()->json($sales);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Error al obtener ventas.', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /pos/sales/{id}
     *
     * Detalle completo de una venta, incluyendo invoice FEL asociado.
     */
    public function show(int $id): JsonResponse
    {
        try {
            $sale = PosSale::with([
                'customer:id,first_name,last_name,nit,email,phone',
                'items.product:id,name,sku',
                'user:id,name',
            ])->findOrFail($id);

            // Buscar invoice FEL asociado
            $invoice = Invoice::where('pos_sale_id', $id)
                ->select(['id', 'invoice_number', 'status', 'fel_uuid', 'fel_authorized_at', 'fel_series', 'fel_number', 'total_amount'])
                ->first();

            return response()->json([
                'data'    => $sale,
                'invoice' => $invoice,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['message' => 'Venta no encontrada.'], 404);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Error al obtener la venta.', 'error' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // ANULAR VENTA
    // =========================================================================

    /**
     * POST /pos/sales/{id}/cancel
     *
     * Anula una venta: restaura el stock y cancela el invoice.
     * Solo se pueden anular ventas del mismo día (política del legacy).
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|min:5|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Se requiere motivo de anulación.', 'errors' => $validator->errors()], 422);
        }

        DB::beginTransaction();
        try {
            $sale = PosSale::with('items')->findOrFail($id);

            if ($sale->status === 'cancelled') {
                return response()->json(['message' => 'La venta ya está anulada.'], 422);
            }

            // Solo ventas del día pueden anularse (regla del legacy)
            if (!$sale->sale_date->isToday()) {
                return response()->json(['message' => 'Solo se pueden anular ventas del día en curso.'], 422);
            }

            // Restaurar inventario
            foreach ($sale->items as $item) {
                if ($item->product_id) {
                    Product::where('id', $item->product_id)->increment('stock_quantity', $item->quantity);
                    Inventory::where('product_id', $item->product_id)->increment('quantity', $item->quantity);
                }
            }

            // Cancelar la venta
            $sale->update([
                'status'               => 'cancelled',
                'cancelled_by'         => auth()->id(),
                'cancelled_at'         => now(),
                'cancellation_reason'  => $request->reason,
            ]);

            // Cancelar invoice si existe
            $invoice = Invoice::where('pos_sale_id', $id)->first();
            if ($invoice) {
                $invoice->cancel($request->reason);
            }

            DB::commit();

            return response()->json(['message' => 'Venta anulada exitosamente.', 'sale_number' => $sale->sale_number]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            DB::rollBack();
            return response()->json(['message' => 'Venta no encontrada.'], 404);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['message' => 'Error al anular la venta.', 'error' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // ESTADÍSTICAS / CIERRE DE TURNO
    // =========================================================================

    /**
     * GET /pos/statistics
     *
     * Resumen de caja para cierre de turno o consulta rápida.
     * Por defecto: día actual.
     */
    public function statistics(Request $request): JsonResponse
    {
        try {
            $date = $request->get('date', today()->toDateString());

            $sales = PosSale::whereDate('sale_date', $date)
                ->where('status', 'completed')
                ->get(['total_amount', 'paid_amount', 'payment_method', 'is_invoiced']);

            $totalSales    = $sales->count();
            $totalRevenue  = $sales->sum('total_amount');
            $totalInvoiced = $sales->where('is_invoiced', true)->count();

            $byPaymentMethod = $sales->groupBy('payment_method')->map(fn ($g) => [
                'count'  => $g->count(),
                'total'  => $g->sum('total_amount'),
            ]);

            $felPending = Invoice::whereDate('created_at', $date)
                ->whereNull('fel_uuid')
                ->where('status', 'sent')
                ->count();

            return response()->json([
                'date'             => $date,
                'total_sales'      => $totalSales,
                'total_revenue'    => number_format($totalRevenue, 2),
                'total_invoiced'   => $totalInvoiced,
                'fel_pending'      => $felPending,
                'by_payment_method'=> $byPaymentMethod,
                'tenant'           => tenant('id'),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Error al obtener estadísticas.', 'error' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // HELPERS PRIVADOS
    // =========================================================================

    private function generateSaleNumber(): string
    {
        $prefix = 'POS';
        $date   = now()->format('Ymd');
        $last   = PosSale::whereDate('created_at', today())
            ->orderByDesc('id')
            ->value('sale_number');

        if ($last) {
            $seq = (int) substr($last, -4) + 1;
        } else {
            $seq = 1;
        }

        return "{$prefix}-{$date}-" . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    private function generateInvoiceNumber(): string
    {
        $series = 'POS';
        $year   = now()->format('Y');
        $month  = now()->format('m');
        $count  = Invoice::where('series', $series)
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->count() + 1;

        return "{$series}-{$year}{$month}-" . str_pad($count, 6, '0', STR_PAD_LEFT);
    }
}
