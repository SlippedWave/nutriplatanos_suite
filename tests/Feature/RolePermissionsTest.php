<?php

namespace Tests\Feature;

use App\Livewire\Accounting\Expenses\Tables\ExpensesTable;
use App\Livewire\Customers\AccountStatement;
use App\Livewire\Refunds\CreateRefundModal;
use App\Livewire\Refunds\UpdateRefundModal;
use App\Livewire\Sales\CreateSaleModal;
use App\Livewire\Sales\DeleteSaleModal;
use App\Livewire\Sales\PaymentHistoryModal;
use App\Livewire\Sales\Tables\SalesTable;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Route;
use App\Models\Sale;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\RefundService;
use App\Services\SalePaymentService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Route $route;
    private Sale $sale;
    private array $saleData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->carrier()->create();
        $this->route = Route::factory()->create(['carrier_id' => $this->owner->id]);
        $this->saleData = [
            'customer_id' => Customer::factory()->create()->id,
            'route_id' => $this->route->id,
            'products' => [['product_id' => Product::factory()->create()->id, 'quantity' => 10, 'price_per_unit' => 10]],
        ];
        $this->actingAs($this->owner);
        $this->sale = app(SaleService::class)->createSale($this->saleData)['sale'];
    }

    private function user(string $who): User
    {
        return match ($who) {
            'owner' => $this->owner,
            'other carrier' => User::factory()->carrier()->create(),
            default => User::factory()->{$who}()->create(),
        };
    }

    public static function access(): array
    {
        // who, route closed, may operate (sales/expenses), may refund and collect
        return [
            'admin' => ['admin', false, true, true],
            'admin, closed route' => ['admin', true, true, true],
            'coordinator' => ['coordinator', false, true, true],
            'coordinator, closed route' => ['coordinator', true, true, true],
            'owner' => ['owner', false, true, true],
            'owner, closed route' => ['owner', true, false, true],
            'other carrier' => ['other carrier', false, false, false],
        ];
    }

    #[DataProvider('access')]
    public function test_services_enforce_who_can_do_what(string $who, bool $closed, bool $operate, bool $refund): void
    {
        if ($closed) {
            $this->route->update(['status' => Route::STATUS_CLOSED, 'closed_at' => now()]);
        }
        $user = $this->user($who);
        $this->actingAs($user);

        $expense = ['route_id' => $this->route->id, 'amount' => 50, 'description' => 'gasolina'];
        $this->assertSame($operate, app(ExpenseService::class)->createExpense($expense)['success']);
        $this->assertSame($operate, app(SaleService::class)->createSale($this->saleData)['success']);
        $this->assertSame($operate, app(SaleService::class)->updateSale($this->sale, $this->saleData)['success']);

        $result = app(RefundService::class)->createRefund([
            'sale_id' => $this->sale->id, 'refund_method' => 'discount', 'refunded_amount' => 10, 'reason' => 'x',
        ]);
        $this->assertSame($refund, $result['success']);
        $this->assertSame($refund ? 200 : 403, $this->get(route('routes.show', $this->route))->status());

        $this->assertSame($operate, app(SaleService::class)->deleteSale($this->sale)['success']);
    }

    #[DataProvider('access')]
    public function test_buttons_match_the_permissions(string $who, bool $closed, bool $operate): void
    {
        if ($closed) {
            $this->route->update(['status' => Route::STATUS_CLOSED, 'closed_at' => now()]);
        }
        $this->actingAs($this->user($who));

        $expenses = Livewire::test(ExpensesTable::class, ['route_id' => $this->route->id]);
        $operate && !$closed ? $expenses->assertSee('Crear nuevo gasto') : $expenses->assertDontSee('Crear nuevo gasto');

        $sales = Livewire::test(SalesTable::class, ['route_id' => $this->route->id]);
        $operate ? $sales->assertSeeHtml('aria-label="Editar venta"') : $sales->assertDontSeeHtml('aria-label="Editar venta"');
    }

    public function test_accounting_shows_the_create_expense_button(): void
    {
        foreach (['admin', 'coordinator'] as $role) {
            $this->actingAs($this->user($role));
            Livewire::test(ExpensesTable::class, ['hideFilters' => true])->assertSee('Crear nuevo gasto');
        }
        $this->withSession(['auth.password_confirmed_at' => time()])->get(route('accounting.index'))->assertOk();
    }

    public function test_carrier_expense_is_always_under_their_name(): void
    {
        $result = app(ExpenseService::class)->createExpense([
            'user_id' => $this->user('admin')->id, 'route_id' => $this->route->id, 'amount' => 5, 'description' => 'x',
        ]);
        $this->assertSame($this->owner->id, $result['expense']->user_id);
    }

    public function test_carrier_can_delete_only_recent_payments(): void
    {
        $service = app(SalePaymentService::class);
        $pay = fn () => $service->addPayment($this->sale, [
            'sale_id' => $this->sale->id, 'amount' => 10, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash',
        ])['payment'];

        $old = $pay();
        $this->travel(25)->hours();
        $this->assertFalse($service->deletePayment($old)['success']);
        $this->assertTrue($service->deletePayment($pay())['success']);
    }

    public function test_customers_are_listed_alphabetically_when_creating_a_sale(): void
    {
        Customer::query()->update(['name' => 'Mango']);
        Customer::factory()->create(['name' => 'Zapote']);
        Customer::factory()->create(['name' => 'Aguacate']);
        Customer::factory()->create(['name' => 'Baja', 'active' => false]);

        Livewire::test(CreateSaleModal::class, ['contextRouteId' => $this->route->id])
            ->assertViewHas('customers', fn ($customers) => array_column($customers, 'name') === ['Aguacate', 'Mango', 'Zapote']);
    }

    public function test_delete_modal_explains_why_it_is_blocked(): void
    {
        app(SalePaymentService::class)->markAsFullyPaid($this->sale);

        Livewire::test(DeleteSaleModal::class)
            ->call('openDeleteModal', $this->sale->id)
            ->assertSee('No se puede eliminar esta venta porque tiene 1 pago(s)')
            ->call('deleteSale')
            ->assertSet('showDeleteModal', true);
        $this->assertNotSoftDeleted($this->sale);

        Livewire::test(PaymentHistoryModal::class)
            ->call('openPaymentHistoryModal', $this->sale->id)
            ->assertSeeHtml('aria-label="Eliminar pago"')
            ->call('deletePayment', $this->sale->payments()->first()->id)
            ->assertDispatched('sales-info-updated');
        $this->assertSame(0, $this->sale->payments()->count());
    }

    public function test_refund_modals_show_the_customer_and_edit_returned_products(): void
    {
        app(SalePaymentService::class)->markAsFullyPaid($this->sale);

        Livewire::test(CreateRefundModal::class)
            ->call('openCreateRefundModal', $this->sale->id)
            ->assertSee($this->sale->customer->name)
            ->assertDontSee($this->owner->name)
            ->set('refund_products.0.quantity', '2.5')
            ->set('reason', 'golpeado')
            ->call('createRefund')
            ->assertHasErrors('settlement_method')
            ->set('settlement_method', 'credit')
            ->call('createRefund')
            ->assertSet('showCreateModal', false)
            ->assertDispatched('refunds-info-updated');

        $refund = Refund::sole();
        $this->assertEqualsWithDelta(25, (float) $refund->refunded_amount, 0.001);

        Livewire::test(UpdateRefundModal::class)
            ->call('openUpdateRefundModal', $refund->id)
            ->set('refund_products.0.quantity', '4')
            ->call('updateRefund')
            ->assertSet('showUpdateModal', false);
        $this->assertEqualsWithDelta(40, $this->sale->customer->creditBalance(), 0.001);

        Livewire::test(AccountStatement::class, ['customerId' => $this->sale->customer_id])
            ->assertSee('$40.00')->assertSee('a saldo a favor');
    }

    /**
     * A refreshed table must keep its banner and modals; recreating them wiped
     * the confirmation message of every successful action.
     */
    public function test_refreshing_tables_keeps_their_banner_and_modals(): void
    {
        foreach ([SalesTable::class, ExpensesTable::class] as $table) {
            $component = Livewire::test($table, ['route_id' => $this->route->id]);
            $before = $component->snapshot['memo']['children'];
            $component->call('$refresh');

            $this->assertNotEmpty($before);
            $this->assertEquals($before, $component->snapshot['memo']['children']);
        }
    }
}
