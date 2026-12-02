<?php
namespace App\Http\Controllers;

use App\Models\{ActivityLog, User};
use Illuminate\Http\Request;

/**
 * V10-F06 — «سجل النشاطات»: read-only audit trail browser.
 *
 * Regular users can neither see other companies' logs nor modify any log row
 * (there are no edit/delete routes for audit entries anywhere in the app).
 */
class ActivityLogController extends CompanyBaseController
{
    public function index(Request $request)
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'سجل النشاطات متاح للإدارة فقط.');
        $companyId = $this->companyId();

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'action' => ['nullable', 'string', 'max:40'],
            'entity_type' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $logs = ActivityLog::where('company_id', $companyId)->with('user')
            ->when(! empty($data['q']), fn ($q) => $q->where('summary', 'like', '%'.trim($data['q']).'%'))
            ->when(! empty($data['action']), fn ($q) => $q->where('action', $data['action']))
            ->when(! empty($data['entity_type']), fn ($q) => $q->where('entity_type', $data['entity_type']))
            ->when(! empty($data['user_id']), fn ($q) => $q->where('user_id', (int) $data['user_id']))
            ->when(! empty($data['from']), fn ($q) => $q->whereDate('created_at', '>=', $data['from']))
            ->when(! empty($data['to']), fn ($q) => $q->whereDate('created_at', '<=', $data['to']))
            ->latest('id')->paginate(25)->withQueryString();

        $actions = ActivityLog::where('company_id', $companyId)->distinct()->orderBy('action')->pluck('action');
        $entities = ActivityLog::where('company_id', $companyId)->distinct()->orderBy('entity_type')->pluck('entity_type');
        $users = User::where('company_id', $companyId)->orderBy('name')->get(['id', 'name']);

        return view('activity-log.index', compact('logs', 'actions', 'entities', 'users', 'data'));
    }
}
