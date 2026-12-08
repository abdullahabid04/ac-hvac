<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExecutionAttempt extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'execution_item_id',
        'attempt_no',
        'trigger',
        'status',
        'ac_command_id',
        'requested',
        'failure_code',
        'failure_message',
        'actor_id',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'requested' => 'array',
            'attempt_no' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ExecutionItem::class, 'execution_item_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
