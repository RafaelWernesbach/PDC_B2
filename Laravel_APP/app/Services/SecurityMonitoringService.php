<?php

namespace App\Services;

use App\Models\SecurityAlert;
use App\Models\SecurityEvent;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SecurityMonitoringService
{
    /**
     * @return array<string>
     */
    public function suspiciousEventTypes(): array
    {
        return [
            'LOGIN_FAILED',
            'RATE_LIMIT',
            'ACCESS_DENIED',
            'ADMIN_ACCESS',
            'PASSWORD_RESET',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getOverview(): array
    {
        $eventsLastDayQuery = SecurityEvent::query()->where('created_at', '>=', now()->subDay());
        $alertsLastDayQuery = SecurityAlert::query()->where('created_at', '>=', now()->subDay());

        return [
            'events_24h' => (clone $eventsLastDayQuery)->count(),
            'pending_events' => SecurityEvent::query()
                ->where('status', SecurityEvent::STATUS_PENDING)
                ->count(),
            'alerts_24h' => (clone $alertsLastDayQuery)->count(),
            'high_alerts_24h' => (clone $alertsLastDayQuery)
                ->whereIn('severity', ['high', 'critical'])
                ->count(),
            'failed_logins_24h' => (clone $eventsLastDayQuery)
                ->where('event_type', 'LOGIN_FAILED')
                ->count(),
            'unique_ips_24h' => (clone $eventsLastDayQuery)
                ->whereNotNull('ip')
                ->distinct('ip')
                ->count('ip'),
            'events_trend' => $this->getHourlyValues(hours: 12),
            'alerts_trend' => $this->getHourlyValues(
                hours: 12,
                baseQuery: SecurityAlert::query(),
            ),
            'failed_logins_trend' => $this->getHourlyValues(
                hours: 12,
                baseQuery: SecurityEvent::query()->where('event_type', 'LOGIN_FAILED'),
            ),
        ];
    }

    /**
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    public function getEventsTimeline(int $hours = 24): array
    {
        return [
            'labels' => $this->getHourlyLabels($hours),
            'values' => $this->getHourlyValues($hours),
        ];
    }

    /**
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    public function getAlertSeverityBreakdown(int $days = 7): array
    {
        $counts = SecurityAlert::query()
            ->selectRaw('severity, COUNT(*) as aggregate')
            ->where('created_at', '>=', now()->subDays($days))
            ->groupBy('severity')
            ->pluck('aggregate', 'severity');

        $severityOrder = [
            'low' => 'Baixa',
            'medium' => 'Média',
            'high' => 'Alta',
            'critical' => 'Crítica',
        ];

        $labels = [];
        $values = [];

        foreach ($severityOrder as $severity => $label) {
            $labels[] = $label;
            $values[] = (int) ($counts[$severity] ?? 0);
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }

    public function getRecentSuspiciousActivityQuery(): Builder
    {
        return SecurityEvent::query()
            ->with('user')
            ->where(function (Builder $query): void {
                $query
                    ->whereIn('event_type', $this->suspiciousEventTypes())
                    ->orWhere('status_code', '>=', 400);
            })
            ->latest('created_at');
    }

    /**
     * @param  Builder<SecurityEvent>|Builder<SecurityAlert>|null  $baseQuery
     * @return array<int, int>
     */
    public function getHourlyValues(int $hours = 24, Builder | null $baseQuery = null): array
    {
        $start = now()->subHours($hours - 1)->startOfHour();

        $rows = ($baseQuery ?? SecurityEvent::query())
            ->selectRaw("strftime('%Y-%m-%d %H:00:00', created_at) as bucket")
            ->selectRaw('COUNT(*) as aggregate')
            ->where('created_at', '>=', $start)
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->pluck('aggregate', 'bucket');

        return $this->mapHourlyBuckets($start, $hours, $rows);
    }

    /**
     * @return array<int, string>
     */
    protected function getHourlyLabels(int $hours = 24): array
    {
        $start = now()->subHours($hours - 1)->startOfHour();
        $labels = [];

        for ($offset = 0; $offset < $hours; $offset++) {
            $labels[] = $start->copy()->addHours($offset)->format('H:i');
        }

        return $labels;
    }

    /**
     * @param  Collection<int|string, mixed>  $rows
     * @return array<int, int>
     */
    protected function mapHourlyBuckets(CarbonInterface $start, int $hours, Collection $rows): array
    {
        $values = [];

        for ($offset = 0; $offset < $hours; $offset++) {
            $bucket = $start->copy()->addHours($offset)->format('Y-m-d H:00:00');
            $values[] = (int) ($rows[$bucket] ?? 0);
        }

        return $values;
    }
}
