<?php

namespace App\Filament\Widgets;

use App\Services\SecurityMonitoringService;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SecurityOverviewStatsWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected ?string $pollingInterval = '10s';

    protected ?string $heading = 'Panorama Operacional';

    protected ?string $description = 'Indicadores instantaneos do pipeline de eventos e alertas.';

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $overview = app(SecurityMonitoringService::class)->getOverview();

        return [
            Stat::make('Eventos nas ultimas 24h', $this->formatCount($overview['events_24h']))
                ->description('Fluxo total recente do sistema')
                ->descriptionIcon(Heroicon::OutlinedChartBar, IconPosition::Before)
                ->color('primary')
                ->chart($overview['events_trend']),
            Stat::make('Fila pendente', $this->formatCount($overview['pending_events']))
                ->description('Aguardando o processor realtime')
                ->descriptionIcon(Heroicon::OutlinedClock, IconPosition::Before)
                ->color($overview['pending_events'] > 0 ? 'warning' : 'success')
                ->chart($overview['events_trend']),
            Stat::make('Alertas nas ultimas 24h', $this->formatCount($overview['alerts_24h']))
                ->description("{$this->formatCount($overview['high_alerts_24h'])} de alta severidade")
                ->descriptionIcon(Heroicon::OutlinedBellAlert, IconPosition::Before)
                ->color($overview['high_alerts_24h'] > 0 ? 'danger' : 'success')
                ->chart($overview['alerts_trend']),
            Stat::make('Falhas de login nas ultimas 24h', $this->formatCount($overview['failed_logins_24h']))
                ->description("{$this->formatCount($overview['unique_ips_24h'])} IPs unicos observados")
                ->descriptionIcon(Heroicon::OutlinedLockClosed, IconPosition::Before)
                ->color('warning')
                ->chart($overview['failed_logins_trend']),
        ];
    }

    protected function formatCount(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }
}
