<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class AnalyticsEndpointsTableWidget extends Widget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-endpoints-table-widget';

    public ?array $analysisSnapshot = null;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'rows' => $this->analysisSnapshot['tables']['top_endpoints'] ?? [],
        ];
    }
}
