<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Route;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\RefundService;
use App\Services\SalePaymentService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Follows the customer's money through sales, payments, refunds and credit.
 */
class SalesMoneyFlowTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;
    private Route $route;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = Customer::factory()->create();
        $this->route = Route::factory()->create();
        $this->product = Product::factory()->create();
        $this->actingAs(User::factory()->admin()->create());
    }

    private function saleData(float $quantity = 10, array $extra = []): array
    {
        return [
            'customer_id' => $this->customer->id,
            'route_id' => $this->route->id,
            'products' => [['product_id' => $this->product->id, 'quantity' => $quantity, 'price_per_unit' => 10]],
            ...$extra,
        ];
    }

    private function sale(float $paid = 0): Sale
    {
        $result = app(SaleService::class)->createSale($this->saleData(10, ['paid_amount' => $paid]));
        $this->assertTrue($result['success'], $result['message']);

        return $result['sale']->fresh();
    }

    private function returnProduct(Sale $sale, float $quantity, ?string $settlement = null): array
    {
        return app(RefundService::class)->createRefund($this->refundData($sale, $quantity, $settlement));
    }

    private function refundData(Sale $sale, float $quantity, ?string $settlement = null, float $price = 10): array
    {
        return [
            'sale_id' => $sale->id,
            'refund_method' => 'product',
            'settlement_method' => $settlement,
            'reason' => 'producto dañado',
            'products' => [['product_id' => $this->product->id, 'quantity' => $quantity, 'price_per_unit' => $price]],
        ];
    }

    private function pay(Sale $sale, float $amount, string $method = 'cash'): array
    {
        return app(SalePaymentService::class)->addPayment($sale, [
            'sale_id' => $sale->id,
            'amount' => $amount,
            'payment_date' => now()->toDateString(),
            'payment_method' => $method,
        ]);
    }

    public function test_upfront_payment_keeps_the_chosen_method(): void
    {
        app(SaleService::class)->createSale($this->saleData(10, ['paid_amount' => 40, 'payment_method' => 'transfer']));

        $this->assertDatabaseHas('sale_payments', ['amount' => 40, 'payment_method' => 'transfer']);
    }

    public function test_upfront_payment_cannot_exceed_the_total(): void
    {
        $result = app(SaleService::class)->createSale($this->saleData(10, ['paid_amount' => 101]));

        $this->assertArrayHasKey('paid_amount', $result['validation-errors']);
        $this->assertSame(0, Sale::count());
    }

    public function test_returning_a_paid_sale_requires_choosing_how_to_give_the_money_back(): void
    {
        $result = $this->returnProduct($this->sale(paid: 100), 2);

        $this->assertArrayHasKey('settlement_method', $result['validation-errors']);
        $this->assertSame(0, Refund::count());
    }

    public function test_cash_return_on_a_paid_sale_is_reported_as_money_out(): void
    {
        $sale = $this->sale(paid: 100);
        $result = $this->returnProduct($sale, 1.5, 'cash');

        $this->assertTrue($result['success'], $result['message']);
        $sale->refresh();
        $this->assertSame('paid', $sale->payment_status);
        $this->assertEqualsWithDelta(85, (float) $sale->paid_amount, 0.001);
        $this->assertEqualsWithDelta(0, $sale->remaining_balance, 0.001);
        $this->assertEqualsWithDelta(100, app(SalePaymentService::class)->getIncomeTotal(), 0.001);
        $this->assertEqualsWithDelta(15, app(SalePaymentService::class)->getCashRefundsTotal(), 0.001);
        $this->assertEqualsWithDelta(0, $this->customer->creditBalance(), 0.001);
    }

    public function test_return_cancels_debt_before_giving_money_back(): void
    {
        $sale = $this->sale(paid: 60); // owes 40
        $result = $this->returnProduct($sale, 7, 'credit'); // returns 70

        $this->assertEqualsWithDelta(30, (float) $result['refund']->settled_amount, 0.001);
        $this->assertEqualsWithDelta(30, $this->customer->creditBalance(), 0.001);
        $this->assertEqualsWithDelta(0, $sale->fresh()->remaining_balance, 0.001);
    }

    public function test_full_return_of_an_unpaid_sale_leaves_no_debt(): void
    {
        $this->returnProduct($sale = $this->sale(), 10);

        $this->assertSame('paid', $sale->fresh()->payment_status);
        $this->assertEqualsWithDelta(0, $this->customer->pendingAmount(), 0.001);
    }

    public function test_credit_pays_another_sale_without_counting_as_income_twice(): void
    {
        $this->returnProduct($this->sale(paid: 100), 3, 'credit');
        $next = $this->sale();

        $tooMuch = $this->pay($next, 31, 'credit');
        $this->assertFalse($tooMuch['success']);
        $this->assertSame(1, SalePayment::count());

        $this->assertTrue($this->pay($next, 30, 'credit')['success']);
        $this->assertEqualsWithDelta(0, $this->customer->creditBalance(), 0.001);
        $this->assertEqualsWithDelta(70, $this->customer->pendingAmount(), 0.001);
        $this->assertEqualsWithDelta(100, app(SalePaymentService::class)->getIncomeTotal(), 0.001);

        $creditPayment = SalePayment::where('payment_method', 'credit')->first();
        $this->assertTrue(app(SalePaymentService::class)->deletePayment($creditPayment)['success']);
        $this->assertEqualsWithDelta(30, $this->customer->creditBalance(), 0.001);
    }

    public function test_refund_whose_credit_was_spent_cannot_be_deleted(): void
    {
        $refund = $this->returnProduct($this->sale(paid: 100), 3, 'credit')['refund'];
        $this->pay($this->sale(), 20, 'credit');

        $this->assertFalse(app(RefundService::class)->deleteRefund($refund->id)['success']);
        $this->assertNotSoftDeleted($refund);
        $this->assertEqualsWithDelta(10, $this->customer->creditBalance(), 0.001);
    }

    public function test_updating_a_return_adjusts_the_credit_granted(): void
    {
        $sale = $this->sale(paid: 100);
        $refund = $this->returnProduct($sale, 3, 'credit')['refund'];

        $this->assertTrue(app(RefundService::class)->updateRefund($refund, $this->refundData($sale, 5, 'credit'))['success']);
        $this->assertEqualsWithDelta(50, $this->customer->creditBalance(), 0.001);

        app(RefundService::class)->updateRefund($refund, $this->refundData($sale, 5, 'cash'));
        $this->assertEqualsWithDelta(0, $this->customer->creditBalance(), 0.001);

        $this->assertTrue(app(RefundService::class)->deleteRefund($refund->id)['success']);
        $this->assertEqualsWithDelta(100, (float) $sale->fresh()->paid_amount, 0.001);
    }

    public function test_returns_are_limited_to_what_was_sold(): void
    {
        $sale = $this->sale();

        $this->assertFalse($this->returnProduct($sale, 10.5)['success']);
        $this->assertFalse(app(RefundService::class)->createRefund($this->refundData($sale, 1, null, 11))['success']);
        $foreign = $this->refundData($sale, 1);
        $foreign['products'][0]['product_id'] = Product::factory()->create()->id;
        $this->assertFalse(app(RefundService::class)->createRefund($foreign)['success']);
        $this->assertSame(0, Refund::count());
    }

    public function test_a_sale_accepts_a_single_refund(): void
    {
        $sale = $this->sale();
        $this->assertTrue($this->returnProduct($sale, 1)['success']);
        $this->assertFalse($this->returnProduct($sale, 1)['success']);
        $this->assertSame(1, Refund::count());
    }

    public function test_payment_cannot_exceed_the_balance_after_a_discount(): void
    {
        $sale = $this->sale();
        app(RefundService::class)->createRefund([
            'sale_id' => $sale->id, 'refund_method' => 'discount', 'refunded_amount' => 30, 'reason' => 'x',
        ]);

        $this->assertFalse($this->pay($sale, 71)['success']);
        $this->assertTrue($this->pay($sale, 70)['success']);
        $this->assertSame('paid', $sale->fresh()->payment_status);
    }

    public function test_sale_with_payments_cannot_be_deleted_until_they_are_removed(): void
    {
        $sale = $this->sale(paid: 40);

        $result = app(SaleService::class)->deleteSale($sale);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('1 pago(s)', $result['message']);
        $this->assertNotSoftDeleted($sale);

        app(SalePaymentService::class)->deletePayment($sale->payments()->first());
        $this->assertTrue(app(SaleService::class)->deleteSale($sale)['success']);
        $this->assertSoftDeleted($sale);
    }

    public function test_payment_backing_a_settled_refund_cannot_be_deleted(): void
    {
        $sale = $this->sale(paid: 100);
        $this->returnProduct($sale, 2, 'cash');

        $this->assertFalse(app(SalePaymentService::class)->deletePayment($sale->payments()->first())['success']);
        $this->assertFalse(app(SaleService::class)->deleteSale($sale)['success']);
    }

    public function test_sale_cannot_be_reduced_below_what_was_paid(): void
    {
        $sale = $this->sale(paid: 60);

        $result = app(SaleService::class)->updateSale($sale, $this->saleData(5));
        $this->assertArrayHasKey('products', $result['validation-errors']);
        $this->assertTrue(app(SaleService::class)->updateSale($sale, $this->saleData(6))['success']);
        $this->assertSame('paid', $sale->fresh()->payment_status);
    }

    public function test_editing_does_not_revalidate_boxes_that_did_not_increase(): void
    {
        $sale = $this->sale();
        $sale->update(['boxes_delivered' => 5]); // the truck no longer has them

        $service = app(SaleService::class);
        $this->assertTrue($service->updateSale($sale, $this->saleData(12, ['box_balance_delivered' => 5]))['success']);
        $this->assertFalse($service->updateSale($sale, $this->saleData(12, ['box_balance_delivered' => 6]))['success']);
    }

    public function test_customer_cannot_change_once_credit_is_involved(): void
    {
        $sale = $this->sale(paid: 100);
        $this->returnProduct($sale, 2, 'credit');

        $data = $this->saleData(10, ['customer_id' => Customer::factory()->create()->id]);
        $this->assertArrayHasKey('customer_id', app(SaleService::class)->updateSale($sale, $data)['validation-errors']);
    }
}
