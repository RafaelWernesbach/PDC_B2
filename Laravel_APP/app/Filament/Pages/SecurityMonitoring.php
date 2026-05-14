<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AlertSeverityChartWidget;
use App\Filament\Widgets\RecentSuspiciousActivityTableWidget;
use App\Filament\Widgets\SecurityEventsTimelineChartWidget;
use App\Filament\Widgets\SecurityOverviewStatsWidget;
use App\Models\SecurityEvent;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class SecurityMonitoring extends Dashboard
{
    protected static string $routePath = 'security-monitoring';

    public static function getNavigationGroup(): ?string
    {
        return 'Seguranca';
    }

    public static function getNavigationIcon(): string | BackedEnum | Htmlable | null
    {
        return Heroicon::OutlinedShieldExclamation;
    }

    public static function getNavigationLabel(): string
    {
        return 'Monitoramento';
    }

    public static function getNavigationSort(): ?int
    {
        return -1;
    }

    public static function getNavigationBadgeTooltip(): string | Htmlable | null
    {
        return 'Eventos pendentes para o processor realtime.';
    }

    public function getTitle(): string | Htmlable
    {
        return 'Monitoramento de Seguranca';
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = SecurityEvent::query()
            ->where('status', SecurityEvent::STATUS_PENDING)
            ->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string | array | null
    {
        return SecurityEvent::query()
            ->where('status', SecurityEvent::STATUS_PENDING)
            ->exists()
            ? 'warning'
            : 'gray';
    }

    /**
     * @return array<class-string>
     */
    public function getWidgets(): array
    {
        return [
            SecurityOverviewStatsWidget::class,
            SecurityEventsTimelineChartWidget::class,
            AlertSeverityChartWidget::class,
            RecentSuspiciousActivityTableWidget::class,
        ];
    }

    /**
     * @return int | array<string, ?int>
     */
    public function getColumns(): int | array
    {
        return [
            'md' => 2,
            'xl' => 2,
        ];
    }
}
