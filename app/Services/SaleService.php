<?php

namespace App\Services;

use App\Support\BusinessTime;
use App\Models\Sale;
use App\Models\ProductList;
use App\Models\Product;
use App\Models\Note;
use App\Models\Route;
use App\Models\Customer;
use App\Models\SalePayment;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Services\Concerns\RunsServiceActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;

class SaleService
{
    use RunsServiceActions;

    public function __construct(private SalePaymentService $payments) {}

    public function createSale(array $data): array
    {
        return $this->runAction('Error al crear venta', function () use ($data) {
            $validated = $this->validateSaleData($data);
            $this->authorizeRoute((int) $validated['route_id']);

            $boxesDelivered = (int) ($validated['box_balance_delivered'] ?? 0);
            $this->validateBoxDelivery((int) $validated['route_id'], $boxesDelivered);

            $total = $this->productsTotal($validated['products']);
            $upfrontAmount = round((float) ($validated['paid_amount'] ?? 0), 2);
            if ($upfrontAmount > $total + 0.01) {
                throw ValidationException::withMessages([
                    'paid_amount' => 'El monto pagado no puede exceder el total de la venta ($' . number_format($total, 2) . ').',
                ]);
            }

            $sale = Sale::create([
                'customer_id' => $validated['customer_id'],
                'route_id' => $validated['route_id'],
                'user_id' => Auth::id(),
                'total_amount' => $total,
                'total_amount_excluding_refunds' => $total,
                'boxes_delivered' => $boxesDelivered,
                'boxes_returned' => (int) ($validated['box_balance_returned'] ?? 0),
            ]);
            $this->createProductList($sale, $validated['products']);

            // payment_status and paid_amount are always derived from payment rows
            if ($upfrontAmount > 0) {
                $this->payments->recordPayment($sale, [
                    'amount' => $upfrontAmount,
                    'payment_date' => BusinessTime::today(),
                    'payment_method' => $validated['payment_method'] ?? 'cash',
                    'route_id' => $validated['route_id'],
                ]);
            }
            $sale->updatePaymentStatus();

            if (!empty($validated['notes'])) {
                $this->createSaleNote($sale, $validated['notes']);
            }

            return [
                'success' => true,
                'type' => 'success',
                'sale' => $sale->load(['customer', 'route', 'user', 'productList.product']),
                'message' => 'Venta creada exitosamente.',
            ];
        });
    }

    /**
     * Update a sale's customer, route, products and boxes. Payment fields are
     * ignored on purpose: money is only changed through payments and refunds.
     */
    public function updateSale(Sale $sale, array $data): array
    {
        return $this->runAction('Error al actualizar venta', function () use ($sale, $data) {
            $sale = Sale::lockForUpdate()->findOrFail($sale->id);

            if (Gate::denies('update', $sale)) {
                throw new AuthorizationException('No tienes permiso para editar esta venta. Los transportistas solo pueden editar ventas de sus rutas activas.');
            }

            $validated = $this->validateSaleData($data);
            $routeId = (int) $validated['route_id'];
            $routeChanged = $routeId !== $sale->route_id;
            if ($routeChanged) {
                $this->authorizeRoute($routeId);
            }

            // Stock may have moved since the sale was made; only an edit that
            // takes more boxes from a truck needs to fit in it.
            $boxesDelivered = (int) ($validated['box_balance_delivered'] ?? 0);
            if ($routeChanged || $boxesDelivered > $sale->boxes_delivered) {
                $this->validateBoxDelivery($routeId, $boxesDelivered, $sale->id);
            }

            if ((int) $validated['customer_id'] !== $sale->customer_id && $this->usesCustomerCredit($sale)) {
                throw ValidationException::withMessages([
                    'customer_id' => 'No se puede cambiar el cliente porque la venta tiene movimientos de saldo a favor.',
                ]);
            }

            $previousTotal = (float) $sale->productList()->sum('total_price');
            $total = $this->productsTotal($validated['products']);
            if ($total < $previousTotal) {
                $this->validateReducedTotal($sale, $total);
            }

            $sale->update([
                'customer_id' => $validated['customer_id'],
                'route_id' => $routeId,
                'total_amount' => $total,
                'boxes_delivered' => $boxesDelivered,
                'boxes_returned' => (int) ($validated['box_balance_returned'] ?? 0),
            ]);

            // Keep the cost each product had when it was sold.
            $costs = $sale->productList()->get()->mapWithKeys(fn ($line) => [$line->product_id => $line->unit_cost])->all();
            $sale->productList()->delete();
            $this->createProductList($sale, $validated['products'], $costs);

            // Re-derive refund totals and payment status against the new lines.
            $sale->recalculateRefundTotals();

            $this->createSaleNote($sale, 'Venta actualizada el ' . now()->toLocal()->format('d/m/Y H:i') . ' por ' . Auth::user()->name);
            if (!empty($validated['notes'])) {
                $this->createSaleNote($sale, $validated['notes']);
            }

            return [
                'success' => true,
                'type' => 'success',
                'sale' => $sale->fresh(['customer', 'route', 'user', 'productList.product']),
                'message' => 'Venta actualizada exitosamente.',
            ];
        });
    }

    public function deleteSale(Sale $sale): array
    {
        return $this->runAction('Error al eliminar venta', function () use ($sale) {
            $sale = Sale::lockForUpdate()->findOrFail($sale->id);

            if (Gate::denies('delete', $sale)) {
                throw new AuthorizationException('No tienes permiso para eliminar esta venta. Los transportistas solo pueden eliminar ventas de sus rutas activas.');
            }

            if ($reason = $this->deletionBlockReason($sale)) {
                return ['success' => false, 'type' => 'blocked', 'message' => $reason];
            }

            $sale->delete();
            $this->createSaleNote($sale, 'Venta eliminada el ' . now()->toLocal()->format('d/m/Y H:i') . ' por ' . Auth::user()->name);

            return ['success' => true, 'type' => 'success', 'message' => 'Venta eliminada exitosamente.'];
        });
    }

    /**
     * Why a sale cannot be deleted, in words for the user; null when it can.
     */
    public function deletionBlockReason(Sale $sale): ?string
    {
        $settled = (float) $sale->refund()->sum('settled_amount');
        if ($settled > 0) {
            return 'No se puede eliminar esta venta porque tiene una devolución por la que ya se entregaron $'
                . number_format($settled, 2) . ' al cliente. Elimina primero la devolución y después los pagos.';
        }

        $count = $sale->payments()->count();
        if ($count > 0) {
            return "No se puede eliminar esta venta porque tiene {$count} pago(s) registrado(s) por $"
                . number_format((float) $sale->payments()->sum('amount'), 2)
                . '. Elimina primero los pagos desde el historial de pagos para no alterar la contabilidad.';
        }

        return null;
    }

    public function restoreSale(Sale $sale): array
    {
        return $this->runAction('Error al restaurar venta', function () use ($sale) {
            if (Gate::denies('update', $sale)) {
                throw new AuthorizationException('No tienes permiso para restaurar esta venta.');
            }

            $sale->restore();
            $this->createSaleNote($sale, 'Venta restaurada el ' . now()->toLocal()->format('d/m/Y H:i') . ' por ' . Auth::user()->name);

            return ['success' => true, 'type' => 'success', 'message' => 'Venta restaurada exitosamente.'];
        });
    }

    public function searchSales(
        string $search = '',
        string $sortField = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 10,
        bool $includeDeleted = false,
        ?int $routeId = null,
        ?int $customerId = null,
        ?bool $showPendingAndPartialSales = false,
        ?string $startDate = null,
        ?string $endDate = null
    ) {
        $query = Sale::query();

        if ($includeDeleted) {
            $query->withTrashed();
        }

        if ($routeId) {
            $query->where('route_id', $routeId);
        }

        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        $user = Auth::user();
        if ($user->role === 'carrier') {
            $query->whereHas('route', function ($q) use ($user) {
                $q->where('carrier_id', $user->id);
            });
        }

        if ($startDate && $endDate) {
            $query->whereBetween('created_at', BusinessTime::utcRange($startDate, $endDate));
        }

        if ($showPendingAndPartialSales && $customerId === null) {
            $secondaryQuery = Sale::query()
                ->where(function ($q) {
                    $q->where('payment_status', 'pending')
                        ->orWhere('payment_status', 'partial');
                });
            if ($user->role === 'carrier') {
                $secondaryQuery->whereHas('route', function ($q) use ($user) {
                    $q->where('carrier_id', $user->id);
                });
            }
            if ($startDate && $endDate) {
                $secondaryQuery->whereBetween('created_at', BusinessTime::utcRange($startDate, $endDate));
            }

            $query = $query->union($secondaryQuery);
        }

        $query = $query
            ->with(['customer', 'route', 'user', 'productList.product', 'refund', 'payments'])
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->whereHas('customer', function ($customerQuery) use ($search) {
                        $customerQuery->where('name', 'like', '%' . $search . '%')
                            ->orWhere('email', 'like', '%' . $search . '%');
                    })
                        ->orWhereHas('user', function ($userQuery) use ($search) {
                            $userQuery->where('name', 'like', '%' . $search . '%');
                        })
                        ->orWhereHas('productList.product', function ($productQuery) use ($search) {
                            $productQuery->where('name', 'like', '%' . $search . '%');
                        })
                        ->orWhere('payment_status', 'like', '%' . $search . '%');
                });
            })
            ->orderBy($sortField, $sortDirection)
            ->paginate($perPage);

        return $query;
    }

    public function getSaleStats(Sale $sale): array 
    {
        $sale->load(['productList.product', 'customer', 'route', 'user']);

        $totalAmount = $sale->productList->sum('total_price');
        $totalItems = $sale->productList->count();
        $totalQuantity = $sale->productList->sum('quantity');

        return [
            'customer_name' => $sale->customer->name ?? 'Cliente eliminado',
            'route_title' => $sale->route->title ?? 'Ruta del ' . $sale->route->created_at->toLocal()->format('d/m/Y'),
            'user_name' => $sale->user->name ?? 'Usuario eliminado',
            'total_amount' => $totalAmount,
            'total_items' => $totalItems,
            'total_quantity' => $totalQuantity,
            'payment_status' => $sale->payment_status,
            'created_at' => $sale->created_at,
            'products' => $sale->productList->map(function ($detail) {
                return [
                    'name' => $detail->product->name ?? 'Producto eliminado',
                    'quantity' => $detail->quantity,
                    'price_per_unit' => $detail->price_per_unit,
                    'total_price' => $detail->total_price,
                ];
            }),
        ];
    }

    public function getRouteRevenue(int $routeId): array
    {
        $sales = Sale::with('productList')
            ->where('route_id', $routeId)
            ->get();

        $totalRevenue = $sales->sum(function ($sale) {
            return $sale->productList->sum('total_price');
        });

        $paidRevenue = $sales->where('payment_status', 'paid')->sum(function ($sale) {
            return $sale->productList->sum('total_price');
        });

        $pendingRevenue = $sales->where('payment_status', 'pending')->sum(function ($sale) {
            return $sale->productList->sum('total_price');
        });

        $partialRevenue = $sales->where('payment_status', 'partial')->sum(function ($sale) {
            return $sale->productList->sum('total_price');
        });

        return [
            'total_sales' => $sales->count(),
            'total_items' => $sales->sum(function ($sale) {
                return $sale->productList->sum('quantity');
            }),
            'total_revenue' => $totalRevenue,
            'paid_revenue' => $paidRevenue,
            'pending_revenue' => $pendingRevenue,
            'partial_revenue' => $partialRevenue,
        ];
    }

    public function getCustomerSales(int $customerId): array
    {
        $sales = Sale::with('productList')
            ->where('customer_id', $customerId)
            ->get();

        $totalSpent = $sales->sum(function ($sale) {
            return $sale->productList->sum('total_price');
        });

        $pendingAmount = $sales->where('payment_status', 'pending')->sum(function ($sale) {
            return $sale->productList->sum('total_price');
        });

        return [
            'total_purchases' => $sales->count(),
            'total_items' => $sales->sum(function ($sale) {
                return $sale->productList->sum('quantity');
            }),
            'total_spent' => $totalSpent,
            'pending_amount' => $pendingAmount,
            'last_purchase' => $sales->sortByDesc('created_at')->first()?->created_at,
        ];
    }

    public function getTotalAmount(
        string $search = '',
        bool $includeDeleted = false,
        ?int $routeId = null,
        ?int $customerId = null,
        ?bool $showPendingAndPartialSales = false,
        ?string $startDate = null,
        ?string $endDate = null
    ): float {
        $query = Sale::query();

        if ($includeDeleted) {
            $query->withTrashed();
        }

        if ($routeId) {
            $query->where('route_id', $routeId);
        }

        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        $user = Auth::user();
        if ($user->role === 'carrier') {
            $query->whereHas('route', function ($q) use ($user) {
                $q->where('carrier_id', $user->id);
            });
        }

        if ($startDate && $endDate) {
            $query->whereBetween('created_at', BusinessTime::utcRange($startDate, $endDate));
        }

        // Text search across relations similar to searchSales
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('customer', function ($customerQuery) use ($search) {
                    $customerQuery->where('name', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%');
                })
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('productList.product', function ($productQuery) use ($search) {
                        $productQuery->where('name', 'like', '%' . $search . '%');
                    })
                    ->orWhere('payment_status', 'like', '%' . $search . '%');
            });
        }

        // Note: For simplicity we don't union pending/partial here; totals reflect current filtered base
        $sales = $query->with('productList')->get();

        return $sales->sum(function ($sale) {
            return $sale->productList->sum('total_price');
        });
    }

    private function validateBoxDelivery(int $routeId, int $boxesDelivered, ?int $excludeSaleId = null): void
    {
        if ($boxesDelivered <= 0) return;

        $route = Route::find($routeId);
        if (!$route) return;

        $available = $route->getAvailableBoxesOnTruck($excludeSaleId);

        if ($boxesDelivered > $available) {
            throw ValidationException::withMessages([
                'box_balance_delivered' => "No hay suficientes cajas con producto en el camión. Disponibles: {$available}, solicitadas: {$boxesDelivered}.",
            ]);
        }
    }

    private function validateSaleData(array $data): array
    {
        $rules = [
            'customer_id' => ['required', 'exists:customers,id'],
            'route_id' => ['required', 'exists:routes,id'],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'payment_method' => ['nullable', Rule::in(array_keys(SalePayment::PAYMENT_METHODS))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => ['required', 'exists:products,id'],
            'products.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'products.*.price_per_unit' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'box_balance_returned' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'box_balance_delivered' => ['nullable', 'integer', 'min:0', 'max:999999'],
        ];

        $messages = [
            'customer_id.required' => 'Selecciona un cliente.',
            'customer_id.exists' => 'El cliente seleccionado no es válido.',
            'route_id.required' => 'Selecciona una ruta.',
            'route_id.exists' => 'La ruta seleccionada no es válida.',
            'products.required' => 'Agrega al menos un producto.',
            'products.*.quantity.*' => 'La cantidad de cada producto debe ser mayor que 0.',
            'products.*.price_per_unit.*' => 'El precio de cada producto debe ser mayor que 0.',
            'paid_amount.*' => 'El monto pagado no es válido.',
        ];

        return validator($data, $rules, $messages)->validate();
    }

    private function productsTotal(array $products): float
    {
        return round(collect($products)->sum(
            fn ($product) => (float) $product['quantity'] * (float) $product['price_per_unit']
        ), 2);
    }

    private function authorizeRoute(int $routeId): void
    {
        if (Gate::denies('operate', Route::findOrFail($routeId))) {
            throw new AuthorizationException('Solo puedes registrar ventas en tus rutas activas.');
        }
    }

    private function usesCustomerCredit(Sale $sale): bool
    {
        return $sale->payments()->where('payment_method', 'credit')->exists()
            || $sale->refund()->where('settlement_method', 'credit')->exists();
    }

    /**
     * Lowering a sale below what was refunded or paid would leave the customer's
     * money unaccounted for; that has to go through a refund instead.
     */
    private function validateReducedTotal(Sale $sale, float $newTotal): void
    {
        $refunded = (float) $sale->refund()->sum('refunded_amount');
        $minimum = $refunded + max(0.0, $sale->net_paid);

        if ($newTotal < $minimum - 0.01) {
            throw ValidationException::withMessages([
                'products' => 'El nuevo total ($' . number_format($newTotal, 2) . ') es menor que lo ya pagado o devuelto ($'
                    . number_format($minimum, 2) . '). Registra una devolución en lugar de reducir la venta.',
            ]);
        }
    }

    private function createSaleNote(Sale $sale, string $content): void
    {
        Note::create([
            'user_id' => Auth::id(),
            'content' => $content,
            'type' => 'sale',
            'notable_id' => $sale->id,
            'notable_type' => Sale::class,
        ]);
    }

    private function createProductList(Sale $sale, array $products, array $previousCosts = []): void
    {
        $costs = $previousCosts + Product::whereIn('id', array_column($products, 'product_id'))->pluck('cost', 'id')->all();

        foreach ($products as $productData) {
            ProductList::create([
                'product_id' => $productData['product_id'],
                'quantity' => $productData['quantity'],
                'price_per_unit' => $productData['price_per_unit'],
                'unit_cost' => $costs[$productData['product_id']] ?? null,
                'listable_type' => Sale::class,
                'listable_id' => $sale->id,
            ]);
        }
    }
}
