<?php

namespace Tests\Feature;

use App\Livewire\Customers\UpdateCustomerModal;
use App\Livewire\Resources\Cameras\UpdateCameraModal;
use App\Livewire\Resources\Products\UpdateProductModal;
use App\Livewire\Settings\Users\UpdateUserModal;
use App\Models\BoxMovement;
use App\Models\Camera;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Route;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\RefundService;
use App\Services\SalePaymentService;
use App\Services\SaleService;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardInsightsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $carrier;
    private Customer $customer;
    private Product $product;
    private DashboardService $dashboard;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 16 Dec 2026, noon in central Mexico.
        $this->travelTo(Carbon::parse('2026-12-16 18:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
        $this->carrier = User::factory()->create(['role' => 'carrier']);
        $this->customer = Customer::factory()->create();
        $this->product = Product::factory()->create();
        $this->dashboard = app(DashboardService::class);
    }

    private function route(array $attributes = []): Route
    {
        return Route::factory()->create(['carrier_id' => $this->carrier->id, ...$attributes]);
    }

    private function sale(Route $route, float $quantity = 10, float $paid = 0, array $extra = [], ?User $by = null): Sale
    {
        $this->actingAs($by ?? $this->admin);
        $result = app(SaleService::class)->createSale([
            'customer_id' => $this->customer->id,
            'route_id' => $route->id,
            'paid_amount' => $paid,
            'products' => [['product_id' => $this->product->id, 'quantity' => $quantity, 'price_per_unit' => 10]],
            ...$extra,
        ]);
        $this->assertTrue($result['success'], $result['message']);

        return $result['sale']->fresh();
    }

    public function test_each_role_sees_only_its_own_dashboard(): void
    {
        $this->sale($this->route(), 10, 40);

        $this->actingAs($this->admin)->get('/dashboard')->assertOk()
            ->assertSee('Flujo de dinero')->assertSee('Pendientes de hoy');
        $this->actingAs(User::factory()->create(['role' => 'coordinator']))->get('/dashboard')->assertOk()
            ->assertSee('Pendientes de hoy')->assertDontSee('Flujo de dinero')->assertDontSee('Margen bruto');
        $this->actingAs($this->carrier)->get('/dashboard')->assertOk()
            ->assertSee('Efectivo a entregar')->assertDontSee('Pendientes de hoy')->assertDontSee('Flujo de dinero');
    }

    public function test_dashboards_work_without_any_data(): void
    {
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('Sin datos');
        $this->actingAs($this->carrier)->get('/dashboard')->assertOk()->assertSee('No tienes una ruta activa');
    }

    public function test_business_day_follows_central_mexico_and_not_utc(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 01:30:00', 'UTC')); // 16 Dec, 7:30 pm in Mexico

        $this->assertSame('2026-12-16', BusinessTime::today());
        [$start, $end] = BusinessTime::utcRange('2026-12-16', '2026-12-16');
        $this->assertSame('2026-12-16 06:00:00', $start->toDateTimeString());
        $this->assertSame('2026-12-17 05:59:59', $end->toDateTimeString());

        $sale = $this->sale($this->route(), 10, 50);
        $this->assertSame('2026-12-16', $sale->payments()->first()->payment_date->toDateString());
        $this->assertSame('16/12/2026 19:30', $sale->created_at->toLocal()->format('d/m/Y H:i'));

        [$from, $to] = BusinessTime::dates('today');
        $this->assertCount(1, app(SaleService::class)->searchSales(startDate: $from, endDate: $to));
        $this->assertSame(50.0, app(SalePaymentService::class)->getIncomeTotal($from, $to));
    }

    public function test_cash_to_hand_in_counts_only_cash_the_carrier_handled(): void
    {
        $oldRoute = $this->route(['status' => 'closed', 'created_at' => now()->subDays(3), 'closed_at' => now()->subDays(2)]);
        $oldSale = $this->sale($oldRoute);
        $route = $this->route();
        $this->travel(1)->hours();

        $sale = $this->sale($route, 10, 60, by: $this->carrier);
        $this->sale($route, 10, 30, ['payment_method' => 'transfer'], $this->carrier);
        $this->sale($route, 10, 25, by: $this->admin); // paid at the office
        $this->actingAs($this->carrier);
        app(SalePaymentService::class)->addPayment($oldSale, [
            'sale_id' => $oldSale->id, 'amount' => 20, 'payment_date' => BusinessTime::today(), 'payment_method' => 'cash', 'route_id' => $oldRoute->id,
        ]);
        $refund = app(RefundService::class)->createRefund([
            'sale_id' => $sale->id, 'refund_method' => 'product', 'settlement_method' => 'cash', 'reason' => 'dañado',
            'products' => [['product_id' => $this->product->id, 'quantity' => 5, 'price_per_unit' => 10]],
        ]);
        $this->assertTrue($refund['success'], $refund['message']);
        Expense::create(['route_id' => $route->id, 'user_id' => $this->carrier->id, 'description' => 'Gasolina', 'amount' => 15]);
        Expense::create(['route_id' => $route->id, 'user_id' => $this->admin->id, 'description' => 'Oficina', 'amount' => 99]);

        // 60 + 20 collected, 10 handed back (50 returned, 40 of it was debt), 15 spent
        $this->assertSame(
            ['collected' => 80.0, 'refunded' => 10.0, 'expenses' => 15.0, 'total' => 55.0],
            $this->dashboard->cashToHandIn($route->fresh())
        );
    }

    public function test_carrier_still_sees_the_route_closed_today(): void
    {
        $route = $this->route(['status' => 'closed', 'closed_at' => now()]);
        $this->assertTrue($route->is($this->dashboard->carrierRoute($this->carrier)));

        $this->travel(1)->days();
        $this->assertNull($this->dashboard->carrierRoute($this->carrier));
    }

    public function test_carrier_only_sees_debts_of_their_own_routes(): void
    {
        $own = $this->sale($this->route());
        $this->sale(Route::factory()->create());

        $debts = $this->dashboard->unpaidSales($this->carrier);
        $this->assertSame([$own->id], $debts->map(fn ($debt) => $debt['sale']->id)->all());
    }

    public function test_receivables_are_grouped_by_age_and_flag_expired_terms(): void
    {
        $route = $this->route();
        foreach ([40 => 10, 30 => 20, 8 => 30, 7 => 40, 0 => 50] as $daysAgo => $quantity) {
            $this->sale($route, $quantity)->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }
        $this->sale($route, 5, 50); // fully paid

        $debt = $this->dashboard->receivables();
        $this->assertSame(1500.0, $debt['total']);
        $this->assertSame([900.0, 500.0, 100.0], array_values($debt['buckets']));
        $this->assertSame(0.0, $debt['overdue'], 'without a payment term nothing is overdue');

        $this->customer->update(['payment_term_days' => 8]);
        $debt = $this->dashboard->receivables();
        $this->assertSame(300.0, $debt['overdue']); // 30 and 40 days; day 8 is still on time
        $this->assertSame(40, $debt['customers'][0]['oldest']);
    }

    public function test_boxes_held_by_customers_and_low_cameras(): void
    {
        $route = $this->route(['created_at' => now()->subHours(25)]);
        $camera = Camera::create(['name' => 'Norte', 'location' => 'x', 'box_stock' => 100, 'min_stock' => 50]);
        $noMinimum = Camera::create(['name' => 'Sur', 'location' => 'x', 'box_stock' => 1]);
        BoxMovement::create(['camera_id' => $camera->id, 'route_id' => $route->id, 'movement_type' => 'warehouse_to_route', 'quantity' => 51, 'moved_at' => now()]);
        $this->sale($route, extra: ['box_balance_delivered' => 10, 'box_balance_returned' => 3]);
        $this->customer->boxBalanceAdjustments()->create(['quantity' => 2, 'reason' => 'x', 'user_id' => $this->admin->id]);

        $boxes = $this->dashboard->boxesWithCustomers();
        $this->assertSame(9, $boxes['total']);
        $this->assertSame('2026-12-16', $boxes['customers'][0]['last_return']->toDateString());

        $stock = $this->dashboard->cameraStock()->keyBy(fn ($row) => $row['camera']->id);
        $this->assertSame([49, true], [$stock[$camera->id]['stock'], $stock[$camera->id]['low']]);
        $this->assertFalse($stock[$noMinimum->id]['low']);

        $active = $this->dashboard->activeRoutes()[0];
        $this->assertTrue($active['stale']);
        $this->assertSame([41, 3], [$active['full_boxes'], $active['empty_boxes']]);
    }

    public function test_month_is_compared_with_the_same_days_and_never_other_years(): void
    {
        $route = $this->route();
        $dated = function (string $date, float $quantity, float $paid) use ($route) {
            $sale = $this->sale($route, $quantity, $paid);
            $sale->forceFill(['created_at' => Carbon::parse("$date 18:00:00", 'UTC')])->save();
            $sale->payments()->update(['payment_date' => $date]);
        };
        $dated('2026-12-10', 10, 100);
        $dated('2026-11-16', 20, 0);
        $dated('2026-11-17', 40, 0); // after the same day last month
        $dated('2025-12-10', 80, 800);
        Expense::create(['route_id' => $route->id, 'user_id' => $this->admin->id, 'description' => 'x', 'amount' => 30]);

        ['current' => $now, 'previous' => $before] = $this->dashboard->monthComparison();
        $this->assertSame([100.0, 100.0, 30.0, 70.0], [$now['sold'], $now['collected'], $now['spent'], $now['net']]);
        $this->assertSame([200.0, 0.0], [$before['sold'], $before['collected']]);

        $weeks = $this->dashboard->weeklyTrend();
        $this->assertCount(8, $weeks);
        $this->assertSame(['sold' => 100.0, 'collected' => 100.0], $weeks['2026-12-07']);
        $this->assertSame(600.0, $weeks['2026-11-16']['sold']);
    }

    public function test_payments_with_credit_are_not_new_money(): void
    {
        $sale = $this->sale($this->route());
        SalePayment::create(['sale_id' => $sale->id, 'amount' => 40, 'payment_date' => BusinessTime::today(), 'payment_method' => 'credit', 'route_id' => $sale->route_id, 'user_id' => $this->admin->id]);

        $this->assertSame(0.0, $this->dashboard->monthComparison()['current']['collected']);
        $this->assertSame(0.0, $this->dashboard->resultsByCarrier()[0]['collected']);
        $this->assertSame(0.0, $this->dashboard->activeRoutes()[0]['collected']);
    }

    public function test_results_goals_and_rankings(): void
    {
        $this->carrier->update(['monthly_sales_goal' => 400]);
        $route = $this->route();
        $this->sale($route, 10, 25);
        Expense::create(['route_id' => $route->id, 'user_id' => $this->carrier->id, 'description' => 'x', 'amount' => 7]);

        $row = $this->dashboard->resultsByCarrier()[0];
        $this->assertSame([$this->carrier->name, 100.0, 25.0, 7.0, 400.0], [$row['name'], $row['sold'], $row['collected'], $row['spent'], $row['goal']]);
        $this->assertSame(25, $this->dashboard->goalProgress($this->carrier)['percent']);
        $this->assertNull($this->dashboard->goalProgress(User::factory()->create(['role' => 'carrier'])));
        $this->assertTrue($route->is($this->dashboard->resultsByRoute()[0]['route']));
        $this->assertEquals(100, $this->dashboard->topCustomers()[0]->sold);
        $this->assertEquals(10, $this->dashboard->topProducts()[0]->units);
    }

    public function test_inactive_customers_bought_before_but_not_lately(): void
    {
        Customer::factory()->create(); // never bought
        $sale = $this->sale($this->route());
        $this->assertSame(0, $this->dashboard->inactiveCustomers()['total']);

        $sale->forceFill(['created_at' => now()->subDays(31)])->save();
        $inactive = $this->dashboard->inactiveCustomers();
        $this->assertSame(1, $inactive['total']);
        $this->assertTrue($this->customer->is($inactive['customers'][0]['customer']));
    }

    public function test_margin_uses_the_cost_at_the_time_of_the_sale(): void
    {
        $route = $this->route();
        $this->sale($route); // no cost yet: cannot be measured
        $this->product->update(['cost' => 6]);
        $sale = $this->sale($route);
        $this->product->update(['cost' => 9]);

        $expected = ['margin' => 40.0, 'percent' => 40.0, 'costed_sales' => 1, 'sales' => 2];
        $this->assertSame($expected, $this->dashboard->monthMargin());

        // Editing the sale keeps its original cost.
        $result = app(SaleService::class)->updateSale($sale, [
            'customer_id' => $this->customer->id, 'route_id' => $route->id,
            'products' => [['product_id' => $this->product->id, 'quantity' => 20, 'price_per_unit' => 10]],
        ]);
        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame(80.0, $this->dashboard->monthMargin()['margin']);
    }

    public function test_optional_figures_can_be_set_and_cleared_from_the_forms(): void
    {
        $this->actingAs($this->admin);
        $camera = Camera::create(['name' => 'Norte', 'location' => 'x', 'box_stock' => 10]);
        $forms = [
            [UpdateProductModal::class, 'openUpdateProductModal', 'updateProduct', $this->product, 'cost', '12.50'],
            [UpdateCameraModal::class, 'openUpdateCameraModal', 'updateCamera', $camera, 'min_stock', '5'],
            [UpdateCustomerModal::class, 'openUpdateCustomerModal', 'updateCustomer', $this->customer, 'payment_term_days', '15'],
            [UpdateUserModal::class, 'openUpdateUserModal', 'updateUser', $this->carrier, 'monthly_sales_goal', '5000.00'],
        ];

        foreach ($forms as [$modal, $open, $save, $model, $field, $value]) {
            Livewire::test($modal)->call($open, $model->id)->set($field, $value)->call($save)->assertHasNoErrors();
            $this->assertEquals($value, $model->fresh()->$field, $field);

            Livewire::test($modal)->call($open, $model->id)->assertSet($field, $model->fresh()->$field)
                ->set($field, '')->call($save)->assertHasNoErrors();
            $this->assertNull($model->fresh()->$field, $field);
        }
    }

    public function test_optional_figures_reject_negative_values(): void
    {
        $this->actingAs($this->admin);
        foreach (['cost' => UpdateProductModal::class, 'payment_term_days' => UpdateCustomerModal::class] as $field => $modal) {
            [$open, $save, $id] = $field === 'cost'
                ? ['openUpdateProductModal', 'updateProduct', $this->product->id]
                : ['openUpdateCustomerModal', 'updateCustomer', Customer::factory()->create()->id];
            Livewire::test($modal)->call($open, $id)->set($field, '-1')->call($save)->assertHasErrors($field);
        }
    }
}
