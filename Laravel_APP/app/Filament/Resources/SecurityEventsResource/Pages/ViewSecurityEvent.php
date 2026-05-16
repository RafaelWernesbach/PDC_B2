<?php

namespace App\Filament\Resources\SecurityEventsResource\Pages;

use App\Filament\Resources\SecurityEventsResource;
use Filament\Resources\Pages\ViewRecord;

class ViewSecurityEvent extends ViewRecord
{
    protected static string $resource = SecurityEventsResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
