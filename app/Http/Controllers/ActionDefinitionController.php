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

    public function store(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('create', ActionDefinition::class);

        $data = $this->validated($request, $organization->id);

        $action = ActionDefinition::create([
            'organization_id' => $organization->id,
            'name' => trim($data['name']),
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
            'action_type' => $data['action_type'],
            'config' => $this->config($data),
            'status' => ActionDefinition::STATUS_ACTIVE,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->audit->record(
            $organization,
            $request->user(),
            'action_definition.created',
            'action_definition',
            $action->id,
            null,
            $action->toArray(),
            $request,
        );

        if ($request->expectsJson()) {
            $setpoint = $action->parameters()['temperature_setpoint_c'] ?? null;

            return response()->json([
                'message' => 'Action created.',
                'action' => [
                    'id' => $action->id,
                    'name' => $action->name,
                    'description' => $action->description,
                    'action_type' => $action->action_type,
                    'type_label' => $action->type()->label(),
                    'temperature_setpoint_c' => $setpoint,
                    'label' => $action->name.' · '.$action->type()->label().($setpoint !== null ? " ({$setpoint}°C)" : ''),
                ],
            ], 201);
        }

        return redirect()
            ->route('operations.bulk.create', ['action_definition_id' => $action->id])
            ->with('success', 'Action created.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, int $organizationId): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('action_definitions', 'name')
                    ->where('organization_id', $organizationId),
            ],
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
