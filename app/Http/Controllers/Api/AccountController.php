<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Customers\CustomerAccountReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function report(Request $request, CustomerAccountReportService $reports)
    {
        $customer = $request->user()->customer;
        $period = in_array($request->query('period'), ['day', 'week', 'month'], true) ? $request->query('period') : 'month';
        $date = CarbonImmutable::parse($request->query('date') ?: now()->toDateString());

        [$from, $to] = match ($period) {
            'day' => [$date->startOfDay(), $date->endOfDay()],
            'week' => [$date->startOfWeek(), $date->endOfWeek()],
            default => [$date->startOfMonth(), $date->endOfMonth()],
        };

        $report = $reports->build($customer, $from, $to);

        return response()->json([
            'data' => [
                'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
                'summary' => $report['summary'],
                'products' => $report['products']->values(),
                'deliveries' => $report['deliveries']->map(fn ($document) => [
                    'id' => $document->id,
                    'document_number' => $document->document_number,
                    'issued_at' => $document->issued_at,
                    'total_net' => $document->total_net,
                    'total_tax' => $document->total_tax,
                    'total_gross' => $document->total_gross,
                ])->values(),
            ],
        ]);
    }
}
