<?php

namespace App\Models;

use App\Enums\MisfirePolicy;
use App\Enums\ScheduleRecurrence;
use App\Enums\TargetType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Schedule extends Model
{
    use BelongsToOrganization, SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_DISABLED = 'disabled';
    public const STATUS_ARCHIVED = 'archived';

    public const RUN_TYPE_ACTION = 'action';
    public const RUN_TYPE_WORKFLOW = 'workflow';

    protected $fillable = [
        'organization_id',
        'name',
        'description',
        'run_type',
        'action_definition_id',
        'workflow_id',
        'target_type',
        'target_config',
        'action_parameters',
        'recurrence',
        'time_of_day',
        'day_of_week',
        'day_of_month',
        'run_date',
        'timezone',
        'status',
        'misfire_policy',
        'misfire_grace_minutes',
        'overlap_policy',
        'next_run_at',
        'last_run_at',
        'last_dispatched_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'target_config' => 'array',
            'action_parameters' => 'array',
            'run_date' => 'date',
            'day_of_week' => 'integer',
            'day_of_month' => 'integer',
            'misfire_grace_minutes' => 'integer',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
            'last_dispatched_at' => 'datetime',
        ];
    }

    public function actionDefinition(): BelongsTo
    {
        return $this->belongsTo(ActionDefinition::class);
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(ScheduleOccurrence::class)->latest('scheduled_for');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ExecutionRun::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function recurrence(): ScheduleRecurrence
    {
        return ScheduleRecurrence::tryFrom((string) $this->recurrence) ?? ScheduleRecurrence::Once;
    }

    public function misfirePolicy(): MisfirePolicy
    {
        return MisfirePolicy::tryFrom((string) $this->misfire_policy) ?? MisfirePolicy::RunOnce;
    }

    public function target(): ?TargetType
    {
        return $this->target_type ? TargetType::tryFrom($this->target_type) : null;
    }

    public function targetConfig(): array
    {
        return is_array($this->target_config) ? $this->target_config : [];
    }

    public function isActionSchedule(): bool
    {
        return $this->run_type === self::RUN_TYPE_ACTION;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_DISABLED => 'Disabled',
            self::STATUS_ARCHIVED => 'Archived',
            default => ucfirst((string) $this->status),
        };
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function localTime(string $attribute): ?Carbon
    {
        $value = $this->getAttribute($attribute);

        if (! $value instanceof Carbon) {
            return null;
        }

        return $value->copy()->setTimezone($this->timezone ?: 'UTC');
    }
}
