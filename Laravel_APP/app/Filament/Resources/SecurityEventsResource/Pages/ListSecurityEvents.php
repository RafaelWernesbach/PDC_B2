<?php

namespace App\Filament\Resources\SecurityEventsResource\Pages;

use App\Filament\Resources\SecurityEventsResource;
use Filament\Resources\Pages\ListRecords;

class ListSecurityEvents extends ListRecords
{
    protected static string $resource = SecurityEventsResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
