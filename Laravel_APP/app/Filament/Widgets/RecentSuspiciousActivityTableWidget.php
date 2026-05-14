<?php

namespace App\Filament\Widgets;

use App\Models\SecurityEvent;
use App\Services\SecurityMonitoringService;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class RecentSuspiciousActivityTableWidget extends TableWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected ?string $pollingInterval = '10s';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Atividades Suspeitas Recentes')
            ->description('Eventos mais sensiveis para investigacao rapida no painel admin.')
            ->query(fn (): Builder => app(SecurityMonitoringService::class)->getRecentSuspiciousActivityQuery())
            ->defaultSort('created_at', 'desc')
            ->poll('10s')
            ->recordUrl(null)
            ->columns([
                TextColumn::make('created_at')
                    ->label('Momento')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('event_type')
                    ->label('Evento')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'LOGIN_FAILED', 'RATE_LIMIT' => 'warning',
                        'ACCESS_DENIED' => 'danger',
                        'ADMIN_ACCESS' => 'info',
                        'PASSWORD_RESET' => 'success',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Usuario')
                    ->placeholder('Visitante')
                    ->searchable(),
                TextColumn::make('ip')
                    ->label('IP')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('endpoint')
                    ->label('Endpoint')
                    ->placeholder('-')
                    ->limit(40)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('status_code')
                    ->label('HTTP')
                    ->badge()
                    ->color(fn (?int $state): string => match (true) {
                        $state === null => 'gray',
                        $state >= 500 => 'danger',
                        $state >= 400 => 'warning',
                        default => 'success',
                    })
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Pipeline')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        SecurityEvent::STATUS_PENDING => 'warning',
                        SecurityEvent::STATUS_PROCESSING => 'info',
                        SecurityEvent::STATUS_PROCESSED => 'success',
                        SecurityEvent::STATUS_FAILED => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('event_type')
                    ->label('Tipo de evento')
                    ->options(array_combine(
                        app(SecurityMonitoringService::class)->suspiciousEventTypes(),
                        app(SecurityMonitoringService::class)->suspiciousEventTypes(),
                    )),
                Filter::make('pending_only')
                    ->label('Somente pendentes')
                    ->query(fn (Builder $query): Builder => $query->where('status', SecurityEvent::STATUS_PENDING)),
            ])
            ->searchPlaceholder('Buscar por usuario, IP ou endpoint')
            ->emptyStateHeading('Nenhuma atividade suspeita recente')
            ->emptyStateDescription('Assim que o Laravel comecar a gerar eventos relevantes, eles aparecerao aqui.')
            ->paginated([5, 10, 25]);
    }
}
