<?php

namespace App\Http\Controllers;

use App\Enums\ExecutionItemStatus;
use App\Enums\ExecutionRunStatus;
use App\Models\AcGroup;
use App\Models\ActionDefinition;
use App\Models\ExecutionItem;
use App\Models\ExecutionRun;
use App\Models\Schedule;
use App\Models\Workflow;

class OperationsController extends Controller
{
    public function index()
    {
        $request = request();
        $organization = $request->attributes->get('organization');
        $this->authorize('viewAny', ExecutionRun::class);

        $since = now()->subDays(7);

        $statusCounts = ExecutionRun::query()
            ->where('organization_id', $organization->id)
            ->where('created_at', '>=', $since)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return view('operations.index', [
            'organization' => $organization,
            'recentRuns' => ExecutionRun::query()
                ->where('organization_id', $organization->id)
                ->with(['actionDefinition', 'workflow'])
                ->latest('id')
                ->limit(8)
                ->get(),
            'nextSchedules' => Schedule::query()
                ->where('organization_id', $organization->id)
                ->where('status', Schedule::STATUS_ACTIVE)
                ->whereNotNull('next_run_at')
                ->orderBy('next_run_at')
                ->limit(5)
                ->get(),
            'groupCount' => AcGroup::where('organization_id', $organization->id)->count(),
            'actionCount' => ActionDefinition::where('organization_id', $organization->id)->active()->count(),
            'workflowCount' => Workflow::where('organization_id', $organization->id)->active()->count(),
            'scheduleCount' => Schedule::where('organization_id', $organization->id)->where('status', Schedule::STATUS_ACTIVE)->count(),
            'activeRuns' => ExecutionRun::where('organization_id', $organization->id)
                ->whereIn('status', [ExecutionRunStatus::Pending->value, ExecutionRunStatus::Running->value])
                ->count(),
            'awaitingDelivery' => ExecutionItem::where('organization_id', $organization->id)
                ->whereIn('status', [ExecutionItemStatus::AwaitingDelivery->value, ExecutionItemStatus::Queued->value])
                ->count(),
            'failed7d' => (int) ($statusCounts[ExecutionRunStatus::Failed->value] ?? 0)
                + (int) ($statusCounts[ExecutionRunStatus::PartiallyCompleted->value] ?? 0),
            'completed7d' => (int) ($statusCounts[ExecutionRunStatus::Completed->value] ?? 0),
        ]);
    }
}
