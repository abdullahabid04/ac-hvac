<?php

namespace App\Models;

use App\Enums\FailurePolicy;
use App\Enums\StepCompletion;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Workflow extends Model
{
    use BelongsToOrganization, SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'organization_id',
        'name',
        'description',
        'status',
        'failure_policy',
        'step_completion',
        'retry_policy',
        'version',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'retry_policy' => 'array',
            'version' => 'integer',
        ];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class)->orderBy('position');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function failurePolicy(): FailurePolicy
    {
        return FailurePolicy::tryFrom((string) $this->failure_policy) ?? FailurePolicy::ContinueAndReport;
    }

    public function stepCompletion(): StepCompletion
    {
        return StepCompletion::tryFrom((string) $this->step_completion) ?? StepCompletion::Dispatched;
    }

    public function retryPolicy(): array
    {
        return is_array($this->retry_policy) && $this->retry_policy !== []
            ? $this->retry_policy
            : (array) config('hvac.operations.retry', []);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_ARCHIVED => 'Archived',
            default => ucfirst((string) $this->status),
        };
    }
}
