<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcGroupEvent extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'ac_group_id',
        'actor_id',
        'ac_unit_id',
        'event_type',
        'before',
        'after',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AcGroup::class, 'ac_group_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function acUnit(): BelongsTo
    {
        return $this->belongsTo(AcUnit::class);
    }

    public function label(): string
    {
        return match ($this->event_type) {
            'group_created' => 'Group created',
            'group_updated' => 'Group updated',
            'group_activated' => 'Group activated',
            'group_deactivated' => 'Group deactivated',
            'group_archived' => 'Group archived',
            'group_deleted' => 'Group deleted',
            'member_added' => 'AC added',
            'member_removed' => 'AC removed',
            default => ucfirst(str_replace('_', ' ', (string) $this->event_type)),
        };
    }
}
