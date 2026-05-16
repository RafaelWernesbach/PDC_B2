<?php

namespace App\Services;

use App\Models\SecurityAlert;
use App\Models\SecurityEvent;
use App\Models\SecurityMetric;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SecurityAnalyticsSnapshotService
{
    public const SNAPSHOT_TYPE = 'analysis_snapshot';

    public const SNAPSHOT_KEY = 'security_dashboard';

    /**
     * @return array<string, mixed>
     */
    public function defaultFilters(): array
    {
        $end = now()->seconds(0);

        return [
            'start_at' => $end->copy()->subDay()->format('Y-m-d H:i'),
            'end_at' => $end->format('Y-m-d H:i'),
            'top_n' => 5,
            'timeline_granularity' => 'auto',
            'error_status_threshold' => 400,
        ];
    }

    public function getLatestSnapshot(): ?SecurityMetric
    {
        return SecurityMetric::query()
            ->where('metric_type', self::SNAPSHOT_TYPE)
            ->where('metric_key', self::SNAPSHOT_KEY)
            ->latest('created_at')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function run(array $filters): SecurityMetric
    {
        $normalized = $this->normalizeFilters($filters);
        $payload = $this->buildPayload($normalized);

        return DB::transaction(function () use ($normalized, $payload): SecurityMetric {
            SecurityMetric::query()
                ->where('metric_type', self::SNAPSHOT_TYPE)
                ->where('metric_key', self::SNAPSHOT_KEY)
                ->delete();

            return SecurityMetric::create([
                'metric_type' => self::SNAPSHOT_TYPE,
                'metric_key' => self::SNAPSHOT_KEY,
                'metric_value' => $payload['summary']['total_events'],
                'period_start' => $normalized['start_at']->format('Y-m-d H:i:s'),
                'period_end' => $normalized['end_at']->format('Y-m-d H:i:s'),
                'created_at' => now()->format('Y-m-d H:i:s'),
                'metadata' => $payload,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }
     */
    public function normalizeFilters(array $filters): array
    {
        $defaults = $this->defaultFilters();
        $startAt = Carbon::parse($filters['start_at'] ?? $defaults['start_at']);
        $endAt = Carbon::parse($filters['end_at'] ?? $defaults['end_at']);

        if ($endAt->lessThanOrEqualTo($startAt)) {
            throw ValidationException::withMessages([
                'filters.end_at' => 'O fim do intervalo precisa ser posterior ao inicio.',
            ]);
        }

        $topN = (int) ($filters['top_n'] ?? $defaults['top_n']);
        $topN = max(3, min(10, $topN));

        $granularity = (string) ($filters['timeline_granularity'] ?? $defaults['timeline_granularity']);
        $granularity = in_array($granularity, ['auto', 'hour', 'day'], true) ? $granularity : 'auto';

        $errorThreshold = (int) ($filters['error_status_threshold'] ?? $defaults['error_status_threshold']);
        $errorThreshold = in_array($errorThreshold, [400, 500], true) ? $errorThreshold : 400;

        return [
            'start_at' => $startAt->seconds(0),
            'end_at' => $endAt->seconds(59),
            'top_n' => $topN,
            'timeline_granularity' => $granularity,
            'error_status_threshold' => $errorThreshold,
        ];
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return array<string, mixed>
     */
    protected function buildPayload(array $filters): array
    {
        $errorThreshold = $filters['error_status_threshold'];
        $eventsQuery = $this->eventsQuery($filters);
        $alertsQuery = $this->alertsQuery($filters);
        $suspiciousEventsQuery = $this->suspiciousEventsQuery($filters);

        $totalEvents = (clone $eventsQuery)->count();
        $totalAlerts = (clone $alertsQuery)->count();
        $errorEvents = (clone $eventsQuery)
            ->where('status_code', '>=', $errorThreshold)
            ->count();
        $suspiciousEvents = (clone $suspiciousEventsQuery)->count();
        $uniqueSuspiciousUsers = (clone $suspiciousEventsQuery)
            ->whereNotNull('user_id')
            ->distinct('user_id')
            ->count('user_id');
        $uniqueSuspiciousIps = (clone $suspiciousEventsQuery)
            ->whereNotNull('ip')
            ->distinct('ip')
            ->count('ip');

        return [
            'engine' => [
                'name' => 'local-analytics-snapshot',
                'mode' => 'compat-pyspark',
                'note' => 'Snapshot persistido no Laravel, pronto para ser substituido pelo job PySpark.',
            ],
            'filters' => [
                'start_at' => $filters['start_at']->format('Y-m-d H:i:s'),
                'end_at' => $filters['end_at']->format('Y-m-d H:i:s'),
                'top_n' => $filters['top_n'],
                'timeline_granularity' => $this->resolveGranularity($filters['start_at'], $filters['end_at'], $filters['timeline_granularity']),
                'error_status_threshold' => $errorThreshold,
            ],
            'summary' => [
                'total_events' => $totalEvents,
                'total_alerts' => $totalAlerts,
                'error_events' => $errorEvents,
                'error_rate' => $this->safePercentage($errorEvents, $totalEvents),
                'suspicious_events' => $suspiciousEvents,
                'suspicious_rate' => $this->safePercentage($suspiciousEvents, $totalEvents),
                'unique_suspicious_users' => $uniqueSuspiciousUsers,
                'unique_suspicious_ips' => $uniqueSuspiciousIps,
            ],
            'charts' => [
                'activity_timeline' => $this->buildTimelineChart($filters),
                'suspicious_event_breakdown' => $this->buildSuspiciousEventBreakdown($filters),
                'top_endpoints' => $this->buildTopEndpointsChart($filters),
            ],
            'tables' => [
                'top_users' => $this->buildTopUsersTable($filters),
                'top_ips' => $this->buildTopIpsTable($filters),
                'top_endpoints' => $this->buildTopEndpointsTable($filters),
            ],
            'generated_at' => now()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return Builder<SecurityEvent>
     */
    protected function eventsQuery(array $filters): Builder
    {
        return SecurityEvent::query()
            ->whereBetween('security_events.created_at', [
                $filters['start_at']->format('Y-m-d H:i:s'),
                $filters['end_at']->format('Y-m-d H:i:s'),
            ]);
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return Builder<SecurityAlert>
     */
    protected function alertsQuery(array $filters): Builder
    {
        return SecurityAlert::query()
            ->whereBetween('security_alerts.created_at', [
                $filters['start_at']->format('Y-m-d H:i:s'),
                $filters['end_at']->format('Y-m-d H:i:s'),
            ]);
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return Builder<SecurityEvent>
     */
    protected function suspiciousEventsQuery(array $filters): Builder
    {
        return $this->applySuspiciousEventScope(
            $this->eventsQuery($filters),
            $filters['error_status_threshold'],
        );
    }

    /**
     * @param  Builder<SecurityEvent>  $query
     * @return Builder<SecurityEvent>
     */
    protected function applySuspiciousEventScope(Builder $query, int $errorThreshold): Builder
    {
        return $query->where(function (Builder $query) use ($errorThreshold): void {
            $query
                ->whereIn('event_type', $this->suspiciousEventTypes())
                ->orWhere('status_code', '>=', $errorThreshold);
        });
    }

    /**
     * @return array<string>
     */
    protected function suspiciousEventTypes(): array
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
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return array<string, mixed>
     */
    protected function buildTimelineChart(array $filters): array
    {
        $granularity = $this->resolveGranularity(
            $filters['start_at'],
            $filters['end_at'],
            $filters['timeline_granularity'],
        );

        $bucketSql = $granularity === 'day'
            ? "strftime('%Y-%m-%d', created_at)"
            : "strftime('%Y-%m-%d %H:00:00', created_at)";
        $bucketFormat = $granularity === 'day' ? 'Y-m-d' : 'Y-m-d H:00:00';
        $labelFormat = $granularity === 'day' ? 'd/m' : 'd/m H:i';
        $cursor = $granularity === 'day'
            ? $filters['start_at']->copy()->startOfDay()
            : $filters['start_at']->copy()->startOfHour();
        $end = $granularity === 'day'
            ? $filters['end_at']->copy()->startOfDay()
            : $filters['end_at']->copy()->startOfHour();

        $events = (clone $this->eventsQuery($filters))
            ->selectRaw("{$bucketSql} as bucket")
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->pluck('aggregate', 'bucket');

        $suspicious = (clone $this->suspiciousEventsQuery($filters))
            ->selectRaw("{$bucketSql} as bucket")
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->pluck('aggregate', 'bucket');

        $alerts = (clone $this->alertsQuery($filters))
            ->selectRaw("{$bucketSql} as bucket")
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->pluck('aggregate', 'bucket');

        $labels = [];
        $eventValues = [];
        $suspiciousValues = [];
        $alertValues = [];

        foreach (CarbonPeriod::create($cursor, $granularity === 'day' ? '1 day' : '1 hour', $end) as $bucket) {
            $key = $bucket->format($bucketFormat);
            $labels[] = $bucket->format($labelFormat);
            $eventValues[] = (int) ($events[$key] ?? 0);
            $suspiciousValues[] = (int) ($suspicious[$key] ?? 0);
            $alertValues[] = (int) ($alerts[$key] ?? 0);
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'Eventos',
                    'data' => $eventValues,
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.14)',
                    'tension' => 0.35,
                    'fill' => true,
                ],
                [
                    'label' => 'Suspeitos',
                    'data' => $suspiciousValues,
                    'borderColor' => '#ef4444',
                    'backgroundColor' => 'rgba(239, 68, 68, 0.12)',
                    'tension' => 0.35,
                    'fill' => false,
                ],
                [
                    'label' => 'Alertas',
                    'data' => $alertValues,
                    'borderColor' => '#0ea5e9',
                    'backgroundColor' => 'rgba(14, 165, 233, 0.12)',
                    'tension' => 0.35,
                    'fill' => false,
                ],
            ],
        ];
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return array<string, mixed>
     */
    protected function buildSuspiciousEventBreakdown(array $filters): array
    {
        $counts = (clone $this->suspiciousEventsQuery($filters))
            ->selectRaw('event_type, COUNT(*) as aggregate')
            ->groupBy('event_type')
            ->orderByDesc('aggregate')
            ->pluck('aggregate', 'event_type');

        return [
            'labels' => array_keys($counts->all()),
            'datasets' => [
                [
                    'label' => 'Eventos suspeitos',
                    'data' => array_values(array_map('intval', $counts->all())),
                    'backgroundColor' => [
                        '#ef4444',
                        '#f59e0b',
                        '#0ea5e9',
                        '#10b981',
                        '#8b5cf6',
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return array<string, mixed>
     */
    protected function buildTopEndpointsChart(array $filters): array
    {
        $rows = collect($this->buildTopEndpointsTable($filters));

        return [
            'labels' => $rows->pluck('endpoint')->all(),
            'datasets' => [
                [
                    'label' => 'Hits',
                    'data' => $rows->pluck('hits')->map(fn (mixed $value): int => (int) $value)->all(),
                    'backgroundColor' => '#0ea5e9',
                ],
            ],
        ];
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return array<int, array<string, mixed>>
     */
    protected function buildTopUsersTable(array $filters): array
    {
        $eventRows = (clone $this->suspiciousEventsQuery($filters))
            ->leftJoin('users', 'users.id', '=', 'security_events.user_id')
            ->selectRaw("COALESCE(users.email, 'Visitante') as actor")
            ->selectRaw('COUNT(*) as suspicious_events')
            ->selectRaw('MAX(security_events.created_at) as last_seen')
            ->groupBy('users.email')
            ->get();

        $alertRows = (clone $this->alertsQuery($filters))
            ->leftJoin('users', 'users.id', '=', 'security_alerts.user_id')
            ->selectRaw("COALESCE(users.email, 'Visitante') as actor")
            ->selectRaw('COUNT(*) as alerts')
            ->selectRaw($this->alertWeightSql() . ' as score_from_alerts')
            ->groupBy('users.email')
            ->get();

        return $this->mergeActorRows($eventRows, $alertRows, $filters['top_n'], 'actor');
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return array<int, array<string, mixed>>
     */
    protected function buildTopIpsTable(array $filters): array
    {
        $eventRows = (clone $this->suspiciousEventsQuery($filters))
            ->selectRaw("COALESCE(ip, 'sem-ip') as actor")
            ->selectRaw('COUNT(*) as suspicious_events')
            ->selectRaw('MAX(created_at) as last_seen')
            ->groupBy('ip')
            ->get();

        $alertRows = (clone $this->alertsQuery($filters))
            ->selectRaw("COALESCE(ip, 'sem-ip') as actor")
            ->selectRaw('COUNT(*) as alerts')
            ->selectRaw($this->alertWeightSql() . ' as score_from_alerts')
            ->groupBy('ip')
            ->get();

        return $this->mergeActorRows($eventRows, $alertRows, $filters['top_n'], 'actor');
    }

    /**
     * @param  Collection<int, object>  $eventRows
     * @param  Collection<int, object>  $alertRows
     * @return array<int, array<string, mixed>>
     */
    protected function mergeActorRows(Collection $eventRows, Collection $alertRows, int $topN, string $key): array
    {
        $actors = [];

        foreach ($eventRows as $row) {
            $label = (string) $row->{$key};
            $actors[$label] = [
                'label' => $label,
                'suspicious_events' => (int) $row->suspicious_events,
                'alerts' => 0,
                'score' => (float) $row->suspicious_events,
                'last_seen' => $row->last_seen,
            ];
        }

        foreach ($alertRows as $row) {
            $label = (string) $row->{$key};
            $actors[$label] ??= [
                'label' => $label,
                'suspicious_events' => 0,
                'alerts' => 0,
                'score' => 0.0,
                'last_seen' => null,
            ];

            $actors[$label]['alerts'] = (int) $row->alerts;
            $actors[$label]['score'] += (float) $row->score_from_alerts;
        }

        return collect($actors)
            ->sortByDesc(fn (array $row): array => [$row['score'], $row['suspicious_events'], $row['alerts']])
            ->take($topN)
            ->values()
            ->map(fn (array $row): array => [
                'label' => $row['label'],
                'suspicious_events' => $row['suspicious_events'],
                'alerts' => $row['alerts'],
                'score' => round($row['score'], 2),
                'last_seen' => $row['last_seen'],
            ])
            ->all();
    }

    /**
     * @param  array{
     *     start_at: Carbon,
     *     end_at: Carbon,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return array<int, array<string, mixed>>
     */
    protected function buildTopEndpointsTable(array $filters): array
    {
        $errorThreshold = $filters['error_status_threshold'];
        $suspiciousTypesSql = $this->quoteSqlList($this->suspiciousEventTypes());

        return $this->eventsQuery($filters)
            ->selectRaw("COALESCE(endpoint, '(sem endpoint)') as endpoint_label")
            ->selectRaw('COUNT(*) as hits')
            ->selectRaw("SUM(CASE WHEN status_code >= {$errorThreshold} THEN 1 ELSE 0 END) as error_hits")
            ->selectRaw("SUM(CASE WHEN event_type IN ({$suspiciousTypesSql}) OR status_code >= {$errorThreshold} THEN 1 ELSE 0 END) as suspicious_hits")
            ->selectRaw('MAX(created_at) as last_seen')
            ->groupBy('endpoint')
            ->orderByDesc('hits')
            ->limit($filters['top_n'])
            ->get()
            ->map(fn (object $row): array => [
                'endpoint' => (string) $row->endpoint_label,
                'hits' => (int) $row->hits,
                'suspicious_hits' => (int) $row->suspicious_hits,
                'error_hits' => (int) $row->error_hits,
                'last_seen' => $row->last_seen,
            ])
            ->all();
    }

    protected function alertWeightSql(): string
    {
        return "SUM(CASE severity
            WHEN 'critical' THEN 3
            WHEN 'high' THEN 2
            WHEN 'medium' THEN 1.5
            ELSE 1
        END)";
    }

    protected function quoteSqlList(array $values): string
    {
        return collect($values)
            ->map(fn (string $value): string => "'" . str_replace("'", "''", $value) . "'")
            ->implode(', ');
    }

    protected function resolveGranularity(CarbonInterface $startAt, CarbonInterface $endAt, string $requested): string
    {
        if (in_array($requested, ['hour', 'day'], true)) {
            return $requested;
        }

        return $startAt->diffInHours($endAt) > 48 ? 'day' : 'hour';
    }

    protected function safePercentage(int $portion, int $total): float
    {
        if ($total === 0) {
            return 0.0;
        }

        return round(($portion / $total) * 100, 2);
    }
}
