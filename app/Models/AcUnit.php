<?php

namespace App\Models;

use App\Enums\ConnectivityStatus;
use App\Enums\PowerState;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AcUnit extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'organization_id',
        'space_id',
        'ac_model_id',
        'ir_profile_version_id',
        'name',
        'asset_code',
        'serial_number',
        'desired_power_state',
        'desired_temperature_setpoint_c',
        'installation_date',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return ['installation_date' => 'date'];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function acModel(): BelongsTo
    {
        return $this->belongsTo(AcModel::class);
    }

    public function irProfileVersion(): BelongsTo
    {
        return $this->belongsTo(IrProfileVersion::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(DeviceAssignment::class)->where('is_current', true);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DeviceAssignment::class);
    }

    public function device(): ?Device
    {
        return $this->currentAssignment?->device;
    }

    public function stateSnapshot(): HasOne
    {
        return $this->hasOne(AcStateSnapshot::class);
    }

    public function stateHistory(): HasMany
    {
        return $this->hasMany(AcStateHistory::class);
    }

    public function commands(): HasMany
    {
        return $this->hasMany(AcCommand::class);
    }

    public function deviceEvents(): HasMany
    {
        return $this->hasMany(DeviceEvent::class);
    }

    public function dailyUsage(): HasMany
    {
        return $this->hasMany(AcDailyUsage::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function powerState(): PowerState
    {
        return $this->stateSnapshot?->power_state ?? PowerState::Unknown;
    }

    public function connectivity(?\Illuminate\Support\Carbon $now = null): ConnectivityStatus
    {
        return $this->device()?->connectivity($now) ?? ConnectivityStatus::Unknown;
    }

    /**
     * Authoritative presentation of the independent connectivity and reported AC
     * power-state dimensions. Never mutates reported state or desired state.
     *
     * @return array{
     *   connectivity: ConnectivityStatus,
     *   reported_power: PowerState,
     *   is_available: bool,
     *   is_stale: bool,
     *   label: string,
     *   tone: string,
     *   last_heartbeat_at: ?\Illuminate\Support\Carbon,
     *   last_confirmed_at: ?\Illuminate\Support\Carbon
     * }
     */
    public function presentedPowerState(?\Illuminate\Support\Carbon $now = null): array
    {
        $now = $now ? $now->copy() : now();
        $device = $this->device();
        $connectivity = $device?->connectivity($now) ?? ConnectivityStatus::Unknown;
        $snapshot = $this->stateSnapshot;
        $power = $snapshot?->power_state ?? PowerState::Unknown;
        $snapshotStale = $snapshot?->isStale() ?? true;

        $isKnownPower = $power === PowerState::KnownOn || $power === PowerState::KnownOff;

        if ($connectivity === ConnectivityStatus::Checking) {
            return [
                'connectivity' => $connectivity,
                'reported_power' => $power,
                'is_available' => false,
                'is_stale' => true,
                'label' => $isKnownPower ? 'AC Unavailable' : 'Unknown',
                'tone' => $isKnownPower ? 'unavailable' : 'unknown',
                'last_heartbeat_at' => $device?->last_seen_at,
                'last_confirmed_at' => $snapshot?->observed_at,
            ];
        }

        if ($connectivity === ConnectivityStatus::Offline) {
            $label = match ($power) {
                PowerState::KnownOn => 'Last known ON',
                PowerState::KnownOff => 'Last known OFF',
                default => 'Unknown',
            };

            return [
                'connectivity' => $connectivity,
                'reported_power' => $power,
                'is_available' => false,
                'is_stale' => true,
                'label' => $label,
                'tone' => $isKnownPower ? 'stale' : 'unknown',
                'last_heartbeat_at' => $device?->last_seen_at,
                'last_confirmed_at' => $snapshot?->observed_at,
            ];
        }

        if ($connectivity === ConnectivityStatus::Online) {
            if (! $isKnownPower) {
                return [
                    'connectivity' => $connectivity,
                    'reported_power' => $power,
                    'is_available' => false,
                    'is_stale' => $snapshotStale,
                    'label' => $power === PowerState::Stale ? 'Stale' : 'Unknown',
                    'tone' => $power === PowerState::Stale ? 'stale' : 'unknown',
                    'last_heartbeat_at' => $device?->last_seen_at,
                    'last_confirmed_at' => $snapshot?->observed_at,
                ];
            }

            if ($snapshotStale) {
                return [
                    'connectivity' => $connectivity,
                    'reported_power' => $power,
                    'is_available' => false,
                    'is_stale' => true,
                    'label' => 'Stale '.$power->shortLabel(),
                    'tone' => 'stale',
                    'last_heartbeat_at' => $device?->last_seen_at,
                    'last_confirmed_at' => $snapshot?->observed_at,
                ];
            }

            return [
                'connectivity' => $connectivity,
                'reported_power' => $power,
                'is_available' => true,
                'is_stale' => false,
                'label' => $power->shortLabel(),
                'tone' => $power === PowerState::KnownOn ? 'on' : 'off',
                'last_heartbeat_at' => $device?->last_seen_at,
                'last_confirmed_at' => $snapshot?->observed_at,
            ];
        }

        // Connectivity is Unknown (no device assigned or never seen).
        $label = $isKnownPower
            ? ($snapshotStale ? 'Last known '.$power->shortLabel() : $power->shortLabel())
            : 'Unknown';

        return [
            'connectivity' => $connectivity,
            'reported_power' => $power,
            'is_available' => false,
            'is_stale' => true,
            'label' => $label,
            'tone' => $isKnownPower ? 'stale' : 'unknown',
            'last_heartbeat_at' => $device?->last_seen_at,
            'last_confirmed_at' => $snapshot?->observed_at,
        ];
    }

    public function locationLabel(): string
    {
        if (! $this->space) {
            return 'Unassigned location';
        }

        $floor = $this->space->floor;
        $building = $floor?->building;
        $site = $building?->site;

        return collect([
            $this->space->name,
            $floor?->name,
            $building?->name,
            $site?->name,
        ])->filter()->implode(', ');
    }

    public function profileSummary(): string
    {
        if (! $this->acModel) {
            return 'Model not recorded';
        }

        $model = $this->acModel->displayName();
        $variant = $this->acModel->remote_variant ? " ({$this->acModel->remote_variant})" : '';

        return $model.$variant;
    }

    public function temperatureMin(): ?int
    {
        return $this->irProfileVersion?->temperature_min_c;
    }

    public function temperatureMax(): ?int
    {
        return $this->irProfileVersion?->temperature_max_c;
    }

    public function temperatureStep(): float
    {
        return (float) ($this->irProfileVersion?->temperature_step_c ?? 1);
    }

    /**
     * Centralized default operating temperature setpoint clamped to this AC's
     * capability profile range (if configured). Never persisted as a device report.
     */
    public function defaultTemperatureSetpointC(): int
    {
        $default = (int) config('hvac.default_temperature_setpoint', 22);
        $min = $this->temperatureMin();
        $max = $this->temperatureMax();

        if ($min !== null && $default < $min) {
            return $min;
        }
        if ($max !== null && $default > $max) {
            return $max;
        }

        return $default;
    }

    /**
     * Validate whether a candidate temperature setpoint is usable for this AC.
     */
    public function isValidTemperatureCandidate(mixed $value): bool
    {
        if ($value === null || ! is_numeric($value)) {
            return false;
        }

        $temp = (int) $value;
        $min = $this->temperatureMin() ?? 10;
        $max = $this->temperatureMax() ?? 35;

        return $temp >= $min && $temp <= $max;
    }

    /**
     * Resolve effective operating temperature setpoint using priority:
     * 1. Valid desired setpoint
     * 2. Valid reported setpoint
     * 3. Configured default setpoint (clamped to profile bounds)
     */
    public function effectiveTemperatureSetpointC(): int
    {
        if ($this->isValidTemperatureCandidate($this->desired_temperature_setpoint_c)) {
            return (int) $this->desired_temperature_setpoint_c;
        }

        $reported = $this->stateSnapshot?->temperature_setpoint_c;
        if ($this->isValidTemperatureCandidate($reported)) {
            return (int) $reported;
        }

        return $this->defaultTemperatureSetpointC();
    }

    /**
     * Identify which source supplied the effective temperature setpoint.
     *
     * @return 'desired'|'reported'|'default'
     */
    public function effectiveTemperatureSource(): string
    {
        if ($this->isValidTemperatureCandidate($this->desired_temperature_setpoint_c)) {
            return 'desired';
        }

        if ($this->isValidTemperatureCandidate($this->stateSnapshot?->temperature_setpoint_c)) {
            return 'reported';
        }

        return 'default';
    }

    public function supportsProfileControl(): bool
    {
        return $this->irProfileVersion?->isValidated() === true;
    }

    /**
     * Get the desired power state set by the dashboard.
     * Returns 'on', 'off', or null if not set.
     */
    public function desiredPowerState(): ?string
    {
        return $this->desired_power_state;
    }

    /**
     * Get the desired temperature setpoint set by the dashboard.
     */
    public function desiredTemperatureSetpointC(): ?int
    {
        return $this->desired_temperature_setpoint_c;
    }

    /**
     * Get the latest desired power state as a boolean, or null.
     */
    public function desiredPowerStateBool(): ?bool
    {
        if ($this->desired_power_state === null) {
            return null;
        }
        return strtolower((string) $this->desired_power_state) === 'on';
    }

    /**
     * Check if the AC has a pending desired state change that differs from current.
     */
    public function hasPendingDesiredStateChange(): bool
    {
        if ($this->desired_power_state === null && $this->desired_temperature_setpoint_c === null) {
            return false;
        }

        $snapshot = $this->stateSnapshot;
        $currentPower = $snapshot?->power_state?->value;
        $currentSetpoint = $snapshot?->temperature_setpoint_c;

        if ($this->desired_power_state !== null && strtolower((string) $this->desired_power_state) !== $currentPower) {
            return true;
        }

        if ($this->desired_temperature_setpoint_c !== null && $this->desired_temperature_setpoint_c !== $currentSetpoint) {
            return true;
        }

        return false;
    }
}
