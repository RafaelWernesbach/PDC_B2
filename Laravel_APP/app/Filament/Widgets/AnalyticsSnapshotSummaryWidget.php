<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class AnalyticsSnapshotSummaryWidget extends Widget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-snapshot-summary-widget';

    public ?array $analysisSnapshot = null;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'snapshot' => $this->analysisSnapshot,
        ];
    }
}
