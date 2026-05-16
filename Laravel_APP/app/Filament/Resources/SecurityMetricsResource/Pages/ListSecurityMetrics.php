<?php

namespace App\Filament\Resources\SecurityMetricsResource\Pages;

use App\Filament\Resources\SecurityMetricsResource;
use Filament\Resources\Pages\ListRecords;

class ListSecurityMetrics extends ListRecords
{
    protected static string $resource = SecurityMetricsResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
