<?php

namespace App\Filament\Resources\SecurityAlertsResource\Pages;

use App\Filament\Resources\SecurityAlertsResource;
use Filament\Resources\Pages\ListRecords;

class ListSecurityAlerts extends ListRecords
{
    protected static string $resource = SecurityAlertsResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
