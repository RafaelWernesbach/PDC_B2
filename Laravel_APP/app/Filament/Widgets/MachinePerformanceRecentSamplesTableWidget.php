<?php

namespace App\Filament\Widgets;

use App\Models\SystemPerformanceMetric;
use App\Services\SystemPerformanceMonitoringService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class MachinePerformanceRecentSamplesTableWidget extends TableWidget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected ?string $pollingInterval = '2s';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Ultimas Amostras')
            ->description('Historico curto para conferir variacao de CPU, memoria, disco, rede e frescor do coletor.')
            ->query(fn (): Builder => app(SystemPerformanceMonitoringService::class)->getRecentSamplesQuery())
            ->defaultSort('collected_at', 'desc')
            ->poll('2s')
            ->recordUrl(null)
            ->columns([
                TextColumn::make('collected_at')
                    ->label('Coletado em')
                    ->dateTime('d/m/Y H:i:s')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('host_name')
                    ->label('Host')
                    ->badge()
                    ->color('gray')
                    ->searchable(),
                TextColumn::make('cpu_usage_percent')
                    ->label('CPU')
                    ->formatStateUsing(fn (mixed $state): string => number_format((float) $state, 2, ',', '.') . '%')
                    ->badge()
                    ->color(fn (SystemPerformanceMetric $record): string => match (true) {
                        (float) $record->cpu_usage_percent >= 85 => 'danger',
                        (float) $record->cpu_usage_percent >= 65 => 'warning',
                        default => 'success',
                    })
                    ->sortable(),
                TextColumn::make('memory_usage_percent')
                    ->label('RAM')
                    ->formatStateUsing(fn (mixed $state): string => number_format((float) $state, 2, ',', '.') . '%')
                    ->badge()
                    ->color(fn (SystemPerformanceMetric $record): string => match (true) {
                        (float) $record->memory_usage_percent >= 85 => 'danger',
                        (float) $record->memory_usage_percent >= 70 => 'warning',
                        default => 'success',
                    })
                    ->sortable(),
                TextColumn::make('disk_usage_percent')
                    ->label('Disco')
                    ->formatStateUsing(fn (mixed $state): string => number_format((float) $state, 2, ',', '.') . '%')
                    ->badge()
                    ->color(fn (SystemPerformanceMetric $record): string => match (true) {
                        (float) $record->disk_usage_percent >= 90 => 'danger',
                        (float) $record->disk_usage_percent >= 75 => 'warning',
                        default => 'success',
                    })
                    ->sortable(),
                TextColumn::make('network_received_bytes_per_sec')
                    ->label('Rede RX')
                    ->formatStateUsing(fn (mixed $state): string => app(SystemPerformanceMonitoringService::class)->formatThroughput($state))
                    ->toggleable(),
                TextColumn::make('network_sent_bytes_per_sec')
                    ->label('Rede TX')
                    ->formatStateUsing(fn (mixed $state): string => app(SystemPerformanceMonitoringService::class)->formatThroughput($state))
                    ->toggleable(),
                TextColumn::make('disk_read_bytes_per_sec')
                    ->label('Disco leitura')
                    ->formatStateUsing(fn (mixed $state): string => app(SystemPerformanceMonitoringService::class)->formatThroughput($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('disk_write_bytes_per_sec')
                    ->label('Disco gravacao')
                    ->formatStateUsing(fn (mixed $state): string => app(SystemPerformanceMonitoringService::class)->formatThroughput($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('process_count')
                    ->label('Processos')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('load_avg_1m')
                    ->label('Load 1m')
                    ->formatStateUsing(fn (mixed $state): string => $state === null ? '-' : number_format((float) $state, 2, ',', '.'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->emptyStateHeading('Nenhuma amostra de desempenho ainda')
            ->emptyStateDescription('Execute o coletor Python da maquina para popular este dashboard.')
            ->paginated([5, 10, 25]);
    }
}
