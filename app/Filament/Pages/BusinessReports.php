<?php

namespace App\Filament\Pages;

use App\Enums\CustomerType;
use App\Enums\OrderStatus;
use App\Models\CostMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PartnerGoodsEntry;
use App\Services\Employees\EmployeeCostService;
use App\Services\Reports\TrendService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class BusinessReports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = 'Contabilità';

    protected static ?string $navigationLabel = 'Analisi economica';

    protected static ?string $title = 'Analisi economica';

    protected string $view = 'filament.pages.business-reports';

    protected Width|string|null $maxContentWidth = Width::Full;

    public string $month;

    public string $periodType = 'month';

    public ?string $referenceDate = null;

    public string $customerType = 'all';

    public ?string $dailyFrom = null;

    public ?string $dailyTo = null;

    public ?string $selectedDay = null;

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->hasAdminPanelRole() === true;
    }

    public function mount(): void
    {
        $this->month = now()->format('Y-m');
        $this->referenceDate = now()->toDateString();
    }

    public function resetDailyRange(): void
    {
        $this->dailyFrom = null;
        $this->dailyTo = null;
    }

    public function showDay(string $date): void
    {
        $this->selectedDay = $date;
    }

    public function closeDay(): void
    {
        $this->selectedDay = null;
    }

    public function summary(): array
    {
        return $this->summaryFor(...$this->range());
    }

    public function trends(): array
    {
        [$from, $to] = $this->range();
        $current = $this->summaryFor($from, $to);
        [$previousFrom, $previousTo] = $this->previousRange($from, $to);
        $previous = $this->summaryFor($previousFrom, $previousTo);
        $lowerIsBetter = ['tax', 'purchaseTax', 'discounts', 'costOfGoods', 'extraCosts', 'personnelCosts', 'operatingCosts'];

        return collect($current)
            ->only([
                'revenue',
                'grossRevenue',
                'tax',
                'purchaseTax',
                'vatBalance',
                'discounts',
                'costOfGoods',
                'grossMargin',
                'extraCosts',
                'personnelCosts',
                'operatingCosts',
                'netResult',
            ])
            ->mapWithKeys(fn ($value, string $key): array => [
                $key => app(TrendService::class)->compare(
                    (float) $value,
                    (float) ($previous[$key] ?? 0),
                    in_array($key, $lowerIsBetter, true),
                ),
            ])
            ->all();
    }

    public function products(): Collection
    {
        [$from, $to] = $this->range();
        $rows = collect();

        if ($this->includesCustomers()) {
            $rows = $rows->concat(
                DB::table('order_items')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->join('customers', 'customers.id', '=', 'orders.customer_id')
                    ->where('orders.status', OrderStatus::Paid->value)
                    ->whereBetween('orders.paid_at', [$from->startOfDay(), $to->endOfDay()])
                    ->when($this->customerTypeValue(), fn ($query, string $type) => $query->where('customers.type', $type))
                    ->selectRaw("'customer' as source, order_items.product_id, order_items.product_name, order_items.unit_of_measure_symbol, SUM(order_items.quantity) as quantity, SUM(order_items.line_net) as revenue, SUM(order_items.purchase_cost_net) as cost")
                    ->groupBy('order_items.product_id', 'order_items.product_name', 'order_items.unit_of_measure_symbol')
                    ->get()
            );
        }

        if ($this->includesPartners()) {
            $rows = $rows->concat(
                DB::table('partner_goods_entries')
                    ->join('products', 'products.id', '=', 'partner_goods_entries.product_id')
                    ->join('unit_of_measures', 'unit_of_measures.id', '=', 'products.default_unit_of_measure_id')
                    ->whereBetween('partner_goods_entries.delivered_on', [$from->toDateString(), $to->toDateString()])
                    ->selectRaw("'partner' as source, products.id as product_id, products.name as product_name, unit_of_measures.symbol as unit_of_measure_symbol, SUM(partner_goods_entries.quantity) as quantity, SUM(partner_goods_entries.total_net) as revenue, SUM(partner_goods_entries.total_cost_net) as cost")
                    ->groupBy('products.id', 'products.name', 'unit_of_measures.symbol')
                    ->get()
            );
        }

        return $rows
            ->groupBy(fn (object $row): string => $row->product_id.'|'.$row->unit_of_measure_symbol)
            ->map(function (Collection $group): object {
                $first = $group->first();
                $revenue = (float) $group->sum('revenue');
                $cost = (float) $group->sum('cost');

                return (object) [
                    'product_name' => $first->product_name,
                    'unit_of_measure_symbol' => $first->unit_of_measure_symbol,
                    'quantity' => (float) $group->sum('quantity'),
                    'revenue' => $revenue,
                    'cost' => $cost,
                    'margin' => $revenue - $cost,
                ];
            })
            ->sortByDesc('margin')
            ->values();
    }

    public function categories(): Collection
    {
        [$from, $to] = $this->range();
        $rows = collect();

        if ($this->includesCustomers()) {
            $rows = $rows->concat(
                DB::table('order_items')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->join('products', 'products.id', '=', 'order_items.product_id')
                    ->join('product_categories', 'product_categories.id', '=', 'products.product_category_id')
                    ->join('customers', 'customers.id', '=', 'orders.customer_id')
                    ->where('orders.status', OrderStatus::Paid->value)
                    ->whereBetween('orders.paid_at', [$from->startOfDay(), $to->endOfDay()])
                    ->when($this->customerTypeValue(), fn ($query, string $type) => $query->where('customers.type', $type))
                    ->selectRaw('product_categories.id, product_categories.name, SUM(order_items.line_net) as revenue, SUM(order_items.purchase_cost_net) as cost')
                    ->groupBy('product_categories.id', 'product_categories.name')
                    ->get()
            );
        }

        if ($this->includesPartners()) {
            $rows = $rows->concat(
                DB::table('partner_goods_entries')
                    ->join('products', 'products.id', '=', 'partner_goods_entries.product_id')
                    ->join('product_categories', 'product_categories.id', '=', 'products.product_category_id')
                    ->whereBetween('partner_goods_entries.delivered_on', [$from->toDateString(), $to->toDateString()])
                    ->selectRaw('product_categories.id, product_categories.name, SUM(partner_goods_entries.total_net) as revenue, SUM(partner_goods_entries.total_cost_net) as cost')
                    ->groupBy('product_categories.id', 'product_categories.name')
                    ->get()
            );
        }

        return $rows
            ->groupBy('id')
            ->map(function (Collection $group): object {
                $revenue = (float) $group->sum('revenue');
                $cost = (float) $group->sum('cost');

                return (object) [
                    'name' => $group->first()->name,
                    'revenue' => $revenue,
                    'cost' => $cost,
                    'margin' => $revenue - $cost,
                ];
            })
            ->sortByDesc('margin')
            ->values();
    }

    public function customers(): Collection
    {
        [$from, $to] = $this->range();
        $rows = collect();

        if ($this->includesCustomers()) {
            $rows = $rows->concat(
                DB::table('orders')
                    ->join('customers', 'customers.id', '=', 'orders.customer_id')
                    ->where('orders.status', OrderStatus::Paid->value)
                    ->whereBetween('orders.paid_at', [$from->startOfDay(), $to->endOfDay()])
                    ->when($this->customerTypeValue(), fn ($query, string $type) => $query->where('customers.type', $type))
                    ->selectRaw('customers.id, customers.company_name, customers.first_name, customers.last_name, COUNT(orders.id) as orders_count, SUM(orders.total_net) as revenue, SUM(orders.gross_margin) as margin')
                    ->groupBy('customers.id', 'customers.company_name', 'customers.first_name', 'customers.last_name')
                    ->get()
                    ->map(fn (object $row): object => (object) [
                        'row_key' => 'customer-'.$row->id,
                        'display_name' => filled($row->company_name)
                            ? $row->company_name
                            : trim($row->first_name.' '.$row->last_name),
                        'recipient_type' => 'Cliente',
                        'orders_count' => $row->orders_count,
                        'revenue' => $row->revenue,
                        'margin' => $row->margin,
                    ])
            );
        }

        if ($this->includesPartners()) {
            $rows = $rows->concat(
                DB::table('partner_goods_entries')
                    ->join('partners', 'partners.id', '=', 'partner_goods_entries.partner_id')
                    ->whereBetween('partner_goods_entries.delivered_on', [$from->toDateString(), $to->toDateString()])
                    ->selectRaw('partners.id, partners.name as display_name, COUNT(DISTINCT partner_goods_entries.delivery_document_id) as orders_count, SUM(partner_goods_entries.total_net) as revenue, SUM(partner_goods_entries.total_net - partner_goods_entries.total_cost_net) as margin')
                    ->groupBy('partners.id', 'partners.name')
                    ->get()
                    ->map(fn (object $row): object => (object) [
                        'row_key' => 'partner-'.$row->id,
                        'display_name' => $row->display_name,
                        'recipient_type' => 'Partner',
                        'orders_count' => $row->orders_count,
                        'revenue' => $row->revenue,
                        'margin' => $row->margin,
                    ])
            );
        }

        return $rows->sortByDesc('revenue')->values();
    }

    /**
     * L'intervallo mostrato dalla tabella giorno per giorno: quello scelto a mano nei
     * campi "Dal"/"Al" se compilati, altrimenti l'intero mese selezionato in alto.
     */
    public function dailyRange(): array
    {
        if (filled($this->dailyFrom)) {
            $start = CarbonImmutable::parse($this->dailyFrom)->startOfDay();
            $end = filled($this->dailyTo) ? CarbonImmutable::parse($this->dailyTo)->startOfDay() : $start;

            if ($end->lessThan($start)) {
                [$start, $end] = [$end, $start];
            }

            return [$start, $end];
        }

        return $this->range();
    }

    /**
     * Guadagno giorno per giorno dell'intervallo mostrato (vedi dailyRange()), con un
     * totale ad ogni fine settimana (lunedì-domenica). Il guadagno qui è: ricavi netti
     * - food cost netto - costi extra del giorno. Il costo del personale non è compreso:
     * per il personale a stipendio mensile non esiste una data specifica su cui
     * distribuirlo (solo per quello orario/giornaliero esisterebbe), quindi resta solo
     * nel totale di fine mese mostrato più sopra, per non falsare i singoli giorni.
     */
    public function dailyBreakdown(): Collection
    {
        [$start, $end] = $this->dailyRange();
        $singleDay = $start->toDateString() === $end->toDateString();

        $orders = (clone $this->paidOrdersBetween($start, $end))
            ->selectRaw('DATE(paid_at) as day, SUM(total_net) as revenue, SUM(total_purchase_cost_net) as cost')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $partnerGoods = (clone $this->partnerGoodsBetween($start, $end))
            ->selectRaw('DATE(delivered_on) as day, SUM(total_net) as revenue, SUM(total_cost_net) as cost')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $extraCosts = CostMovement::query()
            ->whereBetween('movement_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('DATE(movement_date) as day, SUM(amount) as amount')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $rows = collect();
        $weekStart = $start;
        $weekRevenue = 0.0;
        $weekCost = 0.0;
        $weekExtra = 0.0;
        $cursor = $start;

        while ($cursor->lessThanOrEqualTo($end)) {
            $key = $cursor->toDateString();
            $revenue = (float) ($orders[$key]->revenue ?? 0) + (float) ($partnerGoods[$key]->revenue ?? 0);
            $cost = (float) ($orders[$key]->cost ?? 0) + (float) ($partnerGoods[$key]->cost ?? 0);
            $extra = (float) ($extraCosts[$key]->amount ?? 0);

            $rows->push((object) [
                'type' => 'day',
                'date' => $cursor,
                'revenue' => $revenue,
                'cost' => $cost,
                'extra_costs' => $extra,
                'margin' => $revenue - $cost - $extra,
            ]);

            $weekRevenue += $revenue;
            $weekCost += $cost;
            $weekExtra += $extra;

            // Con un solo giorno selezionato il totale settimana sarebbe identico alla
            // riga del giorno: non ha senso ripeterlo.
            if (! $singleDay && ($cursor->isSunday() || $cursor->toDateString() === $end->toDateString())) {
                $rows->push((object) [
                    'type' => 'week',
                    'date' => $weekStart,
                    'date_end' => $cursor,
                    'revenue' => $weekRevenue,
                    'cost' => $weekCost,
                    'extra_costs' => $weekExtra,
                    'margin' => $weekRevenue - $weekCost - $weekExtra,
                ]);
                $weekStart = $cursor->addDay();
                $weekRevenue = 0.0;
                $weekCost = 0.0;
                $weekExtra = 0.0;
            }

            $cursor = $cursor->addDay();
        }

        return $rows;
    }

    /**
     * Bolle/forniture del singolo giorno cliccato nella tabella, per il dettaglio a
     * comparsa. Stessa forma di righe di customers(), così riusa la stessa tabella.
     */
    public function dayOrders(): Collection
    {
        if (blank($this->selectedDay)) {
            return collect();
        }

        $day = CarbonImmutable::parse($this->selectedDay)->toDateString();
        $rows = collect();

        if ($this->includesCustomers()) {
            $rows = $rows->concat(
                Order::query()
                    ->where('status', OrderStatus::Paid)
                    ->whereDate('paid_at', $day)
                    ->when($this->customerTypeValue(), fn (Builder $query, string $type) => $query->whereHas('customer', fn (Builder $customers) => $customers->where('type', $type)))
                    ->with('customer')
                    ->get()
                    ->map(fn (Order $order): object => (object) [
                        'row_key' => 'order-'.$order->id,
                        'display_name' => $order->customer?->display_name ?? $order->order_number,
                        'recipient_type' => 'Cliente · '.$order->order_number,
                        'revenue' => (float) $order->total_net,
                        'margin' => (float) $order->gross_margin,
                    ])
            );
        }

        if ($this->includesPartners()) {
            $rows = $rows->concat(
                DB::table('partner_goods_entries')
                    ->join('partners', 'partners.id', '=', 'partner_goods_entries.partner_id')
                    ->whereDate('partner_goods_entries.delivered_on', $day)
                    ->selectRaw('partners.id, partners.name as display_name, SUM(partner_goods_entries.total_net) as revenue, SUM(partner_goods_entries.total_net - partner_goods_entries.total_cost_net) as margin')
                    ->groupBy('partners.id', 'partners.name')
                    ->get()
                    ->map(fn (object $row): object => (object) [
                        'row_key' => 'partner-'.$row->id,
                        'display_name' => $row->display_name,
                        'recipient_type' => 'Partner',
                        'revenue' => (float) $row->revenue,
                        'margin' => (float) $row->margin,
                    ])
            );
        }

        return $rows->sortByDesc('revenue')->values();
    }

    /**
     * Riepilogo del giorno cliccato: stessa formula della tabella (ricavi - food cost
     * - costi extra del giorno).
     */
    public function dayTotals(): ?object
    {
        if (blank($this->selectedDay)) {
            return null;
        }

        $date = CarbonImmutable::parse($this->selectedDay)->startOfDay();
        $orders = $this->dayOrders();
        $revenue = (float) $orders->sum('revenue');
        $marginBeforeExtra = (float) $orders->sum('margin');
        $extra = (float) CostMovement::query()->whereDate('movement_date', $date->toDateString())->sum('amount');

        return (object) [
            'date' => $date,
            'revenue' => $revenue,
            'cost' => $revenue - $marginBeforeExtra,
            'extra_costs' => $extra,
            'margin' => $marginBeforeExtra - $extra,
        ];
    }

    public function taxBreakdown(): Collection
    {
        [$from, $to] = $this->range();
        $rows = collect();

        if ($this->includesCustomers()) {
            $rows = $rows->concat(
                DB::table('order_items')
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->join('customers', 'customers.id', '=', 'orders.customer_id')
                    ->where('orders.status', OrderStatus::Paid->value)
                    ->whereBetween('orders.paid_at', [$from->startOfDay(), $to->endOfDay()])
                    ->when($this->customerTypeValue(), fn ($query, string $type) => $query->where('customers.type', $type))
                    ->selectRaw('order_items.tax_percentage, SUM(order_items.line_net) as taxable, SUM(order_items.line_tax) as tax, SUM(order_items.line_gross) as gross, SUM(order_items.purchase_cost_net) as purchase_taxable, SUM(order_items.purchase_cost_tax) as purchase_tax, SUM(order_items.purchase_cost_gross) as purchase_gross')
                    ->groupBy('order_items.tax_percentage')
                    ->get()
            );

            $rows = $rows->concat(
                DB::table('orders')
                    ->join('customers', 'customers.id', '=', 'orders.customer_id')
                    ->where('orders.status', OrderStatus::Paid->value)
                    ->whereBetween('orders.paid_at', [$from->startOfDay(), $to->endOfDay()])
                    ->where('orders.shipping_amount_net', '>', 0)
                    ->when($this->customerTypeValue(), fn ($query, string $type) => $query->where('customers.type', $type))
                    ->selectRaw('orders.shipping_tax_percentage as tax_percentage, SUM(orders.shipping_amount_net) as taxable, SUM(orders.shipping_tax) as tax, SUM(orders.shipping_amount_net + orders.shipping_tax) as gross, 0 as purchase_taxable, 0 as purchase_tax, 0 as purchase_gross')
                    ->groupBy('orders.shipping_tax_percentage')
                    ->get()
            );
        }

        if ($this->includesPartners()) {
            $rows = $rows->concat(
                DB::table('partner_goods_entries')
                    ->whereBetween('delivered_on', [$from->toDateString(), $to->toDateString()])
                    ->selectRaw('tax_percentage, SUM(total_net) as taxable, SUM(total_tax) as tax, SUM(total_gross) as gross, SUM(total_cost_net) as purchase_taxable, SUM(total_cost_tax) as purchase_tax, SUM(total_cost_gross) as purchase_gross')
                    ->groupBy('tax_percentage')
                    ->get()
            );
        }

        return $rows
            ->groupBy(fn (object $row): string => number_format((float) $row->tax_percentage, 2, '.', ''))
            ->map(function (Collection $group, string $percentage): object {
                return (object) [
                    'tax_percentage' => $percentage,
                    'taxable' => $group->sum('taxable'),
                    'tax' => $group->sum('tax'),
                    'gross' => $group->sum('gross'),
                    'purchase_taxable' => $group->sum('purchase_taxable'),
                    'purchase_tax' => $group->sum('purchase_tax'),
                    'purchase_gross' => $group->sum('purchase_gross'),
                    'vat_balance' => $group->sum('tax') - $group->sum('purchase_tax'),
                ];
            })
            ->sortBy('tax_percentage')
            ->values();
    }

    public function customerTypeOptions(): array
    {
        return [
            'all' => 'Tutta l’attività',
            'customers' => 'Tutti i clienti',
            ...CustomerType::options(),
            'partners' => 'Partner',
        ];
    }

    private function summaryFor(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $orders = $this->paidOrdersBetween($from, $to);
        $partnerGoods = $this->partnerGoodsBetween($from, $to);
        $revenue = (float) (clone $orders)->sum('total_net') + (float) (clone $partnerGoods)->sum('total_net');
        $grossRevenue = (float) (clone $orders)->sum('total_gross') + (float) (clone $partnerGoods)->sum('total_gross');
        $tax = (float) (clone $orders)->sum('total_tax') + (float) (clone $partnerGoods)->sum('total_tax');
        $purchaseTax = (float) $this->paidOrderItemsBetween($from, $to)->sum('purchase_cost_tax')
            + (float) (clone $partnerGoods)->sum('total_cost_tax');
        $discounts = (float) (clone $orders)->sum('discount_amount_net');
        $costOfGoods = (float) (clone $orders)->sum('total_purchase_cost_net')
            + (float) (clone $partnerGoods)->sum('total_cost_net');
        $extraCosts = (float) CostMovement::query()
            ->whereBetween('movement_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount');
        // Gli stipendi mensili non hanno una data precisa su cui distribuirli: li
        // conteggiamo solo quando il periodo analizzato è un mese intero, altrimenti
        // falserebbero il risultato di un singolo giorno/settimana.
        $personnelCosts = $this->periodType === 'month'
            ? app(EmployeeCostService::class)->forMonth((int) $from->year, (int) $from->month)
            : 0.0;
        $operatingCosts = $extraCosts + $personnelCosts;
        $grossMargin = $revenue - $costOfGoods;

        return compact(
            'revenue',
            'grossRevenue',
            'tax',
            'purchaseTax',
            'discounts',
            'costOfGoods',
            'extraCosts',
            'personnelCosts',
            'operatingCosts',
            'grossMargin',
        ) + [
            'vatBalance' => $tax - $purchaseTax,
            'netResult' => $grossMargin - $operatingCosts,
            'marginPercentage' => $revenue > 0 ? $grossMargin / $revenue * 100 : 0,
            'ordersCount' => (clone $orders)->count(),
            'partnerSuppliesCount' => (clone $partnerGoods)
                ->whereNotNull('delivery_document_id')
                ->distinct()
                ->count('delivery_document_id')
                + (clone $partnerGoods)->whereNull('delivery_document_id')->count(),
        ];
    }

    private function paidOrderItemsBetween(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return OrderItem::query()
            ->whereHas('order', function (Builder $orders) use ($start, $end): void {
                $orders->where('status', OrderStatus::Paid)
                    ->whereBetween('paid_at', [$start->startOfDay(), $end->endOfDay()])
                    ->when(! $this->includesCustomers(), fn (Builder $query) => $query->whereRaw('1 = 0'))
                    ->when($this->customerTypeValue(), fn (Builder $query, string $type) => $query->whereHas('customer', fn (Builder $customers) => $customers->where('type', $type)));
            });
    }

    private function paidOrdersBetween(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return Order::query()
            ->where('status', OrderStatus::Paid)
            ->whereBetween('paid_at', [$start->startOfDay(), $end->endOfDay()])
            ->when(! $this->includesCustomers(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($this->customerTypeValue(), fn (Builder $query, string $type) => $query->whereHas('customer', fn (Builder $customers) => $customers->where('type', $type)));
    }

    private function partnerGoodsBetween(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return PartnerGoodsEntry::query()
            ->whereBetween('delivered_on', [$start->toDateString(), $end->toDateString()])
            ->when(! $this->includesPartners(), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    private function includesCustomers(): bool
    {
        return $this->customerType !== 'partners';
    }

    private function includesPartners(): bool
    {
        return in_array($this->customerType, ['all', 'partners'], true);
    }

    private function customerTypeValue(): ?string
    {
        return CustomerType::tryFrom($this->customerType)?->value;
    }

    private function period(): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $this->month, $matches)) {
            return [(int) now()->year, (int) now()->month];
        }

        return [(int) $matches[1], (int) $matches[2]];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(): array
    {
        if ($this->periodType === 'day' || $this->periodType === 'week') {
            $date = CarbonImmutable::parse($this->referenceDate ?: now()->toDateString());

            return $this->periodType === 'day'
                ? [$date->startOfDay(), $date->endOfDay()]
                : [$date->startOfWeek(), $date->endOfWeek()];
        }

        [$year, $month] = $this->period();
        $start = CarbonImmutable::create($year, $month, 1)->startOfDay();

        return [$start, $start->endOfMonth()->endOfDay()];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function previousRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($this->periodType) {
            'day' => [$from->subDay(), $to->subDay()],
            'week' => [$from->subWeek(), $to->subWeek()],
            default => [$from->subMonthNoOverflow()->startOfMonth(), $from->subMonthNoOverflow()->endOfMonth()],
        };
    }
}
