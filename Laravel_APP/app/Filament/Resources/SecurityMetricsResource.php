<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SecurityMetricsResource\Pages\ListSecurityMetrics;
use App\Filament\Resources\SecurityMetricsResource\Pages\ViewSecurityMetric;
use App\Models\SecurityMetric;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SecurityMetricsResource extends Resource
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $model = SecurityMetric::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static ?string $recordTitleAttribute = 'metric_key';

    public static function getNavigationGroup(): ?string
    {
        return 'Seguranca';
    }

    public static function getNavigationLabel(): string
    {
        return 'Metricas';
    }

    public static function getModelLabel(): string
    {
        return 'metrica';
    }

    public static function getPluralModelLabel(): string
    {
        return 'metricas';
    }

    public static function getNavigationSort(): ?int
    {
        return 3;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('period_end', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('metric_type')
                    ->label('Tipo')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('metric_key')
                    ->label('Chave')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('metric_value')
                    ->label('Valor')
                    ->numeric(decimalPlaces: 4)
                    ->sortable(),
                TextColumn::make('period_start')
                    ->label('Periodo inicial')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('period_end')
                    ->label('Periodo final')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Gerado em')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('metric_type')
                    ->label('Tipo de metrica')
                    ->options(fn (): array => SecurityMetric::query()
                        ->select('metric_type')
                        ->distinct()
                        ->orderBy('metric_type')
                        ->pluck('metric_type', 'metric_type')
                        ->all()),
                SelectFilter::make('metric_key')
                    ->label('Chave')
                    ->options(fn (): array => SecurityMetric::query()
                        ->select('metric_key')
                        ->distinct()
                        ->orderBy('metric_key')
                        ->pluck('metric_key', 'metric_key')
                        ->all()),
            ])
            ->searchPlaceholder('Buscar por tipo ou chave')
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Resumo da metrica')
                    ->columns(2)
                    ->components([
                        TextEntry::make('id')
                            ->label('ID'),
                        TextEntry::make('metric_type')
                            ->label('Tipo')
                            ->badge(),
                        TextEntry::make('metric_key')
                            ->label('Chave'),
                        TextEntry::make('metric_value')
                            ->label('Valor'),
                        TextEntry::make('period_start')
                            ->label('Periodo inicial')
                            ->dateTime('d/m/Y H:i:s'),
                        TextEntry::make('period_end')
                            ->label('Periodo final')
                            ->dateTime('d/m/Y H:i:s'),
                        TextEntry::make('created_at')
                            ->label('Gerado em')
                            ->dateTime('d/m/Y H:i:s'),
                    ]),
                Section::make('Metadata')
                    ->components([
                        KeyValueEntry::make('metadata')
                            ->label('Payload')
                            ->placeholder('Sem metadata'),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSecurityMetrics::route('/'),
            'view' => ViewSecurityMetric::route('/{record}'),
        ];
    }
}
