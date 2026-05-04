<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessFelJob;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\InvoiceItem;
use App\Models\Tenant\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class InvoiceController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth:tenant_sanctum']);
        $this->middleware('permission:invoice.view')->only(['index', 'show', 'statistics']);
        $this->middleware('permission:invoice.create')->only(['store']);
        $this->middleware('permission:invoice.edit')->only(['update']);
        $this->middleware('permission:invoice.send')->only(['send']);
        $this->middleware('permission:invoice.payment')->only(['addPayment']);
        $this->middleware('permission:invoice.cancel')->only(['cancel', 'void']);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $query = Invoice::with(['customer', 'user'])
                ->select([
                    'id', 'uuid', 'invoice_number', 'series', 'status', 'type',
                    'customer_id', 'user_id', 'issue_date', 'due_date',
                    'subtotal', 'tax_amount', 'discount_amount', 'total_amount',
                    'paid_amount', 'balance_due', 'customer_name', 'customer_nit',
                    'fel_uuid', 'fel_authorized_at', 'created_at',
                ]);

            if ($request->filled('search')) {
                $query->where(function ($q) use ($request) {
                    $q->where('invoice_number', 'LIKE', '%' . $request->search . '%')
                        ->orWhere('customer_name', 'LIKE', '%' . $request->search . '%')
                        ->orWhere('customer_nit', 'LIKE', '%' . $request->search . '%')
                        ->orWhere('fel_uuid', 'LIKE', '%' . $request->search . '%');
                });
            }

            if ($request->filled('status')) {
                $query->byStatus($request->status);
            }

            if ($request->filled('type')) {
                $query->byType($request->type);
            }

            if ($request->filled('customer_id')) {
                $query->byCustomer($request->customer_id);
            }

            if ($request->filled('from_date')) {
                $query->whereDate('issue_date', '>=', $request->from_date);
            }

            if ($request->filled('to_date')) {
                $query->whereDate('issue_date', '<=', $request->to_date);
            }

            if ($request->boolean('overdue')) {
                $query->overdue();
            }

            if ($request->boolean('fel_authorized')) {
                $query->felAuthorized();
            }

            $sortBy = $request->get('sort_by', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');
            $query->orderBy($sortBy, $sortDirection);

            $perPage = $request->get('per_page', 15);
            $invoices = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $invoices,
                'summary' => [
                    'total_invoices' => Invoice::count(),
                    'draft' => Invoice::draft()->count(),
                    'pending_payment' => Invoice::pending()->count(),
                    'overdue' => Invoice::overdue()->count(),
                    'total_receivable' => Invoice::pending()->sum('balance_due'),
                    'invoiced_this_month' => Invoice::whereMonth('issue_date', now()->month)->sum('total_amount'),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener facturas: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'customer_id' => 'nullable|exists:customers,id',
                'customer_name' => 'required_without:customer_id|string|max:255',
                'customer_nit' => 'nullable|string|max:20',
                'customer_email' => 'nullable|email|max:255',
                'customer_address' => 'nullable|string|max:500',
                'type' => 'nullable|in:invoice,credit_note,debit_note,proforma',
                'issue_date' => 'nullable|date',
                'payment_terms' => 'nullable|in:immediate,15_days,30_days,60_days,90_days',
                'currency' => 'nullable|string|size:3',
                'discount_percentage' => 'nullable|numeric|min:0|max:100',
                'tax_percentage' => 'nullable|numeric|min:0|max:100',
                'notes' => 'nullable|string|max:1000',
                'reference_number' => 'nullable|string|max:100',
                'items' => 'required|array|min:1',
                'items.*.product_id' => 'nullable|exists:products,id',
                'items.*.description' => 'required_without:items.*.product_id|string|max:500',
                'items.*.quantity' => 'required|numeric|min:0.0001',
                'items.*.unit_price' => 'required|numeric|min:0',
                'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
                'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            $data = $validator->validated();
            $data['user_id'] = auth('tenant_sanctum')->id();
            $data['currency'] = $data['currency'] ?? 'GTQ';
            $data['type'] = $data['type'] ?? 'invoice';

            // Copiar datos del cliente si existe
            if (!empty($data['customer_id'])) {
                $customer = Customer::find($data['customer_id']);
                $data['customer_name'] = $data['customer_name'] ?? $customer->full_name;
                $data['customer_nit'] = $data['customer_nit'] ?? $customer->nit;
                $data['customer_email'] = $data['customer_email'] ?? $customer->email;
                $data['customer_address'] = $data['customer_address'] ?? $customer->full_address;
            }

            $invoice = Invoice::create(Arr::except($data, ['items']));

            foreach ($data['items'] as $index => $itemData) {
                $product = !empty($itemData['product_id']) ? Product::find($itemData['product_id']) : null;

                $invoiceItem = new InvoiceItem([
                    'invoice_id' => $invoice->id,
                    'product_id' => $itemData['product_id'] ?? null,
                    'product_code' => $product?->code,
                    'product_name' => $product?->name ?? $itemData['description'],
                    'description' => $itemData['description'] ?? $product?->name,
                    'quantity' => $itemData['quantity'],
                    'unit_price' => $itemData['unit_price'],
                    'unit_measure' => $product?->unit_measure ?? 'UND',
                    'discount_percentage' => $itemData['discount_percentage'] ?? 0,
                    'tax_rate' => $itemData['tax_rate'] ?? $invoice->tax_percentage,
                    'sort_order' => $index + 1,
                ]);

                $invoiceItem->save();
            }

            $invoice->refresh();
            $invoice->calculateTotals();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Factura creada exitosamente',
                'data' => $invoice->load(['customer', 'items.product', 'user']),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al crear factura: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show(Invoice $invoice): JsonResponse
    {
        try {
            $invoice->load([
                'customer',
                'user',
                'cashier',
                'authorizedBy',
                'items.product.category',
                'payments',
                'posSale',
            ]);

            return response()->json([
                'success' => true,
                'data' => $invoice,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener factura: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            if (!$invoice->canBeEdited()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Solo se pueden editar facturas en borrador',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'customer_id' => 'sometimes|nullable|exists:customers,id',
                'customer_name' => 'sometimes|string|max:255',
                'customer_nit' => 'sometimes|nullable|string|max:20',
                'payment_terms' => 'sometimes|in:immediate,15_days,30_days,60_days,90_days',
                'notes' => 'sometimes|nullable|string|max:1000',
                'reference_number' => 'sometimes|nullable|string|max:100',
                'discount_percentage' => 'sometimes|numeric|min:0|max:100',
                'items' => 'sometimes|array|min:1',
                'items.*.product_id' => 'nullable|exists:products,id',
                'items.*.description' => 'required_without:items.*.product_id|string|max:500',
                'items.*.quantity' => 'required|numeric|min:0.0001',
                'items.*.unit_price' => 'required|numeric|min:0',
                'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
                'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de validación incorrectos',
                    'errors' => $validator->errors(),
                ], 422);
            }

            DB::beginTransaction();

            $data = $validator->validated();
            $items = $data['items'] ?? null;
            unset($data['items']);

            $invoice->update($data);

            if ($items !== null) {
                $invoice->items()->delete();

                foreach ($items as $index => $itemData) {
                    $product = !empty($itemData['product_id']) ? Product::find($itemData['product_id']) : null;

                    $invoiceItem = new InvoiceItem([
                        'invoice_id' => $invoice->id,
                        'product_id' => $itemData['product_id'] ?? null,
                        'product_code' => $product?->code,
                        'product_name' => $product?->name ?? $itemData['description'],
                        'description' => $itemData['description'] ?? $product?->name,
                        'quantity' => $itemData['quantity'],
                        'unit_price' => $itemData['unit_price'],
                        'unit_measure' => $product?->unit_measure ?? 'UND',
                        'discount_percentage' => $itemData['discount_percentage'] ?? 0,
                        'tax_rate' => $itemData['tax_rate'] ?? $invoice->tax_percentage,
                        'sort_order' => $index + 1,
                    ]);

                    $invoiceItem->save();
                }

                $invoice->refresh();
                $invoice->calculateTotals();
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Factura actualizada exitosamente',
                'data' => $invoice->fresh(['customer', 'items.product', 'user']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar factura: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function send(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            if (!$invoice->canBeSent()) {
                return response()->json([
                    'success' => false,
                    'message' => 'La factura no puede ser enviada. Verificá que esté en borrador y tenga items.',
                ], 422);
            }

            DB::beginTransaction();

            $invoice->send();

            // Disparar movimientos de inventario por cada item físico
            foreach ($invoice->items as $item) {
                $item->createInventoryMovement();
            }

            DB::commit();

            // Despachar job FEL de forma asíncrona (fuera de la transacción)
            ProcessFelJob::dispatch($invoice->id, tenant('id'));

            return response()->json([
                'success' => true,
                'message' => 'Factura enviada. Procesando autorización FEL en segundo plano.',
                'data' => $invoice->fresh(['customer', 'items']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al enviar factura: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function addPayment(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            if (!$invoice->canBePaid()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta factura no acepta pagos en su estado actual.',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'amount' => 'required|numeric|min:0.01|max:' . $invoice->balance_due,
                'payment_method' => 'nullable|in:cash,card,transfer,check,other',
                'reference' => 'nullable|string|max:100',
                'notes' => 'nullable|string|max:500',
                'payment_date' => 'nullable|date',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Datos de pago incorrectos',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $payment = $invoice->addPayment($request->amount, [
                'payment_method' => $request->payment_method ?? 'cash',
                'reference' => $request->reference,
                'notes' => $request->notes,
                'payment_date' => $request->payment_date ?? now(),
                'user_id' => auth('tenant_sanctum')->id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Pago registrado exitosamente',
                'data' => [
                    'payment' => $payment,
                    'invoice' => $invoice->fresh(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar pago: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function cancel(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            if (!$invoice->canBeCancelled()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta factura no puede ser cancelada.',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'reason' => 'required|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Se requiere una razón para cancelar',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $invoice->cancel($request->reason);

            return response()->json([
                'success' => true,
                'message' => 'Factura cancelada exitosamente',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al cancelar factura: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function void(Request $request, Invoice $invoice): JsonResponse
    {
        try {
            if (!$invoice->canBeVoided()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta factura no puede ser anulada. Solo facturas enviadas sin pagos pueden anularse.',
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'reason' => 'required|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Se requiere una razón para anular',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $invoice->void($request->reason);

            return response()->json([
                'success' => true,
                'message' => 'Factura anulada exitosamente',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al anular factura: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_invoices' => Invoice::count(),
                'invoices_this_month' => Invoice::whereMonth('issue_date', now()->month)->count(),
                'invoices_today' => Invoice::whereDate('issue_date', today())->count(),
                'draft' => Invoice::draft()->count(),
                'pending_payment' => Invoice::pending()->count(),
                'overdue' => Invoice::overdue()->count(),
                'total_receivable' => Invoice::pending()->sum('balance_due'),
                'revenue_this_month' => Invoice::whereMonth('issue_date', now()->month)
                    ->whereNotIn('status', ['cancelled', 'voided', 'draft'])
                    ->sum('total_amount'),
                'collected_this_month' => Invoice::whereMonth('issue_date', now()->month)
                    ->sum('paid_amount'),
                'fel_authorized_this_month' => Invoice::felAuthorized()
                    ->whereMonth('issue_date', now()->month)
                    ->count(),
                'invoices_by_status' => Invoice::selectRaw('status, COUNT(*) as count')
                    ->groupBy('status')
                    ->pluck('count', 'status'),
                'top_customers' => Invoice::join('customers', 'invoices.customer_id', '=', 'customers.id')
                    ->selectRaw('customers.first_name, customers.last_name, COUNT(*) as invoice_count, SUM(invoices.total_amount) as total_amount')
                    ->whereMonth('invoices.issue_date', now()->month)
                    ->whereNotIn('invoices.status', ['cancelled', 'voided'])
                    ->groupBy('customers.id', 'customers.first_name', 'customers.last_name')
                    ->orderByDesc('total_amount')
                    ->limit(5)
                    ->get(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener estadísticas: ' . $e->getMessage(),
            ], 500);
        }
    }
}
