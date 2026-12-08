<?php

namespace App\Services;

use App\Models\AcGroup;
use App\Models\AcGroupEvent;
use App\Models\AcUnit;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages saved AC groups. Membership is deliberately stored separately from
 * execution runs: a run resolves the group once and keeps its own immutable
 * target snapshot, so editing a group never rewrites history.
 */
class AcGroupService
{
    public function __construct(private AuditService $audit) {}

    public function create(Organization $organization, ?User $actor, array $data): AcGroup
    {
        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'A group name is required.']);
        }

        if (AcGroup::withTrashed()->where('organization_id', $organization->id)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'A group with this name already exists.']);
        }

        $group = AcGroup::create([
            'organization_id' => $organization->id,
            'name' => $name,
            'description' => $this->nullableString($data['description'] ?? null),
            'status' => AcGroup::STATUS_ACTIVE,
            'created_by' => $actor?->id,
            'updated_by' => $actor?->id,
        ]);

        $this->event($group, $actor, 'group_created', null, ['name' => $group->name]);
        $this->audit->record($organization, $actor, 'ac_group.created', 'ac_group', $group->id, null, $group->toArray());

        if (! empty($data['ac_unit_ids']) && is_array($data['ac_unit_ids'])) {
            $this->addMembers($group, $data['ac_unit_ids'], $actor);
        }

        return $group->fresh(['acUnits']);
    }

    public function update(AcGroup $group, ?User $actor, array $data): AcGroup
    {
        $before = $group->only(['name', 'description', 'status']);

        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);

            if ($name === '') {
                throw ValidationException::withMessages(['name' => 'A group name is required.']);
            }

            $duplicate = AcGroup::withTrashed()
                ->where('organization_id', $group->organization_id)
                ->where('name', $name)
                ->whereKeyNot($group->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['name' => 'A group with this name already exists.']);
            }

            $group->name = $name;
        }

        if (array_key_exists('description', $data)) {
            $group->description = $this->nullableString($data['description']);
        }

        $group->updated_by = $actor?->id;
        $group->save();

        $this->event($group, $actor, 'group_updated', $before, $group->only(['name', 'description', 'status']));
        $this->audit->record($group->organization, $actor, 'ac_group.updated', 'ac_group', $group->id, $before, $group->only(['name', 'description', 'status']));

        return $group;
    }

    public function setStatus(AcGroup $group, string $status, ?User $actor): AcGroup
    {
        if (! in_array($status, [AcGroup::STATUS_ACTIVE, AcGroup::STATUS_INACTIVE, AcGroup::STATUS_ARCHIVED], true)) {
            throw ValidationException::withMessages(['status' => 'Unsupported group status.']);
        }

        $before = ['status' => $group->status];
        $group->forceFill(['status' => $status, 'updated_by' => $actor?->id])->save();

        $eventType = match ($status) {
            AcGroup::STATUS_ACTIVE => 'group_activated',
            AcGroup::STATUS_ARCHIVED => 'group_archived',
            default => 'group_deactivated',
        };

        $this->event($group, $actor, $eventType, $before, ['status' => $status]);
        $this->audit->record(
            $group->organization,
            $actor,
            $status === AcGroup::STATUS_ARCHIVED ? 'ac_group.archived' : 'ac_group.status_updated',
            'ac_group',
            $group->id,
            $before,
            ['status' => $status],
        );

        return $group;
    }

    public function delete(AcGroup $group, ?User $actor): void
    {
        $this->event($group, $actor, 'group_deleted', ['name' => $group->name], null);
        $this->audit->record($group->organization, $actor, 'ac_group.deleted', 'ac_group', $group->id, $group->toArray(), null);

        $group->delete();
    }

    /**
     * @param  array<int, int|string>  $acUnitIds
     * @return array{added: int, ignored: int}
     */
    public function addMembers(AcGroup $group, array $acUnitIds, ?User $actor): array
    {
        $ids = collect($acUnitIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return ['added' => 0, 'ignored' => 0];
        }

        $valid = AcUnit::query()
            ->where('organization_id', $group->organization_id)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all();

        $ignored = $ids->count() - count($valid);
        $existing = DB::table('ac_group_members')
            ->where('ac_group_id', $group->id)
            ->whereIn('ac_unit_id', $valid)
            ->pluck('ac_unit_id')
            ->all();

        $insert = collect($valid)
            ->diff($existing)
            ->map(fn ($id) => [
                'organization_id' => $group->organization_id,
                'ac_group_id' => $group->id,
                'ac_unit_id' => $id,
                'added_by' => $actor?->id,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ])
            ->values()
            ->all();

        if ($insert !== []) {
            DB::table('ac_group_members')->insertOrIgnore($insert);

            foreach ($insert as $row) {
                $this->event($group, $actor, 'member_added', null, ['ac_unit_id' => $row['ac_unit_id']], $row['ac_unit_id']);
            }

            $this->audit->record(
                $group->organization,
                $actor,
                'ac_group.members_added',
                'ac_group',
                $group->id,
                null,
                ['ac_unit_ids' => array_column($insert, 'ac_unit_id')],
            );
        }

        $group->forceFill(['updated_by' => $actor?->id])->save();

        return ['added' => count($insert), 'ignored' => $ignored];
    }

    public function removeMember(AcGroup $group, int $acUnitId, ?User $actor): bool
    {
        $deleted = DB::table('ac_group_members')
            ->where('ac_group_id', $group->id)
            ->where('organization_id', $group->organization_id)
            ->where('ac_unit_id', $acUnitId)
            ->delete();

        if ($deleted) {
            $this->event($group, $actor, 'member_removed', ['ac_unit_id' => $acUnitId], null, $acUnitId);
            $this->audit->record($group->organization, $actor, 'ac_group.member_removed', 'ac_group', $group->id, ['ac_unit_id' => $acUnitId], null);
            $group->forceFill(['updated_by' => $actor?->id])->save();
        }

        return (bool) $deleted;
    }

    /**
     * Remove multiple members in a single operation.
     *
     * @param  array<int, int|string>  $acUnitIds
     */
    public function removeMembers(AcGroup $group, array $acUnitIds, ?User $actor): int
    {
        $ids = collect($acUnitIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return 0;
        }

        $existing = DB::table('ac_group_members')
            ->where('ac_group_id', $group->id)
            ->where('organization_id', $group->organization_id)
            ->whereIn('ac_unit_id', $ids)
            ->pluck('ac_unit_id')
            ->all();

        if ($existing === []) {
            return 0;
        }

        DB::table('ac_group_members')
            ->where('ac_group_id', $group->id)
            ->where('organization_id', $group->organization_id)
            ->whereIn('ac_unit_id', $existing)
            ->delete();

        foreach ($existing as $id) {
            $this->event($group, $actor, 'member_removed', ['ac_unit_id' => (int) $id], null, (int) $id);
        }

        $this->audit->record(
            $group->organization,
            $actor,
            'ac_group.members_removed',
            'ac_group',
            $group->id,
            ['ac_unit_ids' => array_map('intval', $existing)],
            null,
        );

        $group->forceFill(['updated_by' => $actor?->id])->save();

        return count($existing);
    }

    /**
     * Replace the whole membership list. Used by the group editor so one
     * request cannot leave a half-applied selection behind.
     *
     * @param  array<int, int|string>  $acUnitIds
     * @return array{added: int, removed: int, ignored: int}
     */
    public function syncMembers(AcGroup $group, array $acUnitIds, ?User $actor): array
    {
        $current = DB::table('ac_group_members')
            ->where('ac_group_id', $group->id)
            ->pluck('ac_unit_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $added = $this->addMembers($group, $acUnitIds, $actor);
        $removed = 0;

        foreach (array_diff($current, collect($acUnitIds)->map(fn ($id) => (int) $id)->all()) as $id) {
            $removed += $this->removeMember($group, (int) $id, $actor) ? 1 : 0;
        }

        return ['added' => $added['added'], 'removed' => $removed, 'ignored' => $added['ignored']];
    }

    private function event(AcGroup $group, ?User $actor, string $type, ?array $before, ?array $after, ?int $acUnitId = null): AcGroupEvent
    {
        return AcGroupEvent::create([
            'organization_id' => $group->organization_id,
            'ac_group_id' => $group->id,
            'actor_id' => $actor?->id,
            'ac_unit_id' => $acUnitId,
            'event_type' => $type,
            'before' => $before,
            'after' => $after,
        ]);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }
}
