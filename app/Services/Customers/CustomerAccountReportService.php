<?php

namespace App\Services\Customers;

use App\Enums\OrderStatus;
use App\Models\Customer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Riepilogo "quanto ho speso" per l'area cliente del sito: stesso spirito del
 * riepilogo che vede il partner Angela, ma lato cliente e basato sugli ordini
 * pagati (quello che il cliente ha effettivamente ricevuto e pagato), non sulle
 * semplici richieste non ancora confermate.
 */
class CustomerAccountReportService
{
    public function build(Customer $customer, CarbonInterface $from, CarbonInterface $to): array
    {
        $orders = $customer->orders()
            ->where('status', OrderStatus::Paid)
            ->whereDate('paid_at', '>=', $from->toDateString())
            ->whereDate('paid_at', '<=', $to->toDateString());

        $purchasesNet = (float) (clone $orders)->sum('total_net');
        $purchasesTax = (float) (clone $orders)->sum('total_tax');
        $purchasesGross = (float) (clone $orders)->sum('total_gross');

        $items = $customer->orders()
            ->where('status', OrderStatus::Paid)
            ->whereDate('paid_at', '>=', $from->toDateString())
            ->whereDate('paid_at', '<=', $to->toDateString())
            ->with('items')
            ->get()
            ->pluck('items')
            ->flatten();

        $deliveries = (clone $orders)
            ->with('deliveryDocument')
            ->orderByDesc('paid_at')
            ->get()
            ->map(fn ($order) => $order->deliveryDocument)
            ->filter()
            ->values();

        return [
            'summary' => [
                'purchases_net' => $purchasesNet,
                'purchases_tax' => $purchasesTax,
                'purchases_gross' => $purchasesGross,
                'deliveries_count' => $deliveries->count(),
            ],
            'products' => $this->productSummary($items),
            'deliveries' => $deliveries,
        ];
    }

    private function productSummary(Collection $items): Collection
    {
        return $items
            ->groupBy('product_name')
            ->map(function (Collection $rows): object {
                $first = $rows->first();

                return (object) [
                    'name' => $first->product_name,
                    'symbol' => $first->unit_of_measure_symbol,
                    'quantity' => $rows->sum('quantity'),
                    'net' => $rows->sum('line_net'),
                    'tax' => $rows->sum('line_tax'),
                    'gross' => $rows->sum('line_gross'),
                ];
            })
            ->sortByDesc('gross')
            ->values();
    }
}
