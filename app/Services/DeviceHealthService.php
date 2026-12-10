<?php

namespace App\Services;

use App\Enums\EventSource;
use App\Enums\NotificationSeverity;
use App\Models\Device;
use App\Models\GlobalPollingSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DeviceHealthService
{
    public function __construct(
        private NotificationService $notifications,
        private ActivityService $activity,
    ) {}

    public function recordHeartbeat(Device $device, array $data, ?Carbon $occurredAt = null): void
    {
        $heartbeatAt = ($occurredAt ?? now())->copy();
        $reconnected = false;

        DB::transaction(function () use ($device, $data, $heartbeatAt, &$reconnected) {
            /** @var Device|null $locked */
            $locked = Device::query()->whereKey($device->id)->lockForUpdate()->first();

            if (! $locked) {
                return;
            }

            // Monotonic guard: a delayed or out-of-order heartbeat must never
            // move last_seen_at backwards or clobber a newer valid heartbeat.
            $existingLastSeen = $locked->last_seen_at;
            $isOlder = $existingLastSeen !== null && $heartbeatAt->lt($existingLastSeen);

            if ($isOlder) {
                return;
            }

            $reconnected = $locked->offline_notified_at !== null;

            $locked->update([
                'last_seen_at' => $heartbeatAt,
                'offline_notified_at' => null,
                'firmware_version' => $data['firmware_version'] ?? $locked->firmware_version,
                'wifi_rssi_dbm' => $data['wifi_rssi_dbmm'] ?? $data['wifi_rssi_dbm'] ?? $locked->wifi_rssi_dbm,
            ]);
        });

        $device->refresh();

        if ($reconnected) {
            $ac = $device->acUnit();
            $this->notifications->notify(
                $device->organization,
                'device_reconnected',
                NotificationSeverity::Info,
                "{$device->name} is back online",
                'The ESP32 controller reported a heartbeat and is connected again. Device connectivity does not confirm AC power state.',
                $ac,
                $device,
                null,
                $ac ? route('acs.show', $ac) : null,
            );

            $this->activity->record(
                $device->organization,
                $ac,
                EventSource::Device,
                'device_reconnected',
                "{$device->name} reconnected and reported a heartbeat.",
                'success',
                device: $device,
            );
        }
    }

    public function detectOfflineDevices(?Carbon $now = null): int
    {
        // Offline is reached only after TWO complete missed intervals.
        // The global polling interval is stored in SECONDS (30–600s).
        $now = $now ? $now->copy() : now();
        $interval = (int) GlobalPollingSetting::getInterval();
        $threshold = $now->copy()->subSeconds($interval * 2);

        $devices = Device::query()
            ->whereIn('status', ['active'])
            ->whereNotNull('last_seen_at')
            ->where('last_seen_at', '<', $threshold)
            ->whereNull('offline_notified_at')
            ->with('organization', 'currentAssignment.acUnit')
            ->get();

        $flagged = 0;

        foreach ($devices as $device) {
            // Atomic conditional update guarantees a concurrent valid heartbeat
            // arriving after the initial SELECT can never be clobbered by a
            // stale offline-detection pass.
            $updated = Device::query()
                ->whereKey($device->id)
                ->where('status', 'active')
                ->whereNull('offline_notified_at')
                ->whereNotNull('last_seen_at')
                ->where('last_seen_at', '<', $threshold)
                ->update(['offline_notified_at' => $now]);

            if ($updated === 0) {
                continue;
            }

            $device->offline_notified_at = $now;
            $flagged++;
            $ac = $device->acUnit();

            $this->notifications->notify(
                $device->organization,
                'device_offline',
                NotificationSeverity::Alert,
                "{$device->name} is offline",
                'No heartbeat has been received within the configured threshold. The AC last-known state is not changed to OFF.',
                $ac,
                $device,
                null,
                $ac ? route('acs.show', $ac) : null,
            );

            $this->activity->record(
                $device->organization,
                $ac,
                EventSource::System,
                'device_offline',
                "{$device->name} stopped reporting heartbeats. AC state is not assumed OFF.",
                'warning',
                device: $device,
            );
        }

        return $flagged;
    }
}
