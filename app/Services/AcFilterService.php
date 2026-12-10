<?php

namespace App\Services;

use App\Enums\PowerState;
use App\Models\GlobalPollingSetting;
use Illuminate\Database\Eloquent\Builder;

/**
 * Single source of truth for AC inventory filters. Used by the dashboard and by
 * dynamic filter-based execution targets so both always select the same ACs.
 */
class AcFilterService
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalize(array $input): array
    {
        return [
            'q' => trim((string) ($input['q'] ?? '')),
            'site_id' => (int) ($input['site_id'] ?? 0) ?: null,
            'building_id' => (int) ($input['building_id'] ?? 0) ?: null,
            'floor_id' => (int) ($input['floor_id'] ?? 0) ?: null,
            'space_id' => (int) ($input['space_id'] ?? 0) ?: null,
            'state' => (string) ($input['state'] ?? ''),
            'connectivity' => (string) ($input['connectivity'] ?? ''),
            'status' => (string) ($input['status'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function apply(Builder $query, array $filters, int $organizationId): void
    {
        $filters = array_merge([
            'q' => '',
            'site_id' => null,
            'building_id' => null,
            'floor_id' => null,
            'space_id' => null,
            'state' => '',
            'connectivity' => '',
            'status' => '',
        ], $filters);

        $query->where($query->getModel()->qualifyColumn('organization_id'), $organizationId);

        if ($filters['site_id']) {
            $query->whereHas('space.floor.building', fn ($q) => $q->where('site_id', $filters['site_id']));
        }
        if ($filters['building_id']) {
            $query->whereHas('space.floor', fn ($q) => $q->where('building_id', $filters['building_id']));
        }
        if ($filters['floor_id']) {
            $query->whereHas('space', fn ($q) => $q->where('floor_id', $filters['floor_id']));
        }
        if ($filters['space_id']) {
            $query->where('space_id', $filters['space_id']);
        }
        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        if ($filters['q'] !== '') {
            $term = '%'.$filters['q'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('ac_units.name', 'like', $term)
                    ->orWhere('ac_units.asset_code', 'like', $term)
                    ->orWhereHas('acModel', fn ($m) => $m->where('manufacturer', 'like', $term)->orWhere('model_name', 'like', $term))
                    ->orWhereHas('space', fn ($s) => $s->where('name', 'like', $term));
            });
        }

        $staleThreshold = now()->subMinutes((int) config('hvac.state_stale_after_minutes', 120));

        if ($filters['state'] === 'on') {
            $query->whereHas('stateSnapshot', fn ($q) => $q->where('power_state', PowerState::KnownOn->value)->where('observed_at', '>=', $staleThreshold));
        } elseif ($filters['state'] === 'off') {
            $query->whereHas('stateSnapshot', fn ($q) => $q->where('power_state', PowerState::KnownOff->value)->where('observed_at', '>=', $staleThreshold));
        } elseif ($filters['state'] === 'unknown') {
            $query->where(function ($q) {
                $q->whereDoesntHave('stateSnapshot')
                    ->orWhereHas('stateSnapshot', fn ($s) => $s->where('power_state', PowerState::Unknown->value));
            });
        } elseif ($filters['state'] === 'stale') {
            $query->whereHas('stateSnapshot', fn ($q) => $q->where('observed_at', '<', $staleThreshold)->where('power_state', '!=', PowerState::Unknown->value));
        }

        // Connectivity works in SECONDS from the global polling interval.
        $interval = (int) GlobalPollingSetting::getInterval();
        $onlineThreshold = now()->subSeconds($interval);
        $offlineThreshold = now()->subSeconds($interval * 2);

        if ($filters['connectivity'] === 'online') {
            $query->whereHas('currentAssignment.device', fn ($q) => $q->where('status', 'active')->where('last_seen_at', '>=', $onlineThreshold));
        } elseif ($filters['connectivity'] === 'checking') {
            $query->whereHas('currentAssignment.device', fn ($q) => $q->where('status', 'active')
                ->whereNotNull('last_seen_at')
                ->where('last_seen_at', '<', $onlineThreshold)
                ->where('last_seen_at', '>=', $offlineThreshold));
        } elseif ($filters['connectivity'] === 'offline') {
            $query->whereHas('currentAssignment.device', fn ($q) => $q->where(function ($d) use ($offlineThreshold) {
                $d->whereIn('status', ['revoked', 'suspended', 'unprovisioned'])
                    ->orWhere(fn ($x) => $x->whereNotNull('last_seen_at')->where('last_seen_at', '<', $offlineThreshold));
            }));
        } elseif ($filters['connectivity'] === 'unknown') {
            $query->where(function ($q) {
                $q->whereDoesntHave('currentAssignment.device')
                    ->orWhereHas('currentAssignment.device', fn ($d) => $d->where('status', 'active')->whereNull('last_seen_at'));
            });
        }
    }
}
