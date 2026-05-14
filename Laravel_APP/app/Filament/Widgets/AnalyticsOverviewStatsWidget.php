<?php

namespace App\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AnalyticsOverviewStatsWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    public ?array $analysisSnapshot = null;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $summary = $this->analysisSnapshot['summary'] ?? [];

        return [
            Stat::make('Eventos no intervalo', number_format((int) ($summary['total_events'] ?? 0), 0, ',', '.'))
                ->description('Base total de eventos considerados no dashboard')
                ->icon(Heroicon::OutlinedQueueList),
            Stat::make('Alertas no intervalo', number_format((int) ($summary['total_alerts'] ?? 0), 0, ',', '.'))
                ->description('Saidas operacionais correlacionadas no mesmo recorte')
                ->icon(Heroicon::OutlinedBellAlert),
            Stat::make('Taxa de erro HTTP', number_format((float) ($summary['error_rate'] ?? 0), 2, ',', '.') . '%')
                ->description(number_format((int) ($summary['error_events'] ?? 0), 0, ',', '.') . ' eventos acima do limiar')
                ->icon(Heroicon::OutlinedExclamationTriangle),
            Stat::make('Taxa de suspeita', number_format((float) ($summary['suspicious_rate'] ?? 0), 2, ',', '.') . '%')
                ->description(number_format((int) ($summary['suspicious_events'] ?? 0), 0, ',', '.') . ' eventos suspeitos')
                ->icon(Heroicon::OutlinedShieldExclamation),
            Stat::make('Usuarios sensiveis', number_format((int) ($summary['unique_suspicious_users'] ?? 0), 0, ',', '.'))
                ->description('Usuarios distintos vinculados a eventos suspeitos')
                ->icon(Heroicon::OutlinedUser),
            Stat::make('IPs sensiveis', number_format((int) ($summary['unique_suspicious_ips'] ?? 0), 0, ',', '.'))
                ->description('IPs distintos com comportamento suspeito')
                ->icon(Heroicon::OutlinedGlobeAlt),
        ];
    }
}
