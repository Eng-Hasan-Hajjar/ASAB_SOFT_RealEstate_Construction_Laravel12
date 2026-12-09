<?php

namespace App\Http\Controllers;

use App\Services\Analytics\{AnalyticsContext, SmartAnalyticsService, SmartInsightService};
use App\Support\PropertyAccess;
use App\Models\Property;
use Illuminate\Http\Request;

final class AnalyticsController extends CompanyBaseController
{
    private function context(Request $request): AnalyticsContext
    {
        return AnalyticsContext::fromRequest($request, $this->companyId(), $request->user());
    }

    private function properties(AnalyticsContext $scope)
    {
        return PropertyAccess::scopeProperties(Property::where('company_id', $this->companyId()), $scope->user)->orderBy('name')->get(['id', 'name']);
    }

    private function units(AnalyticsContext $scope)
    {
        return $scope->units()->with('property:id,name')->orderBy('code')->limit(500)->get(['id', 'property_id', 'code']);
    }

    public function index(Request $request)
    {
        $scope = $this->context($request);
        $service = new SmartAnalyticsService($scope);
        return view('analytics.index', [
            'scope' => $scope,
            'groups' => $service->groups(),
            'properties' => $this->properties($scope),
            'units' => $this->units($scope),
            'generatedAt' => now(),
        ]);
    }

    public function insights(Request $request)
    {
        $scope = $this->context($request);
        $result = (new SmartInsightService($scope))->analyze();
        return view('analytics.insights', [
            'scope' => $scope,
            'result' => $result,
            'properties' => $this->properties($scope),
            'units' => $this->units($scope),
        ]);
    }

    public function finance(Request $request)
    {
        $scope = $this->context($request);
        abort_unless($scope->financeVisible(), 403);
        $summary = (new SmartAnalyticsService($scope))->financialSummary();
        return view('analytics.finance', [
            'scope' => $scope,
            'summary' => $summary,
            'properties' => $this->properties($scope),
            'units' => $this->units($scope),
        ]);
    }

    /** Read-only payment projection; it never creates a receipt, posting or reversal. */
    public function collections(Request $request)
    {
        $scope = $this->context($request);
        abort_unless($scope->financeVisible(), 403);
        $base = $scope->payments()->whereDate('paid_on', '>=', $scope->fromDate())->whereDate('paid_on', '<=', $scope->toDate());
        $total = (float) (clone $base)->sum('amount');
        $count = (clone $base)->count();
        $payments = (clone $base)->with(['invoice.contact', 'invoice.lease.unit.property', 'ledgerEntry'])
            ->orderByDesc('paid_on')->orderByDesc('id')->paginate(25)->withQueryString();
        return view('analytics.collections', compact('scope', 'payments', 'total', 'count') + [
            'properties' => $this->properties($scope), 'units' => $this->units($scope),
        ]);
    }
}
