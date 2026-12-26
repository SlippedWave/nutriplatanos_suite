<?php

namespace App\Services;

use App\Models\Camera;
use App\Models\Customer;
use App\Models\CustomerCredit;
use App\Models\Expense;
use App\Models\ProductList;
use App\Models\Refund;
use App\Models\Route;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only figures for the home dashboard. "Sold" is always net of refunds
 * and "collected" is new money, so it leaves out payments made with credit.
 */
class DashboardService
{
    private const STALE_ROUTE_HOURS = 24;
    private const INACTIVE_CUSTOMER_DAYS = 30;
    private const LIST_LIMIT = 5;
    private const CHART_WEEKS = 8;

    // ---------------------------------------------------------------- Carrier

    /** The carrier's open route or, once closed, the last one closed today. */
    public function carrierRoute(User $carrier): ?Route
    {
        return $carrier->routes()->where('status', Route::STATUS_ACTIVE)->latest()->first()
            ?? $carrier->routes()->where('status', Route::STATUS_CLOSED)
                ->whereBetween('closed_at', BusinessTime::utcRange(BusinessTime::today(), BusinessTime::today()))
                ->latest('closed_at')->first();
    }

    /**
     * Cash the carrier personally handled while the route was open, including
     * old debts collected along the way.
     */
    public function cashToHandIn(Route $route): array
    {
        $during = fn (Builder $query) => $query
            ->where('user_id', $route->carrier_id)
            ->where('created_at', '>=', $route->created_at)
            ->when($route->closed_at, fn ($q) => $q->where('created_at', '<=', $route->closed_at));

        $collected = (float) $during(SalePayment::query())->where('payment_method', 'cash')->sum('amount');
        $refunded = (float) $during(Refund::query())->where('settlement_method', 'cash')->sum('settled_amount');
        $expenses = (float) $route->expenses()->where('user_id', $route->carrier_id)->sum('amount');

        return [
            'collected' => $collected,
            'refunded' => $refunded,
            'expenses' => $expenses,
            'total' => round($collected - $refunded - $expenses, 2),
        ];
    }

    /** Month-to-date sales on the carrier's routes against their goal; null without one. */
    public function goalProgress(User $carrier): ?array
    {
        $goal = (float) $carrier->monthly_sales_goal;
        if ($goal <= 0) {
            return null;
        }

        [$start, $end] = BusinessTime::utcRange(...BusinessTime::dates('month'));
        $sold = (float) Sale::whereBetween('created_at', [$start, $end])
            ->whereIn('route_id', Route::withTrashed()->where('carrier_id', $carrier->id)->select('id'))
            ->sum('total_amount_excluding_refunds');

        return ['goal' => $goal, 'sold' => $sold, 'percent' => (int) floor($sold / $goal * 100)];
    }

    /** Unpaid sales, oldest first; only those on the carrier's routes when given. */
    public function unpaidSales(?User $carrier = null): Collection
    {
        return Sale::query()
            ->whereIn('payment_status', ['pending', 'partial'])
            ->when($carrier, fn ($q) => $q->whereHas('route', fn ($route) => $route->where('carrier_id', $carrier->id)))
            ->with(['customer' => fn ($q) => $q->withTrashed()])
            ->oldest()
            ->get()
            ->map(fn (Sale $sale) => $this->describeDebt($sale))
            ->filter(fn (array $debt) => $debt['amount'] > 0.01)
            ->values();
    }

    private function describeDebt(Sale $sale): array
    {
        $soldOn = $sale->created_at->toLocal()->startOfDay();
        $age = (int) $soldOn->diffInDays(BusinessTime::now()->startOfDay());
        $term = $sale->customer?->payment_term_days;

        return [
            'sale' => $sale,
            'customer' => $sale->customer,
            'amount' => round((float) $sale->total_amount_excluding_refunds - (float) $sale->paid_amount, 2),
            'age' => $age,
            'overdue' => $term !== null && $age > $term,
        ];
    }

    // ------------------------------------------------------------ Back office

    public function activeRoutes(): Collection
    {
        return Route::where('status', Route::STATUS_ACTIVE)
            ->with(['carrier' => fn ($q) => $q->withTrashed()])
            ->withSum('sales as sold', 'total_amount_excluding_refunds')
            ->oldest()
            ->get()
            ->map(fn (Route $route) => [
                'route' => $route,
                'sold' => (float) $route->sold,
                'collected' => (float) SalePayment::where('route_id', $route->id)
                    ->whereIn('payment_method', $this->incomeMethods())->sum('amount'),
                'full_boxes' => $route->netFullBoxesOnTruck(),
                'empty_boxes' => $route->netEmptyBoxesOnTruck(),
                'stale' => $route->created_at->lt(now()->subHours(self::STALE_ROUTE_HOURS)),
            ]);
    }

    /** What customers owe, by age of the sale, and who owes the most. */
    public function receivables(): array
    {
        $debts = $this->unpaidSales();

        return [
            'total' => (float) $debts->sum('amount'),
            'overdue' => (float) $debts->where('overdue', true)->sum('amount'),
            'buckets' => [
                '0 a 7 días' => (float) $debts->where('age', '<=', 7)->sum('amount'),
                '8 a 30 días' => (float) $debts->whereBetween('age', [8, 30])->sum('amount'),
                'Más de 30 días' => (float) $debts->where('age', '>', 30)->sum('amount'),
            ],
            'customers' => $debts->groupBy(fn (array $debt) => $debt['sale']->customer_id)
                ->map(fn (Collection $own) => [
                    'customer' => $own->first()['customer'],
                    'amount' => (float) $own->sum('amount'),
                    'oldest' => $own->max('age'),
                    'overdue' => (float) $own->where('overdue', true)->sum('amount'),
                ])
                ->sortBy([['overdue', 'desc'], ['oldest', 'desc'], ['amount', 'desc']])
                ->take(self::LIST_LIMIT)->values(),
        ];
    }

    /** Boxes customers still hold, and when each last gave some back. */
    public function boxesWithCustomers(): array
    {
        $holders = Customer::query()
            ->withSum('sales as delivered', 'boxes_delivered')
            ->withSum('sales as returned', 'boxes_returned')
            ->withSum('boxBalanceAdjustments as adjusted', 'quantity')
            ->withMax(['sales as last_return_at' => fn ($q) => $q->where('boxes_returned', '>', 0)], 'created_at')
            ->get()
            ->map(fn (Customer $customer) => [
                'customer' => $customer,
                'boxes' => (int) $customer->delivered - (int) $customer->returned + (int) $customer->adjusted,
                'last_return' => $customer->last_return_at ? Carbon::parse($customer->last_return_at, 'UTC')->toLocal() : null,
            ])
            ->filter(fn (array $row) => $row['boxes'] > 0)
            ->sortByDesc('boxes');

        return ['total' => $holders->sum('boxes'), 'customers' => $holders->take(self::LIST_LIMIT)->values()];
    }

    public function cameraStock(): Collection
    {
        return Camera::orderBy('name')->get()->map(function (Camera $camera) {
            $stock = $camera->getCurrentStock();

            return ['camera' => $camera, 'stock' => $stock, 'low' => $stock <= 0 || $camera->isBelowMinimum($stock)];
        });
    }

    // ------------------------------------------------------------------ Admin

    /** This month so far against the same days of last month. */
    public function monthComparison(): array
    {
        $today = BusinessTime::now();
        $sameDayLastMonth = $today->copy()->subMonthNoOverflow();

        return [
            'current' => $this->totals($today->copy()->startOfMonth()->toDateString(), $today->toDateString()),
            'previous' => $this->totals($sameDayLastMonth->copy()->startOfMonth()->toDateString(), $sameDayLastMonth->toDateString()),
        ];
    }

    private function totals(string $startDate, string $endDate): array
    {
        $range = BusinessTime::utcRange($startDate, $endDate);
        $payments = app(SalePaymentService::class);

        $collected = $payments->getIncomeTotal($startDate, $endDate);
        $refunded = $payments->getCashRefundsTotal($startDate, $endDate);
        $spent = (float) Expense::whereBetween('created_at', $range)->sum('amount');

        return [
            'sold' => (float) Sale::whereBetween('created_at', $range)->sum('total_amount_excluding_refunds'),
            'collected' => $collected,
            'refunded' => $refunded,
            'spent' => $spent,
            'net' => round($collected - $refunded - $spent, 2),
        ];
    }

    /**
     * Gross margin of this month's sales. Only sales whose every product had a
     * cost when sold can be measured; the counts tell how many that is.
     */
    public function monthMargin(): array
    {
        $sales = Sale::whereBetween('created_at', $this->monthRange())->with('productList')->get();
        $costed = $sales->filter(fn (Sale $sale) => $sale->productList->isNotEmpty()
            && $sale->productList->every(fn (ProductList $line) => $line->unit_cost !== null));

        $sold = (float) $costed->sum('total_amount_excluding_refunds');
        $cost = $costed->sum(fn (Sale $sale) => $sale->productList->sum(
            fn (ProductList $line) => (float) $line->quantity * (float) $line->unit_cost
        ));

        return [
            'margin' => round($sold - $cost, 2),
            'percent' => $sold > 0 ? round(($sold - $cost) / $sold * 100, 1) : null,
            'costed_sales' => $costed->count(),
            'sales' => $sales->count(),
        ];
    }

    public function creditOwed(): float
    {
        return (float) CustomerCredit::sum('amount');
    }

    /** Sold and collected per business week, oldest first. */
    public function weeklyTrend(): array
    {
        $first = BusinessTime::now()->startOfWeek()->subWeeks(self::CHART_WEEKS - 1);
        $weeks = collect(range(0, self::CHART_WEEKS - 1))
            ->mapWithKeys(fn (int $i) => [$first->copy()->addWeeks($i)->toDateString() => ['sold' => 0.0, 'collected' => 0.0]])
            ->all();

        $add = function (string $week, string $key, float $amount) use (&$weeks) {
            if (isset($weeks[$week])) {
                $weeks[$week][$key] += $amount;
            }
        };

        Sale::where('created_at', '>=', $first->copy()->utc())
            ->get(['created_at', 'total_amount_excluding_refunds'])
            ->each(fn (Sale $sale) => $add(
                $sale->created_at->toLocal()->startOfWeek()->toDateString(), 'sold', (float) $sale->total_amount_excluding_refunds
            ));

        SalePayment::whereDate('payment_date', '>=', $first->toDateString())
            ->whereIn('payment_method', $this->incomeMethods())
            ->get(['payment_date', 'amount'])
            ->each(fn (SalePayment $payment) => $add(
                $payment->payment_date->copy()->startOfWeek()->toDateString(), 'collected', (float) $payment->amount
            ));

        return $weeks;
    }

    public function resultsByCarrier(): Collection
    {
        $rows = $this->routeResults('routes.carrier_id');
        $carriers = User::withTrashed()->findMany($rows->keys())->keyBy('id');

        return $rows->map(fn (array $row, int $id) => [
            ...$row,
            'name' => $carriers[$id]->name ?? 'Usuario eliminado',
            'goal' => (float) ($carriers[$id]->monthly_sales_goal ?? 0) ?: null,
        ])->sortByDesc('sold')->values();
    }

    public function resultsByRoute(): Collection
    {
        $rows = $this->routeResults('routes.id');
        $routes = Route::withTrashed()->with(['carrier' => fn ($q) => $q->withTrashed()])->findMany($rows->keys())->keyBy('id');

        return $rows->map(fn (array $row, int $id) => [...$row, 'route' => $routes[$id]])
            ->sortByDesc('sold')->take(self::LIST_LIMIT)->values();
    }

    /** @return Collection<int, array{sold: float, refunded: float, collected: float, spent: float}> */
    private function routeResults(string $key): Collection
    {
        $range = $this->monthRange();
        $sum = fn (Builder $query, string $table, string $column) => $query
            ->join('routes', 'routes.id', '=', "{$table}.route_id")
            ->groupBy($key)
            ->selectRaw("{$key} as group_id, SUM({$table}.{$column}) as total")
            ->toBase()->pluck('total', 'group_id');

        [$startDate, $endDate] = BusinessTime::dates('month');
        $sales = fn () => Sale::whereBetween('sales.created_at', $range);
        $columns = [
            'sold' => $sum($sales(), 'sales', 'total_amount_excluding_refunds'),
            'refunded' => $sum($sales(), 'sales', 'refunded_amount'),
            'collected' => $sum(SalePayment::whereIn('payment_method', $this->incomeMethods())
                ->whereDate('payment_date', '>=', $startDate)
                ->whereDate('payment_date', '<=', $endDate), 'sale_payments', 'amount'),
            'spent' => $sum(Expense::whereBetween('expenses.created_at', $range), 'expenses', 'amount'),
        ];

        return collect($columns)->flatMap(fn (Collection $totals) => $totals->keys())->unique()
            ->mapWithKeys(fn (int $id) => [$id => array_map(fn (Collection $totals) => (float) ($totals[$id] ?? 0), $columns)]);
    }

    public function topCustomers(): Collection
    {
        return Sale::whereBetween('created_at', $this->monthRange())
            ->selectRaw('customer_id, SUM(total_amount_excluding_refunds) as sold')
            ->groupBy('customer_id')->orderByDesc('sold')->limit(self::LIST_LIMIT)
            ->with(['customer' => fn ($q) => $q->withTrashed()])
            ->get();
    }

    /** By amount sold before refunds, since a refund may not name a product. */
    public function topProducts(): Collection
    {
        return ProductList::query()
            ->where('listable_type', Sale::class)
            ->whereIn('listable_id', Sale::whereBetween('created_at', $this->monthRange())->select('id'))
            ->selectRaw('product_id, SUM(quantity) as units, SUM(quantity * price_per_unit) as sold')
            ->groupBy('product_id')->orderByDesc('sold')->limit(self::LIST_LIMIT)
            ->with('product')
            ->get();
    }

    /** Active customers who used to buy and haven't lately, most recent first. */
    public function inactiveCustomers(): array
    {
        $customers = Customer::where('active', true)
            ->withMax('sales as last_sale_at', 'created_at')
            ->whereHas('sales')
            ->whereDoesntHave('sales', fn ($q) => $q->where('created_at', '>=', now()->subDays(self::INACTIVE_CUSTOMER_DAYS)))
            ->orderByDesc('last_sale_at')
            ->get()
            ->map(fn (Customer $customer) => [
                'customer' => $customer,
                'last_sale' => Carbon::parse($customer->last_sale_at, 'UTC')->toLocal(),
            ]);

        return ['total' => $customers->count(), 'customers' => $customers->take(self::LIST_LIMIT)];
    }

    // ---------------------------------------------------------------- Helpers

    private function monthRange(): array
    {
        return BusinessTime::utcRange(...BusinessTime::dates('month'));
    }

    private function incomeMethods(): array
    {
        return array_keys(SalePayment::incomeMethods());
    }
}
