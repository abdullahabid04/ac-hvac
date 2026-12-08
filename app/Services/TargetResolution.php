<?php

namespace App\Services;

use App\Models\AcUnit;
use Illuminate\Support\Collection;

/**
 * Immutable result of resolving an execution target at run time.
 */
class TargetResolution
{
    /**
     * @param  Collection<int, AcUnit>  $acUnits
     * @param  list<int>  $ignoredIds
     */
    public function __construct(
        public readonly Collection $acUnits,
        public readonly array $ignoredIds = [],
        public readonly bool $truncated = false,
        public readonly int $matched = 0,
    ) {}

    public function count(): int
    {
        return $this->acUnits->count();
    }

    public function isEmpty(): bool
    {
        return $this->acUnits->isEmpty();
    }

    /** @return list<int> */
    public function ids(): array
    {
        return $this->acUnits->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function snapshot(): array
    {
        return $this->acUnits->map(fn (AcUnit $ac) => [
            'ac_unit_id' => $ac->id,
            'asset_code' => $ac->asset_code,
            'name' => $ac->name,
            'location' => $ac->locationLabel(),
            'status' => $ac->status,
        ])->values()->all();
    }
}
