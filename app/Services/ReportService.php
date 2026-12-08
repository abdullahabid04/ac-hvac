<?php

namespace App\Services;

use App\Enums\ConnectivityStatus;
use App\Enums\EventSource;
use App\Enums\ExecutionItemStatus;
use App\Enums\PolicyValue;
use App\Models\AcGroup;
use App\Models\AcUnit;
use App\Models\Device;
use App\Models\ExecutionAttempt;
use App\Models\ExecutionItem;
use App\Models\ExecutionRun;
use App\Models\GeneratedReport;
use App\Models\Organization;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Workflow;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ReportService
{
    public function __construct(
        private UsageAggregationService $usage,
        private OnDurationCalculator $calculator,
    ) {}

    public function request(Organization $organization, User $user, string $type, array $filters, string $format = 'pdf'): GeneratedReport
    {
        $title = config('hvac.report_types')[$type] ?? 'Operational Report';

        $report = GeneratedReport::create([
            'organization_id' => $organization->id,
            'requested_by' => $user->id,
            'report_type' => $type,
            'title' => $title,
            'filters' => $filters,
            'format' => $format,
            'status' => 'processing',
            'expires_at' => now()->addDays(30),
        ]);

        try {
            $data = $this->build($organization, $type, $filters);
            $extension = $format === 'csv' ? 'csv' : 'pdf';
            $path = "reports/{$organization->id}/{$report->id}.{$extension}";

            if ($format === 'csv') {
                Storage::disk('local')->put($path, $this->csv($data));
            } else {
                $pdf = Pdf::loadView('reports.pdf', $data)->setPaper('a4', 'landscape');
                Storage::disk('local')->put($path, $pdf->output());
            }

            $report->update([
                'status' => 'completed',
                'file_path' => $path,
                'completed_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $report->update([
                'status' => 'failed',
                'error_message' => 'Report generation failed. Please check the server log.',
            ]);
        }

        return $report->refresh();
    }

    public function build(Organization $organization, string $type, array $filters): array
    {
        $tz = $organization->timezone ?: 'UTC';
        $from = Carbon::parse($filters['from'] ?? now($tz)->toDateString(), $tz)->startOfDay();
        $to = Carbon::parse($filters['to'] ?? now($tz)->toDateString(), $tz)->endOfDay();

        if ($to->lt($from)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $scope = $this->scopeLabel($organization, $filters);

        $data = match ($type) {
            'daily_usage' => $this->dailyUsage($organization, $from, $to, $filters),
            'weekly_usage' => $this->periodUsage($organization, $from, $to, $filters, 'week'),
            'monthly_usage' => $this->periodUsage($organization, $from, $to, $filters, 'month'),
            'location_usage' => $this->locationUsage($organization, $from, $to, $filters),
            'ac_history' => $this->stateHistory($organization, $from, $to, $filters, 'power_state'),
            'setpoint_history' => $this->stateHistory($organization, $from, $to, $filters, 'temperature_setpoint_c'),
            'device_connectivity' => $this->deviceConnectivity($organization),
            'operations_runs' => $this->operationsRuns($organization, $from, $to, $tz),
            'operations_groups' => $this->operationsGroups($organization, $tz),
            'operations_workflows' => $this->operationsWorkflows($organization, $tz),
            'operations_schedules' => $this->operationsSchedules($organization, $tz),
            'operations_failed' => $this->operationsFailed($organization, $from, $to, $filters, $tz),
            'operations_retries' => $this->operationsRetries($organization, $from, $to, $filters, $tz),
            'operations_ac_history' => $this->operationsAcHistory($organization, $from, $to, $filters, $tz),
            default => throw new \InvalidArgumentException('Unsupported report type.'),
        };

        $data['organization'] = $organization;
        $data['period'] = $from->format('d M Y').' – '.$to->format('d M Y');
        $data['scope'] = $scope;
        $data['timezone'] = $tz;
        $data['generated_at'] = now($tz)->format('d M Y, H:i');
        $data['notes'] = [
            'ON duration is operating time derived from known ON/OFF transitions, not electricity consumption (kWh).',
            'Unknown or stale intervals are never counted as confirmed OFF time.',
            'Setpoint is the AC target temperature, not measured room temperature.',
            'IR transmission success does not prove physical AC execution.',
            'Sample development data is illustrative and is not production evidence.',
        ];

        return $data;
    }

    private function dailyUsage(Organization $organization, Carbon $from, Carbon $to, array $filters): array
    {
        $series = $this->usage->dailySeries($organization, $from, $to, $filters);
        $rows = collect($series)->map(fn ($row) => [
            'date' => Carbon::parse($row['date'])->format('d M Y'),
            'on_duration' => $this->hours($row['seconds']),
            'incomplete' => $row['seconds'] > 0 ? 'Check intervals' : '—',
        ])->all();

        return [
            'title' => 'Daily Usage Report',
            'columns' => ['date' => 'Date', 'on_duration' => 'Known ON duration', 'incomplete' => 'Data note'],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Total known ON duration', 'value' => $this->hours(array_sum(array_column($series, 'seconds')))],
                ['label' => 'Days in range', 'value' => count($series)],
            ],
        ];
    }

    private function periodUsage(Organization $organization, Carbon $from, Carbon $to, array $filters, string $period): array
    {
        $series = $this->usage->dailySeries($organization, $from, $to, $filters);
        $grouped = collect($series)->groupBy(function ($row) use ($period) {
            $date = Carbon::parse($row['date']);

            return $period === 'week' ? $date->format('o-W') : $date->format('Y-m');
        })->map(function ($rows, $key) use ($period) {
            $first = Carbon::parse($rows->first()['date']);

            return [
                'period' => $period === 'week' ? 'Week '.$first->format('W, Y') : $first->format('F Y'),
                'on_duration' => $this->hours($rows->sum('seconds')),
                'days' => $rows->count(),
            ];
        })->values()->all();

        return [
            'title' => ucfirst($period).'ly Usage Report',
            'columns' => ['period' => ucfirst($period), 'on_duration' => 'Known ON duration', 'days' => 'Days covered'],
            'rows' => $grouped,
            'summary' => [
                ['label' => 'Total known ON duration', 'value' => $this->hours(array_sum(array_column($series, 'seconds')))],
                ['label' => 'Periods', 'value' => count($grouped)],
            ],
        ];
    }

    private function locationUsage(Organization $organization, Carbon $from, Carbon $to, array $filters): array
    {
        $rows = $this->usage->bySpace($organization, $from, $to, $filters)->map(fn ($row) => [
            'location' => implode(' › ', array_filter([$row->building_name, $row->floor_name, $row->space_name])),
            'type' => ucfirst($row->space_type),
            'acs' => $row->ac_count,
            'on_duration' => $this->hours((int) $row->on_seconds),
        ])->all();

        return [
            'title' => 'Location-wise Usage Report',
            'columns' => ['location' => 'Location', 'type' => 'Space type', 'acs' => 'ACs', 'on_duration' => 'Known ON duration'],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Locations included', 'value' => count($rows)],
                ['label' => 'Total known ON duration', 'value' => $this->hours(array_sum(array_map(fn ($row) => $this->toSeconds($row['on_duration']), $rows)))],
            ],
        ];
    }

    private function stateHistory(Organization $organization, Carbon $from, Carbon $to, array $filters, string $field): array
    {
        $query = DB::table('ac_state_history as h')
            ->join('ac_units as acs', 'acs.id', '=', 'h.ac_unit_id')
            ->join('spaces', 'spaces.id', '=', 'acs.space_id')
            ->join('floors', 'floors.id', '=', 'spaces.floor_id')
            ->join('buildings', 'buildings.id', '=', 'floors.building_id')
            ->join('sites', 'sites.id', '=', 'buildings.site_id')
            ->where('h.organization_id', $organization->id)
            ->where('h.state_field', $field)
            ->whereBetween('h.observed_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->orderByDesc('h.observed_at');

        foreach (['site_id' => 'sites.id', 'building_id' => 'buildings.id', 'floor_id' => 'floors.id', 'space_id' => 'spaces.id', 'ac_id' => 'acs.id'] as $key => $column) {
            if (! empty($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }

        $tz = $organization->timezone ?: 'UTC';
        $rows = $query->limit(5000)->get([
            'h.observed_at', 'h.new_value', 'h.source', 'h.quality', 'acs.name', 'acs.asset_code',
            'sites.name as site_name', 'buildings.name as building_name', 'spaces.name as space_name',
        ])->map(function ($row) use ($tz, $field) {
            $value = is_array($row->new_value)
                ? ($row->new_value[$field] ?? $row->new_value['power'] ?? $row->new_value['value'] ?? null)
                : $row->new_value;

            if ($field === 'power_state') {
                $value = match ((string) $value) {
                    'known_on' => 'ON',
                    'known_off' => 'OFF',
                    default => ucfirst((string) $value),
                };
            } elseif (is_numeric($value)) {
                $value = $value.'°C';
            }

            return [
                'time' => Carbon::parse($row->observed_at)->setTimezone($tz)->format('d M Y, H:i'),
                'ac' => $row->asset_code.' — '.$row->name,
                'location' => implode(' › ', array_filter([$row->site_name, $row->building_name, $row->space_name])),
                'value' => $value ?? '—',
                'source' => EventSource::tryFrom($row->source)?->label() ?? ucfirst($row->source),
                'quality' => ucfirst($row->quality),
            ];
        })->all();

        return [
            'title' => $field === 'power_state' ? 'AC ON/OFF History Report' : 'Temperature Setpoint History Report',
            'columns' => ['time' => 'Event time', 'ac' => 'Air conditioner', 'location' => 'Location', 'value' => $field === 'power_state' ? 'State' : 'Setpoint', 'source' => 'Source', 'quality' => 'Quality'],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Records', 'value' => count($rows)],
                ['label' => 'Field', 'value' => $field === 'power_state' ? 'Power state' : 'Temperature setpoint'],
            ],
        ];
    }

    private function deviceConnectivity(Organization $organization): array
    {
        $rows = Device::where('organization_id', $organization->id)
            ->with(['currentAssignment.acUnit.space.floor.building.site'])
            ->get()
            ->map(function (Device $device) {
                $ac = $device->acUnit();
                $status = $device->connectivity();

                return [
                    'device' => $device->device_uid,
                    'name' => $device->name,
                    'ac' => $ac?->asset_code ?? '—',
                    'location' => $ac?->locationLabel() ?? '—',
                    'connectivity' => $status->label(),
                    'last_seen' => $device->last_seen_at?->format('d M Y, H:i') ?? 'Never',
                    'policy' => PolicyValue::tryFrom($device->effective_remote_policy)?->label() ?? ucfirst($device->effective_remote_policy),
                    'policy_synced' => $device->policy_synced_at?->format('d M Y, H:i') ?? 'Not synchronized',
                ];
            })->all();

        return [
            'title' => 'Device Connectivity Report',
            'columns' => ['device' => 'Device ID', 'name' => 'Device', 'ac' => 'AC', 'location' => 'Location', 'connectivity' => 'Connectivity', 'last_seen' => 'Last seen', 'policy' => 'Remote policy', 'policy_synced' => 'Policy synced'],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Devices', 'value' => count($rows)],
                ['label' => 'Online', 'value' => collect($rows)->where('connectivity', ConnectivityStatus::Online->label())->count()],
                ['label' => 'Offline', 'value' => collect($rows)->where('connectivity', ConnectivityStatus::Offline->label())->count()],
            ],
        ];
    }

    private function operationsRuns(Organization $organization, Carbon $from, Carbon $to, string $tz): array
    {
        $runs = ExecutionRun::query()
            ->where('organization_id', $organization->id)
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->with(['creator'])
            ->latest('id')
            ->limit(500)
            ->get();

        $rows = $runs->map(function (ExecutionRun $run) use ($tz) {
            $snapshot = is_array($run->config_snapshot) ? $run->config_snapshot : [];
            $name = $run->isBulk()
                ? (string) data_get($snapshot, 'action.name', 'Bulk action')
                : (string) data_get($snapshot, 'workflow.name', 'Workflow');

            return [
                'run_uid' => substr($run->run_uid, 0, 8),
                'created_at' => $run->created_at?->copy()->setTimezone($tz)->format('d M Y, H:i') ?? '—',
                'type' => $run->isBulk() ? 'Bulk' : 'Workflow',
                'name' => $name,
                'source' => $run->sourceLabel(),
                'status' => $run->status->label(),
                'targets' => (string) $run->targets_total,
                'confirmed' => (string) $run->count_confirmed,
                'failed' => (string) $run->count_failed,
                'expired' => (string) $run->count_expired,
                'actor' => $run->creator?->name ?? 'Scheduler',
            ];
        })->all();

        return [
            'title' => 'Operations — Execution Runs Report',
            'columns' => [
                'run_uid' => 'Run',
                'created_at' => 'Created',
                'type' => 'Type',
                'name' => 'Operation (Snapshot)',
                'source' => 'Source',
                'status' => 'Status',
                'targets' => 'Targets',
                'confirmed' => 'Confirmed',
                'failed' => 'Failed',
                'expired' => 'Expired',
                'actor' => 'Started by',
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Runs in period', 'value' => $runs->count()],
                ['label' => 'Total targets', 'value' => $runs->sum('targets_total')],
                ['label' => 'Confirmed targets', 'value' => $runs->sum('count_confirmed')],
                ['label' => 'Failed / Expired', 'value' => $runs->sum('count_failed') + $runs->sum('count_expired')],
            ],
        ];
    }

    private function operationsGroups(Organization $organization, string $tz): array
    {
        $groups = AcGroup::query()
            ->where('organization_id', $organization->id)
            ->withCount(['members', 'events'])
            ->orderBy('name')
            ->get();

        $rows = $groups->map(fn (AcGroup $group) => [
            'name' => $group->name,
            'status' => $group->statusLabel(),
            'members' => (string) $group->members_count,
            'events' => (string) $group->events_count,
            'description' => $group->description ?? '—',
            'updated_at' => $group->updated_at?->copy()->setTimezone($tz)->format('d M Y, H:i') ?? '—',
        ])->all();

        return [
            'title' => 'Operations — AC Groups Report',
            'columns' => [
                'name' => 'Group',
                'status' => 'Status',
                'members' => 'Current members',
                'events' => 'History events',
                'description' => 'Description',
                'updated_at' => 'Last updated',
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Total groups', 'value' => $groups->count()],
                ['label' => 'Active groups', 'value' => $groups->where('status', AcGroup::STATUS_ACTIVE)->count()],
                ['label' => 'Total memberships', 'value' => $groups->sum('members_count')],
            ],
        ];
    }

    private function operationsWorkflows(Organization $organization, string $tz): array
    {
        $workflows = Workflow::query()
            ->where('organization_id', $organization->id)
            ->withCount(['steps', 'schedules'])
            ->orderBy('name')
            ->get();

        $runCounts = ExecutionRun::query()
            ->where('organization_id', $organization->id)
            ->whereNotNull('workflow_id')
            ->selectRaw('workflow_id, count(*) as total, max(created_at) as last_run')
            ->groupBy('workflow_id')
            ->get()
            ->keyBy('workflow_id');

        $rows = $workflows->map(function (Workflow $workflow) use ($runCounts, $tz) {
            $stats = $runCounts->get($workflow->id);

            return [
                'name' => $workflow->name,
                'version' => 'v'.$workflow->version,
                'status' => $workflow->statusLabel(),
                'steps' => (string) $workflow->steps_count,
                'failure_policy' => $workflow->failurePolicy()->label(),
                'schedules' => (string) $workflow->schedules_count,
                'runs' => (string) ($stats?->total ?? 0),
                'last_run' => $stats?->last_run ? Carbon::parse($stats->last_run)->setTimezone($tz)->format('d M Y, H:i') : 'Never',
            ];
        })->all();

        return [
            'title' => 'Operations — Workflows Report',
            'columns' => [
                'name' => 'Workflow',
                'version' => 'Version',
                'status' => 'Status',
                'steps' => 'Steps',
                'failure_policy' => 'Failure policy',
                'schedules' => 'Schedules',
                'runs' => 'Total runs',
                'last_run' => 'Last run',
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Workflows', 'value' => $workflows->count()],
                ['label' => 'Active workflows', 'value' => $workflows->where('status', Workflow::STATUS_ACTIVE)->count()],
            ],
        ];
    }

    private function operationsSchedules(Organization $organization, string $tz): array
    {
        $schedules = Schedule::query()
            ->where('organization_id', $organization->id)
            ->with(['actionDefinition', 'workflow'])
            ->withCount('occurrences')
            ->orderBy('name')
            ->get();

        $rows = $schedules->map(fn (Schedule $schedule) => [
            'name' => $schedule->name,
            'type' => $schedule->isActionSchedule() ? 'Bulk action' : 'Workflow',
            'operation' => $schedule->isActionSchedule()
                ? ($schedule->actionDefinition?->name ?? '—')
                : ($schedule->workflow?->name ?? '—'),
            'recurrence' => $schedule->recurrence()->label().' '.$schedule->time_of_day,
            'timezone' => $schedule->timezone,
            'status' => $schedule->statusLabel(),
            'misfire' => $schedule->misfirePolicy()->label(),
            'occurrences' => (string) $schedule->occurrences_count,
            'next_run' => $schedule->next_run_at?->copy()->setTimezone($schedule->timezone ?: $tz)->format('d M Y, H:i') ?? '—',
            'last_run' => $schedule->last_run_at?->copy()->setTimezone($tz)->format('d M Y, H:i') ?? 'Never',
        ])->all();

        return [
            'title' => 'Operations — Schedules Report',
            'columns' => [
                'name' => 'Schedule',
                'type' => 'Type',
                'operation' => 'Operation',
                'recurrence' => 'Recurrence',
                'timezone' => 'Timezone',
                'status' => 'Status',
                'misfire' => 'Misfire policy',
                'occurrences' => 'Occurrences',
                'next_run' => 'Next run',
                'last_run' => 'Last run',
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Schedules', 'value' => $schedules->count()],
                ['label' => 'Active schedules', 'value' => $schedules->where('status', Schedule::STATUS_ACTIVE)->count()],
            ],
        ];
    }

    private function operationsFailed(Organization $organization, Carbon $from, Carbon $to, array $filters, string $tz): array
    {
        $items = ExecutionItem::query()
            ->where('organization_id', $organization->id)
            ->whereIn('status', [ExecutionItemStatus::Failed->value, ExecutionItemStatus::Expired->value])
            ->whereBetween('updated_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->when(! empty($filters['ac_id']), fn ($q) => $q->where('ac_unit_id', (int) $filters['ac_id']))
            ->with(['run', 'acUnit'])
            ->latest('id')
            ->limit(500)
            ->get();

        $rows = $items->map(function (ExecutionItem $item) use ($tz) {
            $snap = is_array($item->target_snapshot) ? $item->target_snapshot : [];

            return [
                'time' => $item->updated_at?->copy()->setTimezone($tz)->format('d M Y, H:i') ?? '—',
                'run' => $item->run ? substr($item->run->run_uid, 0, 8) : '—',
                'ac' => $snap['asset_code'] ?? $item->acUnit?->asset_code ?? ('AC #'.$item->ac_unit_id),
                'location' => $snap['location'] ?? '—',
                'request' => $item->requestLabel(),
                'status' => $item->status->label(),
                'attempts' => (string) $item->attempt_count,
                'code' => $item->failure_code ?? '—',
                'reason' => $item->failure_message ?? '—',
            ];
        })->all();

        return [
            'title' => 'Operations — Failed & Expired Executions Report',
            'columns' => [
                'time' => 'Updated',
                'run' => 'Run',
                'ac' => 'AC (Snapshot)',
                'location' => 'Location (Snapshot)',
                'request' => 'Request',
                'status' => 'Status',
                'attempts' => 'Attempts',
                'code' => 'Failure code',
                'reason' => 'Message',
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Failed / Expired targets', 'value' => $items->count()],
                ['label' => 'Failed', 'value' => $items->where('status', ExecutionItemStatus::Failed)->count()],
                ['label' => 'Expired', 'value' => $items->where('status', ExecutionItemStatus::Expired)->count()],
            ],
        ];
    }

    private function operationsRetries(Organization $organization, Carbon $from, Carbon $to, array $filters, string $tz): array
    {
        $attempts = ExecutionAttempt::query()
            ->where('organization_id', $organization->id)
            ->where('attempt_no', '>', 1)
            ->whereBetween('started_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->when(! empty($filters['ac_id']), fn ($q) => $q->whereHas('item', fn ($iq) => $iq->where('ac_unit_id', (int) $filters['ac_id'])))
            ->with(['item.run', 'actor'])
            ->latest('id')
            ->limit(500)
            ->get();

        $rows = $attempts->map(function (ExecutionAttempt $attempt) use ($tz) {
            $snap = is_array($attempt->item?->target_snapshot) ? $attempt->item->target_snapshot : [];

            return [
                'started_at' => $attempt->started_at?->copy()->setTimezone($tz)->format('d M Y, H:i:s') ?? '—',
                'run' => $attempt->item?->run ? substr($attempt->item->run->run_uid, 0, 8) : '—',
                'ac' => $snap['asset_code'] ?? ('AC #'.$attempt->item?->ac_unit_id),
                'attempt_no' => '#'.$attempt->attempt_no,
                'trigger' => str_replace('_', ' ', $attempt->trigger),
                'actor' => $attempt->actor?->name ?? 'System',
                'status' => ucfirst($attempt->status),
                'reason' => $attempt->failure_message ?? '—',
            ];
        })->all();

        return [
            'title' => 'Operations — Retry History Report',
            'columns' => [
                'started_at' => 'Started',
                'run' => 'Run',
                'ac' => 'AC (Snapshot)',
                'attempt_no' => 'Attempt',
                'trigger' => 'Trigger',
                'actor' => 'Actor',
                'status' => 'Status',
                'reason' => 'Failure note',
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Retry attempts', 'value' => $attempts->count()],
                ['label' => 'Automatic retries', 'value' => $attempts->where('trigger', 'automatic_retry')->count()],
                ['label' => 'Manual retries', 'value' => $attempts->where('trigger', 'manual_retry')->count()],
            ],
        ];
    }

    private function operationsAcHistory(Organization $organization, Carbon $from, Carbon $to, array $filters, string $tz): array
    {
        $items = ExecutionItem::query()
            ->where('organization_id', $organization->id)
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->when(! empty($filters['ac_id']), fn ($q) => $q->where('ac_unit_id', (int) $filters['ac_id']))
            ->with(['run', 'acUnit'])
            ->latest('id')
            ->limit(500)
            ->get();

        $rows = $items->map(function (ExecutionItem $item) use ($tz) {
            $snap = is_array($item->target_snapshot) ? $item->target_snapshot : [];

            return [
                'created_at' => $item->created_at?->copy()->setTimezone($tz)->format('d M Y, H:i') ?? '—',
                'ac' => $snap['asset_code'] ?? $item->acUnit?->asset_code ?? ('AC #'.$item->ac_unit_id),
                'location' => $snap['location'] ?? '—',
                'source' => $item->run?->sourceLabel() ?? '—',
                'request' => $item->requestLabel(),
                'status' => $item->status->label(),
                'attempts' => (string) $item->attempt_count,
                'delivered_at' => $item->delivered_at?->copy()->setTimezone($tz)->format('d M Y, H:i') ?? '—',
                'confirmed_at' => $item->confirmed_at?->copy()->setTimezone($tz)->format('d M Y, H:i') ?? '—',
                'failure' => $item->failure_message ?? '—',
            ];
        })->all();

        return [
            'title' => 'Operations — Per-AC Execution History Report',
            'columns' => [
                'created_at' => 'Executed',
                'ac' => 'AC (Snapshot)',
                'location' => 'Location (Snapshot)',
                'source' => 'Source',
                'request' => 'Action',
                'status' => 'Status',
                'attempts' => 'Attempts',
                'delivered_at' => 'Delivered',
                'confirmed_at' => 'Confirmed',
                'failure' => 'Failure note',
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => 'Execution items', 'value' => $items->count()],
                ['label' => 'Confirmed', 'value' => $items->where('status', ExecutionItemStatus::Confirmed)->count()],
                ['label' => 'Failed / Expired', 'value' => $items->whereIn('status', [ExecutionItemStatus::Failed, ExecutionItemStatus::Expired])->count()],
            ],
        ];
    }

    private function scopeLabel(Organization $organization, array $filters): string
    {
        if (! empty($filters['ac_id'])) {
            $ac = AcUnit::where('organization_id', $organization->id)->find($filters['ac_id']);
            if ($ac) {
                return "AC: {$ac->asset_code} — {$ac->name}";
            }
        }

        if (! empty($filters['space_id'])) {
            $ac = AcUnit::where('organization_id', $organization->id)->where('space_id', $filters['space_id'])->first();
            if ($ac?->space) {
                return 'Location: '.$ac->space->fullPath();
            }
        }

        return 'Organization-wide';
    }

    private function csv(array $data): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [$data['title']]);
        fputcsv($handle, ['Organization', $data['organization']->name]);
        fputcsv($handle, ['Period', $data['period']]);
        fputcsv($handle, ['Scope', $data['scope']]);
        fputcsv($handle, ['Generated', $data['generated_at'].' ('.$data['timezone'].')']);
        fputcsv($handle, []);
        fputcsv($handle, array_values($data['columns']));

        foreach ($data['rows'] as $row) {
            fputcsv($handle, array_map(fn ($column) => $row[$column] ?? '', array_keys($data['columns'])));
        }

        fputcsv($handle, []);
        fputcsv($handle, ['Notes']);
        foreach ($data['notes'] as $note) {
            fputcsv($handle, [$note]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function hours(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0 ? "{$hours}h {$minutes}m" : "{$minutes}m";
    }

    private function toSeconds(string $value): int
    {
        if (preg_match('/(\d+)h\s*(\d+)m/', $value, $matches)) {
            return ((int) $matches[1]) * 3600 + ((int) $matches[2]) * 60;
        }

        if (preg_match('/(\d+)m/', $value, $matches)) {
            return ((int) $matches[1]) * 60;
        }

        return 0;
    }
}
