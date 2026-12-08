<?php

namespace App\Models;

use App\Enums\ActionType;
use App\Enums\ExecutionItemStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExecutionItem extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'execution_run_id',
        'workflow_step_id',
        'step_position',
        'ac_unit_id',
        'device_id',
        'ac_command_id',
        'action_type',
        'parameters',
        'target_snapshot',
        'status',
        'attempt_count',
        'last_attempt_at',
        'next_retry_at',
        'delivered_at',
        'confirmed_at',
        'failure_code',
        'failure_message',
        'last_reported',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExecutionItemStatus::class,
            'parameters' => 'array',
            'target_snapshot' => 'array',
            'last_reported' => 'array',
            'step_position' => 'integer',
            'attempt_count' => 'integer',
            'last_attempt_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'delivered_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ExecutionRun::class, 'execution_run_id');
    }

    public function acUnit(): BelongsTo
    {
        return $this->belongsTo(AcUnit::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function command(): BelongsTo
    {
        return $this->belongsTo(AcCommand::class, 'ac_command_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExecutionAttempt::class)->orderBy('attempt_no');
    }

    public function type(): ActionType
    {
        return ActionType::from($this->action_type);
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    public function requestedState(): array
    {
        return $this->type()->desiredState(is_array($this->parameters) ? $this->parameters : []);
    }

    public function requestLabel(): string
    {
        return match ($this->action_type) {
            ActionType::TurnOn->value => 'Turn ON',
            ActionType::TurnOff->value => 'Turn OFF',
            ActionType::SetTemperature->value => 'Set to '.($this->parameters['temperature_setpoint_c'] ?? '—').'°C',
            default => ucfirst(str_replace('_', ' ', (string) $this->action_type)),
        };
    }
}
