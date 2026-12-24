<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Refund;
use App\Models\SalePayment;
use Illuminate\Support\Collection;

class CustomerAccountService
{
    /**
     * Latest sales, payments and refunds of a customer in a single timeline.
     *
     * @return Collection<int, array{date: \Carbon\Carbon, type: string, sale_id: int, detail: string, amount: float}>
     */
    public function movements(Customer $customer, int $limit): Collection
    {
        $saleIds = $customer->sales()->select('id');

        $sales = $customer->sales()->latest()->limit($limit)->get()->toBase()->map(fn ($sale) => [
            'date' => $sale->created_at,
            'type' => 'sale',
            'sale_id' => $sale->id,
            'detail' => 'Venta',
            'amount' => (float) $sale->total_amount,
        ]);

        $payments = SalePayment::whereIn('sale_id', $saleIds)->latest()->limit($limit)->get()->toBase()->map(fn ($payment) => [
            'date' => $payment->created_at,
            'type' => 'payment',
            'sale_id' => $payment->sale_id,
            'detail' => 'Pago: ' . $payment->payment_method_label,
            'amount' => (float) $payment->amount,
        ]);

        $refunds = Refund::whereIn('sale_id', $saleIds)->latest()->limit($limit)->get()->toBase()->map(fn ($refund) => [
            'date' => $refund->created_at,
            'type' => 'refund',
            'sale_id' => $refund->sale_id,
            'detail' => $this->refundDetail($refund),
            'amount' => (float) $refund->refunded_amount,
        ]);

        return $sales->concat($payments)->concat($refunds)->sortByDesc('date')->take($limit)->values();
    }

    private function refundDetail(Refund $refund): string
    {
        $detail = $refund->refund_method === 'discount' ? 'Descuento' : 'Devolución de producto';

        return match ($refund->settlement_method) {
            'cash' => $detail . ' ($' . number_format((float) $refund->settled_amount, 2) . ' en efectivo)',
            'credit' => $detail . ' ($' . number_format((float) $refund->settled_amount, 2) . ' a saldo a favor)',
            default => $detail,
        };
    }
}
