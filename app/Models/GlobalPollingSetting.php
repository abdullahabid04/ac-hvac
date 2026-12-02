<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GlobalPollingSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    protected $casts = [
        'value' => 'integer',
    ];

    public static function getInterval(): int
    {
        $setting = self::where('key', 'heartbeat_interval_seconds')->first();

        if (! $setting || ! is_numeric($setting->value) || $setting->value < 30 || $setting->value > 600) {
            return 30;
        }

        return (int) $setting->value;
    }

    public static function setInterval(int $value, ?int $updatedBy = null): self
    {
        return self::updateOrCreate(
            ['key' => 'heartbeat_interval_seconds'],
            [
                'value' => max(30, min(600, (int) $value)),
                'updated_by' => $updatedBy,
            ],
        );
    }
}
