<?php

namespace App\Filament\Resources\SecurityMetricsResource\Pages;

use App\Filament\Resources\SecurityMetricsResource;
use Filament\Resources\Pages\ViewRecord;

class ViewSecurityMetric extends ViewRecord
{
    protected static string $resource = SecurityMetricsResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
