<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeliveryDocument;
use App\Services\Documents\DeliveryDocumentFilenameService;
use App\Services\Documents\DeliveryDocumentPdfService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccountDeliveryDocumentController extends Controller
{
    public function __invoke(
        Request $request,
        DeliveryDocument $document,
        DeliveryDocumentPdfService $pdf,
        DeliveryDocumentFilenameService $filenames,
    ): Response {
        $customer = $request->user()->customer;

        $document->loadMissing('order');
        abort_unless($document->order?->customer_id === $customer->id, 403);

        return $pdf->stream(
            collect([$document]),
            $filenames->forDocument($document),
        );
    }
}
