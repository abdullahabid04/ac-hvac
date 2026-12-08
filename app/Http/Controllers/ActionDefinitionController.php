<?php

namespace App\Http\Controllers;

use App\Enums\ActionType;
use App\Models\ActionDefinition;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ActionDefinitionController extends Controller
{
    public function __construct(private AuditService $audit) {}

    public function index(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('viewAny', ActionDefinition::class);

        $actions = ActionDefinition::query()
            ->where('organization_id', $organization->id)
            ->withCount('schedules')
            ->orderBy('name')
            ->get();

        return view('operations.actions.index', [
            'organization' => $organization,
            'actions' => $actions,
            'types' => ActionType::options(),
        ]);
    }

    public function store(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('create', ActionDefinition::class);

        $data = $this->validated($request, $organization->id);

        $action = ActionDefinition::create([
            'organization_id' => $organization->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'action_type' => $data['action_type'],
            'config' => $this->config($data),
            'status' => ActionDefinition::STATUS_ACTIVE,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->record($organization, $request->user(), 'action_definition.created', 'action_definition', $action->id, null, $action->toArray(), $request);

        return redirect()->route('operations.actions.index')->with('success', 'Action created.');
    }

    public function update(Request $request, ActionDefinition $action)
    {
        $this->authorize('update', $action);
        $organization = $request->attributes->get('organization');

        $data = $this->validated($request, $organization->id);
        $before = $action->toArray();

        $action->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'action_type' => $data['action_type'],
            'config' => $this->config($data),
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->record($organization, $request->user(), 'action_definition.updated', 'action_definition', $action->id, $before, $action->fresh()->toArray(), $request);

        return redirect()->route('operations.actions.index')->with('success', 'Action updated.');
    }

    public function destroy(Request $request, ActionDefinition $action)
    {
        $this->authorize('delete', $action);

        $this->audit->record($action->organization, $request->user(), 'action_definition.deleted', 'action_definition', $action->id, $action->toArray(), null, $request);
        $action->delete();

        return redirect()->route('operations.actions.index')->with('success', 'Action deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, int $organizationId): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'action_type' => ['required', Rule::in(array_column(ActionType::cases(), 'value'))],
            'temperature_setpoint_c' => ['nullable', 'required_if:action_type,set_temperature', 'integer', 'between:10,35'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function config(array $data): array
    {
        $type = ActionType::from($data['action_type']);

        return $type === ActionType::SetTemperature
            ? ['temperature_setpoint_c' => (int) $data['temperature_setpoint_c']]
            : [];
    }
}
