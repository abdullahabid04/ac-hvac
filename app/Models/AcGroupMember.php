<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcGroupMember extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'organization_id',
        'ac_group_id',
        'ac_unit_id',
        'added_by',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(AcGroup::class, 'ac_group_id');
    }

    public function acUnit(): BelongsTo
    {
        return $this->belongsTo(AcUnit::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
