<?php

namespace App\Services;

use App\Models\Note;
use App\Models\Refund;
use App\Models\Sale;
use App\Services\Concerns\RunsServiceActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RefundService
{
    use RunsServiceActions;

    public function __construct(private CustomerCreditService $credits) {}

    public function createRefundNote(Refund $refund, string $noteContent): void
    {
        Note::create([
            'notable_id' => $refund->id,
            'notable_type' => Refund::class,
            'content' => $noteContent,
            'user_id' => Auth::id(),
            'type' => 'refund'
        ]);
    }

    public function createRefund(array $data): array
    {
        return $this->runAction('Error al crear la devolución', function () use ($data) {
            $validated = $this->validateRefundData($data);
            $sale = $this->lockAuthorizedSale((int) $validated['sale_id']);

            if ($sale->hasRefund()) {
                throw ValidationException::withMessages([
                    'sale_id' => 'Esta venta ya tiene una devolución. Edita la existente en lugar de crear otra.',
                ]);
            }

            $attributes = $this->resolveRefund($sale, $validated);
            $refund = Refund::create([...$attributes, 'sale_id' => $sale->id, 'user_id' => Auth::id()]);
            $this->replaceProductList($refund, $validated);
            $this->syncCredit($sale, $refund, 0.0);
            $sale->recalculateRefundTotals();

            $this->createRefundNote($refund, 'Devolución creada el ' . now()->toLocal()->format('d/m/Y H:i') . ' por ' . Auth::user()->name);

            return [
                'success' => true,
                'type' => 'success',
                'message' => 'Devolución registrada exitosamente.' . $this->settlementSummary($refund),
                'refund' => $refund,
            ];
        });
    }

    public function updateRefund(Refund $refund, array $data): array
    {
        return $this->runAction('Error al actualizar la devolución', function () use ($refund, $data) {
            $sale = $this->lockAuthorizedSale((int) $refund->sale_id);
            // Re-read under the lock: the credit delta depends on current values.
            $refund = Refund::findOrFail($refund->id);
            $validated = $this->validateRefundData([...$data, 'sale_id' => $sale->id]);

            $previousCredit = $this->creditGranted($refund);
            $refund->update($this->resolveRefund($sale, $validated));
            $this->replaceProductList($refund, $validated);
            $this->syncCredit($sale, $refund, $previousCredit);
            $sale->recalculateRefundTotals();

            $this->createRefundNote($refund, 'Devolución actualizada el ' . now()->toLocal()->format('d/m/Y H:i') . ' por ' . Auth::user()->name);

            return [
                'success' => true,
                'type' => 'success',
                'refund' => $refund,
                'message' => 'Devolución actualizada exitosamente.' . $this->settlementSummary($refund),
            ];
        });
    }

    public function deleteRefund(int $id): array
    {
        return $this->runAction('Error al eliminar la devolución', function () use ($id) {
            $sale = $this->lockAuthorizedSale((int) Refund::findOrFail($id)->sale_id);
            $refund = Refund::findOrFail($id);

            $this->credits->record(
                $sale->customer_id,
                -$this->creditGranted($refund),
                "Devolución eliminada de la venta #{$sale->id}",
                refund: $refund,
                errorKey: 'settlement_method',
            );

            $refund->delete();
            $sale->recalculateRefundTotals();

            $this->createRefundNote($refund, 'Devolución eliminada el ' . now()->toLocal()->format('d/m/Y H:i') . ' por ' . Auth::user()->name);

            return ['success' => true, 'type' => 'success', 'message' => 'Devolución eliminada exitosamente.'];
        });
    }

    private function lockAuthorizedSale(int $saleId): Sale
    {
        $sale = Sale::lockForUpdate()->findOrFail($saleId);

        if (Gate::denies('refund', $sale)) {
            throw new AuthorizationException('Solo puedes gestionar devoluciones de ventas de tus rutas.');
        }

        return $sale;
    }

    private function validateRefundData(array $data): array
    {
        $isProduct = ($data['refund_method'] ?? null) === 'product';

        return validator($data, [
            'refund_method' => ['required', Rule::in(array_keys(Refund::REFUND_METHODS))],
            'settlement_method' => ['nullable', Rule::in(array_keys(Refund::SETTLEMENT_METHODS))],
            'refunded_amount' => [$isProduct ? 'nullable' : 'required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
            'sale_id' => ['required', 'exists:sales,id'],
            'products' => $isProduct ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'products.*.product_id' => ['required', 'exists:products,id'],
            'products.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'products.*.price_per_unit' => ['required', 'numeric', 'min:0.01'],
        ], [
            'refunded_amount.*' => 'Indica un monto mayor que 0.',
            'reason.required' => 'Escribe la razón de la devolución.',
            'products.required' => 'Agrega al menos un producto devuelto.',
            'products.*.quantity.*' => 'La cantidad devuelta debe ser mayor que 0.',
            'products.*.price_per_unit.*' => 'El precio debe ser mayor que 0.',
            'settlement_method.in' => 'Selecciona una forma de reintegro válida.',
        ])->validate();
    }

    /**
     * Work out the refund's amount and how much already-paid money goes back.
     *
     *  - Discounts only lower an outstanding debt, so they cannot exceed it.
     *  - Product returns can cover the whole sale. They first cancel debt; what
     *    the customer paid beyond the new total is settled in cash or as credit.
     */
    private function resolveRefund(Sale $sale, array $validated): array
    {
        $gross = (float) $sale->productList()->sum('total_price');
        $paid = $sale->total_paid;
        $method = $validated['refund_method'];
        $settled = 0.0;

        if ($method === 'discount') {
            $amount = round((float) $validated['refunded_amount'], 2);
            $pending = max(0.0, $gross - $paid);

            if ($pending <= 0.01) {
                throw ValidationException::withMessages([
                    'refund_method' => 'Solo se pueden aplicar descuentos a ventas pendientes o con pago parcial.',
                ]);
            }
            if ($amount > $pending + 0.01) {
                throw ValidationException::withMessages([
                    'refunded_amount' => 'El descuento no puede exceder el monto pendiente de $' . number_format($pending, 2) . '.',
                ]);
            }
        } else {
            $amount = $this->validateReturnedProducts($sale, $validated['products']);
            $settled = max(0.0, round($paid - max(0.0, $gross - $amount), 2));

            if ($settled > 0 && empty($validated['settlement_method'])) {
                throw ValidationException::withMessages([
                    'settlement_method' => 'El cliente ya pagó $' . number_format($settled, 2)
                        . ' de lo devuelto. Indica si se devuelve en efectivo o como saldo a favor.',
                ]);
            }
        }

        return [
            'refund_method' => $method,
            'refunded_amount' => $amount,
            'settlement_method' => $settled > 0 ? $validated['settlement_method'] : null,
            'settled_amount' => $settled,
            'reason' => $validated['reason'],
        ];
    }

    /**
     * Returned lines must have been sold, in at most the quantity and price of
     * the sale. Returns their total value.
     */
    private function validateReturnedProducts(Sale $sale, array $products): float
    {
        $sold = $sale->productList()->with('product')->get()->groupBy('product_id');

        foreach (collect($products)->groupBy('product_id') as $productId => $lines) {
            $soldLines = $sold->get($productId);
            if (!$soldLines) {
                throw ValidationException::withMessages(['products' => 'Solo se pueden devolver productos incluidos en la venta.']);
            }

            $name = $soldLines->first()->product->name ?? 'producto';
            $soldQuantity = (float) $soldLines->sum('quantity');
            if ((float) $lines->sum('quantity') > $soldQuantity + 0.001) {
                throw ValidationException::withMessages([
                    'products' => "No se pueden devolver más de {$soldQuantity} unidades de {$name}.",
                ]);
            }
            if ((float) $lines->max('price_per_unit') > (float) $soldLines->max('price_per_unit') + 0.001) {
                throw ValidationException::withMessages([
                    'products' => "El precio de devolución de {$name} no puede ser mayor al de la venta.",
                ]);
            }
        }

        $amount = round(collect($products)->sum(
            fn ($line) => (float) $line['quantity'] * (float) $line['price_per_unit']
        ), 2);

        if ($amount > (float) $sale->productList()->sum('total_price') + 0.01) {
            throw ValidationException::withMessages(['products' => 'La devolución no puede exceder el total de la venta.']);
        }

        return $amount;
    }

    private function creditGranted(Refund $refund): float
    {
        return $refund->settlement_method === 'credit' ? (float) $refund->settled_amount : 0.0;
    }

    /** Append the difference between the credit already granted and the new one. */
    private function syncCredit(Sale $sale, Refund $refund, float $previousCredit): void
    {
        $this->credits->record(
            $sale->customer_id,
            $this->creditGranted($refund) - $previousCredit,
            ($previousCredit > 0 ? 'Ajuste de devolución' : 'Devolución') . " de la venta #{$sale->id}",
            refund: $refund,
            errorKey: 'settlement_method',
        );
    }

    private function settlementSummary(Refund $refund): string
    {
        if ((float) $refund->settled_amount <= 0) {
            return '';
        }

        $amount = '$' . number_format((float) $refund->settled_amount, 2);

        return $refund->settlement_method === 'cash'
            ? " Entrega {$amount} en efectivo al cliente."
            : " Se abonaron {$amount} al saldo a favor del cliente.";
    }

    private function replaceProductList(Refund $refund, array $validated): void
    {
        $refund->productList()->delete();

        if ($validated['refund_method'] !== 'product') {
            return;
        }

        foreach ($validated['products'] as $line) {
            $refund->productList()->create([
                'product_id' => $line['product_id'],
                'quantity' => $line['quantity'],
                'price_per_unit' => $line['price_per_unit'],
            ]);
        }
    }
}
