<?php

namespace App\Http\Controllers;

use App\Enums\ExecutionItemStatus;
use App\Enums\ExecutionRunStatus;
use App\Models\ExecutionItem;
use App\Models\ExecutionRun;
use App\Services\ExecutionService;
use Illuminate\Http\Request;

class ExecutionRunController extends Controller
{
    public function __construct(private ExecutionService $executions) {}

    public function index(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('viewAny', ExecutionRun::class);

        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');
        $source = (string) $request->query('source', '');

        $query = ExecutionRun::query()
            ->where('organization_id', $organization->id)
            ->with(['actionDefinition', 'workflow', 'schedule', 'creator'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($type !== '', fn ($q) => $q->where('run_type', $type))
            ->when($source !== '', fn ($q) => $q->where('source', $source))
            ->latest('id');

        $runs = $query->paginate(25)->withQueryString();

        $activeCount = ExecutionRun::where('organization_id', $organization->id)
            ->whereIn('status', [ExecutionRunStatus::Pending->value, ExecutionRunStatus::Running->value])
            ->count();

        $awaitingDelivery = ExecutionItem::where('organization_id', $organization->id)
            ->whereIn('status', [ExecutionItemStatus::AwaitingDelivery->value, ExecutionItemStatus::Queued->value])
            ->count();

        return view('operations.runs.index', [
            'organization' => $organization,
            'runs' => $runs,
            'statuses' => ExecutionRunStatus::options(),
            'statusFilter' => $status,
            'typeFilter' => $type,
            'sourceFilter' => $source,
            'activeCount' => $activeCount,
            'awaitingDelivery' => $awaitingDelivery,
        ]);
    }

    public function show(Request $request, ExecutionRun $run)
    {
        $this->authorize('view', $run);
        $organization = $request->attributes->get('organization');

        if ($run->organization_id !== $organization->id) {
            abort(404);
        }

        $run->load(['actionDefinition', 'workflow', 'schedule', 'creator']);

        $items = $run->items()
            ->with(['acUnit.space.floor.building.site', 'acUnit.stateSnapshot', 'device', 'command', 'attempts'])
            ->orderBy('step_position')
            ->orderBy('id')
            ->paginate(50);

        $events = $run->events()->with('actor')->limit(40)->get();

        $steps = [];
        $snapshot = is_array($run->config_snapshot) ? $run->config_snapshot : [];

        if (isset($snapshot['workflow']['steps']) && is_array($snapshot['workflow']['steps'])) {
            foreach ($snapshot['workflow']['steps'] as $step) {
                $steps[(int) $step['position']] = $step;
            }
        }

        return view('operations.runs.show', [
            'organization' => $organization,
            'run' => $run,
            'items' => $items,
            'events' => $events,
            'steps' => $steps,
            'itemStatuses' => ExecutionItemStatus::options(),
        ]);
    }

    public function cancel(Request $request, ExecutionRun $run)
    {
        $this->authorize('cancel', $run);
        $run = $this->executions->cancel($run, $request->user());

        return back()->with('success', 'Run cancelled. Targets already confirmed by a device are left untouched.');
    }

    public function retryItem(Request $request, ExecutionRun $run, ExecutionItem $item)
    {
        $this->authorize('retry', $run);

        if ($item->execution_run_id !== $run->id || $item->organization_id !== $run->organization_id) {
            abort(404);
        }

        $this->executions->retryItem($item, $request->user());
        $this->executions->advance($run->fresh());

        return back()->with('success', 'Target queued for another attempt.');
    }
}
