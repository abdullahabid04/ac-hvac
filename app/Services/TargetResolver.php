<?php

namespace App\Services;

use App\Enums\TargetType;
use App\Models\AcGroup;
use App\Models\AcUnit;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolves an execution target into concrete AC units.
 *
 * Groups and filters are resolved fresh every time a run starts, so a run
 * always reflects the membership at that moment. The resolved list is then
 * snapshotted onto the run; later group edits never rewrite history.
 */
class TargetResolver
{
    public function __construct(private AcFilterService $filters) {}

    public function resolve(Organization $organization, TargetType|string $type, array $config = []): TargetResolution
    {
        $type = $type instanceof TargetType ? $type : TargetType::from((string) $type);
        $limit = max(1, (int) config('hvac.operations.max_targets_per_run', 500));

        $query = $this->baseQuery($organization);

        $ignored = [];
        $matched = 0;

        if ($type === TargetType::Group) {
            $group = $this->resolveGroup($organization, $config);

            if ($group === null) {
                return new TargetResolution(collect());
            }

            $query->whereExists(function ($sub) use ($group) {
                $sub->selectRaw('1')
                    ->from('ac_group_members')
                    ->whereColumn('ac_group_members.ac_unit_id', 'ac_units.id')
                    ->where('ac_group_members.ac_group_id', $group->id)
                    ->where('ac_group_members.organization_id', $group->organization_id);
            });
        } elseif ($type === TargetType::Filter) {
            $this->filters->apply($query, (array) ($config['filters'] ?? []), $organization->id);
        } else {
            $ids = collect((array) ($config['ac_unit_ids'] ?? []))
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->unique()
                ->values();

            if ($ids->isEmpty()) {
                return new TargetResolution(collect());
            }

            $valid = AcUnit::query()
                ->where('organization_id', $organization->id)
                ->whereIn('id', $ids)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $ignored = $ids->diff($valid)->values()->all();
            $query->whereIn('id', $valid);
            $matched = count($valid);
        }

        if ($type !== TargetType::Manual) {
            $matched = (clone $query)->count();
        }

        $acUnits = $query->orderBy('ac_units.asset_code')->limit($limit)->get();

        return new TargetResolution(
            acUnits: $acUnits,
            ignoredIds: array_values($ignored),
            truncated: $matched > $acUnits->count(),
            matched: $matched,
        );
    }

    /**
     * Human-readable summary of a target configuration, stored in run history
     * so the report still makes sense after the group is renamed or deleted.
     *
     * @return array<string, mixed>
     */
    public function describe(Organization $organization, TargetType|string $type, array $config = []): array
    {
        $type = $type instanceof TargetType ? $type : TargetType::from((string) $type);

        return match ($type) {
            TargetType::Group => [
                'type' => $type->value,
                'label' => $type->label(),
                'group_id' => (int) ($config['group_id'] ?? 0),
                'group_name' => AcGroup::where('organization_id', $organization->id)
                    ->whereKey((int) ($config['group_id'] ?? 0))
                    ->value('name'),
            ],
            TargetType::Filter => [
                'type' => $type->value,
                'label' => $type->label(),
                'filters' => $this->filters->normalize((array) ($config['filters'] ?? [])),
            ],
            TargetType::Manual => [
                'type' => $type->value,
                'label' => $type->label(),
                'count' => count((array) ($config['ac_unit_ids'] ?? [])),
            ],
        };
    }

    private function baseQuery(Organization $organization): Builder
    {
        return AcUnit::query()
            ->where('ac_units.organization_id', $organization->id)
            ->with(['space.floor.building.site', 'stateSnapshot', 'currentAssignment.device', 'irProfileVersion']);
    }

    private function resolveGroup(Organization $organization, array $config): ?AcGroup
    {
        $groupId = (int) ($config['group_id'] ?? 0);

        if ($groupId <= 0) {
            return null;
        }

        return AcGroup::query()
            ->where('organization_id', $organization->id)
            ->whereKey($groupId)
            ->where('status', AcGroup::STATUS_ACTIVE)
            ->first();
    }
}
