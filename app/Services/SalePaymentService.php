<?php

namespace App\Services;

use App\Support\BusinessTime;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Note;
use App\Models\Refund;
use App\Services\Concerns\RunsServiceActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class SalePaymentService
{
    use RunsServiceActions;

    public function __construct(private CustomerCreditService $credits) {}

    /**
     * Add a new payment to a sale.
     */
    public function addPayment(Sale $sale, array $data): array
    {
        return $this->runAction('Error al procesar el pago', function () use ($sale, $data) {
            $sale = Sale::lockForUpdate()->findOrFail($sale->id);
            $this->authorizeCollect($sale);

            $payment = $this->recordPayment($sale, $this->validatePaymentData($data, $sale));
            $sale->updatePaymentStatus();
            $this->createPaymentNote($sale, $payment);

            return [
                'success' => true,
                'type' => 'success',
                'message' => 'Pago agregado exitosamente.',
                'payment' => $payment,
                'sale' => $sale->fresh(['payments', 'productList']),
            ];
        });
    }

    /**
     * Create the payment row and, when paid with credit, spend it from the
     * customer's balance. Callers own the transaction and the validation.
     */
    public function recordPayment(Sale $sale, array $data): SalePayment
    {
        $payment = SalePayment::create([
            ...$data,
            'sale_id' => $sale->id,
            'user_id' => Auth::id(),
        ]);

        if ($payment->payment_method === 'credit') {
            $this->credits->record(
                $sale->customer_id,
                -(float) $payment->amount,
                "Pago de la venta #{$sale->id} con saldo a favor",
                payment: $payment,
            );
        }

        return $payment;
    }

    /**
     * Update an existing payment.
     */
    public function updatePayment(SalePayment $payment, array $data): array
    {
        return $this->runAction('Error al actualizar el pago', function () use ($payment, $data) {
            if (Gate::denies('update', $payment)) {
                throw new AuthorizationException('No tienes permisos para editar este pago.');
            }

            $sale = Sale::lockForUpdate()->findOrFail($payment->sale_id);
            $validated = $this->validatePaymentData($data, $sale, $payment);

            if ($payment->payment_method === 'credit' || $validated['payment_method'] === 'credit') {
                throw ValidationException::withMessages([
                    'payment_method' => 'Los pagos con saldo a favor no se editan: elimina el pago y regístralo de nuevo.',
                ]);
            }

            $oldAmount = (float) $payment->amount;
            $this->ensureCoversSettledRefund($sale, $oldAmount - (float) $validated['amount']);

            $payment->update(collect($validated)->except(['sale_id', 'user_id'])->all());
            $sale->updatePaymentStatus();
            $this->createPaymentUpdateNote($sale, $payment, $oldAmount);

            return [
                'success' => true,
                'type' => 'success',
                'message' => 'Pago actualizado exitosamente.',
                'payment' => $payment,
                'sale' => $sale->fresh(['payments', 'productList']),
            ];
        });
    }

    /**
     * Delete a payment.
     */
    public function deletePayment(SalePayment $payment): array
    {
        return $this->runAction('Error al eliminar el pago', function () use ($payment) {
            if (Gate::denies('delete', $payment)) {
                throw new AuthorizationException('No tienes permisos para eliminar este pago. Pide a un administrador que lo elimine.');
            }

            $sale = Sale::withTrashed()->lockForUpdate()->findOrFail($payment->sale_id);
            // Re-read under the lock so a double click cannot return credit twice.
            $payment = SalePayment::findOrFail($payment->id);
            $amount = (float) $payment->amount;
            $this->ensureCoversSettledRefund($sale, $amount);

            if ($payment->payment_method === 'credit') {
                $this->credits->record(
                    $sale->customer_id,
                    $amount,
                    "Pago con saldo a favor eliminado de la venta #{$sale->id}",
                    payment: $payment,
                );
            }

            $paymentDate = $payment->payment_date->format('d/m/Y');
            $payment->delete();
            $sale->updatePaymentStatus();
            $this->createPaymentDeletionNote($sale, $amount, $paymentDate);

            return [
                'success' => true,
                'type' => 'success',
                'message' => 'Pago eliminado exitosamente.',
                'sale' => $sale->fresh(['payments', 'productList']),
            ];
        });
    }

    /**
     * Mark a sale as fully paid.
     */
    public function markAsFullyPaid(Sale $sale): array
    {
        $remaining = $sale->remaining_balance;

        if ($remaining <= 0.01) {
            return [
                'success' => false,
                'type' => 'already-paid',
                'message' => 'La venta ya está completamente pagada.',
            ];
        }

        return $this->addPayment($sale, [
            'sale_id' => $sale->id,
            'amount' => $remaining,
            'payment_date' => BusinessTime::today(),
            'payment_method' => 'cash',
            'route_id' => $sale->route_id,
            'notes' => 'Pago completo automático',
        ]);
    }

    private function authorizeCollect(Sale $sale): void
    {
        if (Gate::denies('collect', $sale)) {
            throw new AuthorizationException('Solo puedes registrar pagos de ventas de tus rutas.');
        }
    }

    /**
     * Money handed back in a refund came from these payments, so they cannot
     * drop below it.
     */
    private function ensureCoversSettledRefund(Sale $sale, float $reduction): void
    {
        if ($reduction > 0 && $sale->refund()->where('settled_amount', '>', 0)->exists()
            && $sale->net_paid - $reduction < -0.01) {
            throw ValidationException::withMessages([
                'amount' => 'Este pago respalda dinero ya devuelto al cliente. Elimina primero la devolución de la venta.',
            ]);
        }
    }

    /*     /**
     * Get payment statistics for a sale.
     
    public function getSalePaymentStats(Sale $sale): array
    {
        $sale->loadMissing(['payments', 'productList']);

        $totalAmount = $sale->productList->sum('total_price');
        $totalPaid = $sale->total_paid;
        $remainingBalance = $sale->remaining_balance;
        $paymentCount = $sale->payments->count();

        $paymentProgress = $totalAmount > 0 ? ($totalPaid / $totalAmount) * 100 : 0;

        return [
            'total_amount' => $totalAmount,
            'tot    al_paid' => $totalPaid,
            'remaining_balance' => $remainingBalance,
            'payment_count' => $paymentCount,
            'payment_progress' => round($paymentProgress, 2),
            'is_fully_paid' => $sale->isFullyPaid(),
            'is_overpaid' => $sale->isOverpaid(),
            'overpaid_amount' => $sale->overpaid_amount,
            'last_payment_date' => $sale->payments->max('payment_date'),
        ];
    } */

    /**
     * Get payment history for a sale.
     */
    public function getSalePaymentHistory(Sale $sale): array
    {
        return $sale->payments()
            ->with(['user', 'route'])
            ->orderBy('payment_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * Validate payment data.
     */
    private function validatePaymentData(array $data, Sale $sale, ?SalePayment $current = null): array
    {
        // When updating, the payment being replaced frees up its own amount.
        $maxAllowedPayment = round($sale->remaining_balance + (float) $current?->amount, 2);

        $rules = [
            'sale_id' => 'required|exists:sales,id',
            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                "max:{$maxAllowedPayment}",
            ],
            'payment_date' => 'required|date|before_or_equal:today',
            'payment_method' => [
                'required',
                Rule::in(array_keys(SalePayment::PAYMENT_METHODS)),
            ],
            'route_id' => 'nullable|exists:routes,id',
            'notes' => 'nullable|string|max:1000',
        ];

        $messages = [
            'sale_id.required' => 'La venta es obligatoria.',
            'sale_id.exists' => 'La venta seleccionada no es válida.',
            'amount.required' => 'El monto es obligatorio.',
            'amount.numeric' => 'El monto debe ser un número.',
            'amount.min' => 'El monto debe ser mayor que 0.',
            'amount.max' => "El monto no puede exceder el saldo pendiente de $" . number_format($maxAllowedPayment, 2),
            'payment_date.required' => 'La fecha de pago es obligatoria.',
            'payment_date.date' => 'La fecha de pago debe ser una fecha válida.',
            'payment_date.before_or_equal' => 'La fecha de pago no puede ser futura.',
            'payment_method.required' => 'El método de pago es obligatorio.',
            'payment_method.in' => 'El método de pago seleccionado no es válido.',
            'route_id.exists' => 'La ruta seleccionada no es válida.',
            'notes.string' => 'Las notas deben ser texto.',
            'notes.max' => 'Las notas no pueden exceder 1000 caracteres.',
        ];

        return validator($data, $rules, $messages)->validate();
    }

    /**
     * Create a note about a payment.
     */
    private function createPaymentNote(Sale $sale, SalePayment $payment, ?string $customMessage = null): void
    {
        $user = Auth::user();
        $amount = number_format($payment->amount, 2);
        $method = $payment->payment_method_label;
        $date = $payment->payment_date->format('d/m/Y');

        $content = $customMessage ?? 'Pago de ' . $amount . ' recibido';
        $content .= ' (' . $method . ') el ' . $date;

        if ($payment->route) {
            $content .= ' en ruta: ' . $payment->route->title;
        }

        if ($user) {
            $content .= ' por ' . $user->name;
        }

        Note::create([
            'notable_type' => Sale::class,
            'notable_id' => $sale->id,
            'user_id' => Auth::id(),
            'content' => $content,
        ]);
    }

    /**
     * Create a note about a payment update.
     */
    private function createPaymentUpdateNote(Sale $sale, SalePayment $payment, float $oldAmount): void
    {
        $user = Auth::user();
        $oldAmountFormatted = number_format($oldAmount, 2);
        $newAmountFormatted = number_format($payment->amount, 2);

        $content = 'Pago actualizado de ' . $oldAmountFormatted . ' a ' . $newAmountFormatted;
        $content .= ' el ' . now()->toLocal()->format('d/m/Y H:i');

        if ($user) {
            $content .= ' por ' . $user->name;
        }

        Note::create([
            'notable_type' => Sale::class,
            'notable_id' => $sale->id,
            'user_id' => Auth::id(),
            'content' => $content,
        ]);
    }

    /**
     * Create a note about a payment deletion.
     */
    private function createPaymentDeletionNote(Sale $sale, float $amount, string $paymentDate): void
    {
        $user = Auth::user();
        $amountFormatted = number_format($amount, 2);

        $content = 'Pago de ' . $amountFormatted . ' del ' . $paymentDate . ' eliminado';
        $content .= ' el ' . now()->toLocal()->format('d/m/Y H:i');

        if ($user) {
            $content .= ' por ' . $user->name;
        }

        Note::create([
            'notable_type' => Sale::class,
            'notable_id' => $sale->id,
            'user_id' => Auth::id(),
            'content' => $content,
            'type' => 'payment'
        ]);
    }

    public function searchPayments(
        ?string $startDate = null,
        ?string $endDate = null,
        string $sortField = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 10
    ) {
        return $this->paymentsBetween($startDate, $endDate)
            ->with(['route', 'user', 'sale.customer'])
            ->orderBy($sortField, $sortDirection)
            ->paginate($perPage);
    }

    /**
     * New money received in the period, across every page of results.
     */
    public function getIncomeTotal(?string $startDate = null, ?string $endDate = null): float
    {
        return (float) $this->paymentsBetween($startDate, $endDate)
            ->whereIn('payment_method', array_keys(SalePayment::incomeMethods()))
            ->sum('amount');
    }

    /**
     * Cash handed back to customers through refunds in the period.
     */
    public function getCashRefundsTotal(?string $startDate = null, ?string $endDate = null): float
    {
        return (float) Refund::query()
            ->where('settlement_method', 'cash')
            ->when($startDate, fn ($q) => $q->where('created_at', '>=', BusinessTime::utcRange($startDate, $startDate)[0]))
            ->when($endDate, fn ($q) => $q->where('created_at', '<=', BusinessTime::utcRange($endDate, $endDate)[1]))
            ->sum('settled_amount');
    }

    private function paymentsBetween(?string $startDate, ?string $endDate): Builder
    {
        return SalePayment::query()
            ->when($startDate, fn ($q) => $q->whereDate('payment_date', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('payment_date', '<=', $endDate));
    }
}
