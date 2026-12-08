<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExecutionEvent extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'execution_run_id',
        'execution_item_id',
        'actor_id',
        'event_type',
        'message',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ExecutionRun::class, 'execution_run_id');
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
