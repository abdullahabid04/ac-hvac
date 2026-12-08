<?php

namespace App\Models;

use App\Enums\ActionType;
use App\Enums\TargetType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowStep extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'workflow_id',
        'position',
        'step_type',
        'action_definition_id',
        'action_type',
        'parameters',
        'target_type',
        'target_config',
        'delay_seconds',
        'name',
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'target_config' => 'array',
            'position' => 'integer',
            'delay_seconds' => 'integer',
        ];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function actionDefinition(): BelongsTo
    {
        return $this->belongsTo(ActionDefinition::class);
    }

    public function isDelay(): bool
    {
        return $this->step_type === 'delay';
    }

    public function type(): ?ActionType
    {
        return $this->action_type ? ActionType::tryFrom($this->action_type) : null;
    }

    public function target(): ?TargetType
    {
        return $this->target_type ? TargetType::tryFrom($this->target_type) : null;
    }

    public function targetConfig(): array
    {
        return is_array($this->target_config) ? $this->target_config : [];
    }

    public function actionParameters(): array
    {
        $parameters = is_array($this->parameters) ? $this->parameters : [];

        if ($this->actionDefinition) {
            return array_merge($this->actionDefinition->parameters(), $parameters);
        }

        return $parameters;
    }

    public function label(): string
    {
        if ($this->isDelay()) {
            return 'Wait '.$this->humanDelay();
        }

        $action = $this->actionDefinition?->name ?? $this->type()?->label() ?? 'Action';

        return $action.' · '.($this->target()?->label() ?? 'target');
    }

    public function humanDelay(): string
    {
        $seconds = (int) ($this->delay_seconds ?? 0);

        if ($seconds < 60) {
            return $seconds.' second'.($seconds === 1 ? '' : 's');
        }

        $minutes = intdiv($seconds, 60);
        if ($minutes < 60) {
            return $minutes.' minute'.($minutes === 1 ? '' : 's');
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $hours.' hour'.($hours === 1 ? '' : 's').($rest ? " {$rest}m" : '');
    }
}
