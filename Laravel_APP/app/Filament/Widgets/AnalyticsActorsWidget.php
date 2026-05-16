<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class AnalyticsActorsWidget extends Widget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-actors-widget';

    public ?array $analysisSnapshot = null;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'topUsers' => $this->analysisSnapshot['tables']['top_users'] ?? [],
            'topIps' => $this->analysisSnapshot['tables']['top_ips'] ?? [],
        ];
    }
}
