<?php

namespace App\Filament\Widgets;

use App\Services\SystemPerformanceMonitoringService;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MachinePerformanceOverviewStatsWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected ?string $pollingInterval = '2s';

    protected ?string $heading = 'Panorama da Maquina';

    protected ?string $description = 'Cards em polling de 2 segundos para acompanhar saude, uso e throughput do host atual.';

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $overview = app(SystemPerformanceMonitoringService::class)->getOverview();

        return [
            Stat::make('CPU atual', $overview['cpu_label'])
                ->description($overview['cpu_details'])
                ->descriptionIcon(Heroicon::OutlinedCpuChip, IconPosition::Before)
                ->color($overview['cpu_usage_percent'] >= 85 ? 'danger' : ($overview['cpu_usage_percent'] >= 65 ? 'warning' : 'success'))
                ->chart($overview['cpu_chart']),
            Stat::make('Memoria', $overview['memory_label'])
                ->description($overview['memory_details'])
                ->descriptionIcon(Heroicon::OutlinedCircleStack, IconPosition::Before)
                ->color($overview['memory_usage_percent'] >= 85 ? 'danger' : ($overview['memory_usage_percent'] >= 70 ? 'warning' : 'success'))
                ->chart($overview['memory_chart']),
            Stat::make('Disco raiz', $overview['disk_label'])
                ->description($overview['disk_details'])
                ->descriptionIcon(Heroicon::OutlinedArchiveBox, IconPosition::Before)
                ->color($overview['disk_usage_percent'] >= 90 ? 'danger' : ($overview['disk_usage_percent'] >= 75 ? 'warning' : 'success'))
                ->chart($overview['disk_chart']),
            Stat::make('Rede atual', $overview['network_label'])
                ->description($overview['network_details'])
                ->descriptionIcon(Heroicon::OutlinedArrowsRightLeft, IconPosition::Before)
                ->color('info')
                ->chart($overview['network_chart']),
            Stat::make('Coletor', $overview['collector_status'])
                ->description($overview['collector_details'])
                ->descriptionIcon(Heroicon::OutlinedSignal, IconPosition::Before)
                ->color($overview['collector_status'] === 'Online' ? 'success' : 'warning')
                ->chart($overview['collector_chart']),
        ];
    }
}
