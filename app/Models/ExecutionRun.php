<?php

namespace App\Models;

use App\Enums\ExecutionItemStatus;
use App\Enums\ExecutionRunStatus;
use App\Enums\FailurePolicy;
use App\Enums\StepCompletion;
use App\Enums\TargetType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ExecutionRun extends Model
{
    use BelongsToOrganization;

    public const TYPE_BULK = 'bulk';
    public const TYPE_WORKFLOW = 'workflow';

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_SCHEDULE = 'schedule';

    protected $fillable = [
        'run_uid',
        'organization_id',
        'run_type',
        'source',
        'action_definition_id',
        'workflow_id',
        'schedule_id',
        'schedule_occurrence_id',
        'created_by',
        'status',
        'failure_policy',
        'step_completion',
        'retry_policy',
        'config_snapshot',
        'target_snapshot',
        'target_type',
        'target_config',
        'targets_total',
        'count_confirmed',
        'count_failed',
        'count_expired',
        'count_skipped',
        'count_cancelled',
        'count_pending',
        'count_awaiting_delivery',
        'count_awaiting_confirmation',
        'count_delivered',
        'current_step',
        'total_steps',
        'available_at',
        'started_at',
        'dispatch_completed_at',
        'completed_at',
        'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExecutionRunStatus::class,
            'retry_policy' => 'array',
            'config_snapshot' => 'array',
            'target_snapshot' => 'array',
            'target_config' => 'array',
            'targets_total' => 'integer',
            'count_confirmed' => 'integer',
            'count_failed' => 'integer',
            'count_expired' => 'integer',
            'count_skipped' => 'integer',
            'count_cancelled' => 'integer',
            'count_pending' => 'integer',
            'count_awaiting_delivery' => 'integer',
            'count_awaiting_confirmation' => 'integer',
            'count_delivered' => 'integer',
            'current_step' => 'integer',
            'total_steps' => 'integer',
            'available_at' => 'datetime',
            'started_at' => 'datetime',
            'dispatch_completed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $run) {
            $run->run_uid = $run->run_uid ?: (string) Str::uuid();
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExecutionItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ExecutionEvent::class)->latest('id');
    }

    public function actionDefinition(): BelongsTo
    {
        return $this->belongsTo(ActionDefinition::class);
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isBulk(): bool
    {
        return $this->run_type === self::TYPE_BULK;
    }

    public function isWorkflow(): bool
    {
        return $this->run_type === self::TYPE_WORKFLOW;
    }

    public function target(): ?TargetType
    {
        return $this->target_type ? TargetType::tryFrom($this->target_type) : null;
    }

    public function failurePolicy(): FailurePolicy
    {
        return FailurePolicy::tryFrom((string) $this->failure_policy) ?? FailurePolicy::ContinueAndReport;
    }

    public function stepCompletion(): StepCompletion
    {
        return StepCompletion::tryFrom((string) $this->step_completion) ?? StepCompletion::Dispatched;
    }

    public function progressPercent(): int
    {
        if ($this->targets_total <= 0) {
            return 0;
        }

        $done = $this->count_confirmed + $this->count_failed + $this->count_expired
            + $this->count_skipped + $this->count_cancelled;

        return (int) min(100, round(($done / $this->targets_total) * 100));
    }

    /**
     * Every item that reached the device is "resolved"; anything still queued
     * keeps the run open so monitoring can report the real outcome later.
     */
    public function isFullyResolved(): bool
    {
        return $this->items()->whereNotIn('status', [
            ExecutionItemStatus::Confirmed->value,
            ExecutionItemStatus::Failed->value,
            ExecutionItemStatus::Expired->value,
            ExecutionItemStatus::Skipped->value,
            ExecutionItemStatus::Cancelled->value,
        ])->doesntExist();
    }

    public function outcomeLabel(): string
    {
        if ($this->status === ExecutionRunStatus::Pending) {
            return 'Queued';
        }

        if ($this->status === ExecutionRunStatus::Running) {
            return 'In progress';
        }

        $parts = [];
        if ($this->count_confirmed > 0) {
            $parts[] = $this->count_confirmed.' confirmed';
        }
        if ($this->count_failed > 0) {
            $parts[] = $this->count_failed.' failed';
        }
        if ($this->count_expired > 0) {
            $parts[] = $this->count_expired.' not delivered';
        }
        if ($this->count_skipped > 0) {
            $parts[] = $this->count_skipped.' skipped';
        }
        if ($this->count_cancelled > 0) {
            $parts[] = $this->count_cancelled.' cancelled';
        }

        return $parts ? implode(', ', $parts) : $this->status->label();
    }

    public function sourceLabel(): string
    {
        return $this->source === self::SOURCE_SCHEDULE
            ? 'Schedule'
            : 'Manual';
    }
}
