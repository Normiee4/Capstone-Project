<?php

namespace App\Http\Controllers\OrderTracking;

use App\Http\Controllers\Controller;
use App\Models\OrderTracking\Deal;
use App\Models\User;
use App\Modules\OrderTracking\Services\InvoiceDocumentService;
use App\Support\Action;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceDocumentController extends Controller
{
    public function __construct(
        private readonly InvoiceDocumentService $documentService,
    ) {}

    public function show(Request $request, Deal $deal, string $type): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        abort_unless($actor->hasAction(Action::TRACKING_VIEW, $deal), 403);
        abort_unless(in_array($type, InvoiceDocumentService::TYPES, true), 404);

        $document = $this->documentService->show($deal, $type);
        abort_if($document === null, 404);

        return response()->json($document);
    }
}
