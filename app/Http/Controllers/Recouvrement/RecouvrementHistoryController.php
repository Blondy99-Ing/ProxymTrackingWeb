<?php

namespace App\Http\Controllers\Recouvrement;

use App\Http\Controllers\Controller;
use App\Services\Leases\LeaseCutoffHistoryService;
use App\Services\Leases\RecouvrementContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecouvrementHistoryController extends Controller
{
    use ResolvesRecouvrementPartner;

    public function index(Request $request, RecouvrementContext $context, LeaseCutoffHistoryService $historyService): View
    {
        $partners = $this->leasePartnersForFilter();
        $partner = $this->resolveSelectedPartner($request, $context);

        $filters = $request->only(['status', 'search', 'period', 'specific_date', 'date_from', 'date_to', 'page']);

        $history = null;
        $summary = null;

        if ($partner) {
            $history = $historyService->getPaginatedHistory($context->actingUser(), $filters);
            $summary = $historyService->getSummary($context->actingUser(), $filters);
        }

        return view('recouvrement.history', [
            'partners' => $partners,
            'selectedPartner' => $partner,
            'history' => $history,
            'summary' => $summary,
            'availableStatuses' => $historyService->getAvailableStatuses(),
            'historyService' => $historyService,
            'filters' => $filters,
        ]);
    }
}
