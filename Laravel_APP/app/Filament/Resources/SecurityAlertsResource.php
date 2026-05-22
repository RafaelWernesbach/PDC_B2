<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SecurityAlertsResource\Pages\ListSecurityAlerts;
use App\Filament\Resources\SecurityAlertsResource\Pages\ViewSecurityAlert;
use App\Models\SecurityAlert;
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

class SecurityAlertsResource extends Resource
{
    protected static ?string $model = SecurityAlert::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $recordTitleAttribute = 'alert_type';

    public static function getNavigationGroup(): ?string
    {
        return 'Seguranca';
    }

    public static function getNavigationLabel(): string
    {
        return 'Alertas';
    }

    public static function getModelLabel(): string
    {
        return 'alerta';
    }

    public static function getPluralModelLabel(): string
    {
        return 'alertas';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('10s')
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Criado em')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('alert_type')
                    ->label('Alerta')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'BRUTE_FORCE' => 'danger',
                        'FLOOD_DETECTED' => 'warning',
                        'ACCESS_DENIED' => 'info',
                        default => 'gray',
                    })
                    ->searchable()
                    ->sortable(),
                TextColumn::make('severity')
                    ->label('Severidade')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'high' => 'danger',
                        'medium' => 'warning',
                        'low' => 'info',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('user.email')
                    ->label('Usuario')
                    ->placeholder('Visitante')
                    ->searchable(),
                TextColumn::make('ip')
                    ->label('IP')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('message')
                    ->label('Mensagem')
                    ->limit(72)
                    ->wrap()
                    ->searchable(),
            ])
            ->filters([
                SelectFilter::make('alert_type')
                    ->label('Tipo de alerta')
                    ->options(fn (): array => SecurityAlert::query()
                        ->select('alert_type')
                        ->distinct()
                        ->orderBy('alert_type')
                        ->pluck('alert_type', 'alert_type')
                        ->all()),
                SelectFilter::make('severity')
                    ->label('Severidade')
                    ->options([
                        'high' => 'high',
                        'medium' => 'medium',
                        'low' => 'low',
                    ]),
            ])
            ->searchPlaceholder('Buscar por alerta, usuario, IP ou mensagem')
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Resumo do alerta')
                    ->columns(2)
                    ->components([
                        TextEntry::make('id')
                            ->label('ID'),
                        TextEntry::make('alert_type')
                            ->label('Alerta')
                            ->badge(),
                        TextEntry::make('severity')
                            ->label('Severidade')
                            ->badge(),
                        TextEntry::make('created_at')
                            ->label('Criado em')
                            ->dateTime('d/m/Y H:i:s'),
                    ]),
                Section::make('Origem')
                    ->columns(2)
                    ->components([
                        TextEntry::make('user.email')
                            ->label('Usuario')
                            ->placeholder('Visitante'),
                        TextEntry::make('ip')
                            ->label('IP')
                            ->placeholder('-'),
                        TextEntry::make('message')
                            ->label('Mensagem')
                            ->columnSpanFull(),
                    ]),
                // Section::make('Metadata')
                //     ->components([
                //         KeyValueEntry::make('metadata')
                //             ->label(f)
                //             ->placeholder('Sem metadata'),
                //     ])
                    // ->columnSpanFull(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSecurityAlerts::route('/'),
            'view' => ViewSecurityAlert::route('/{record}'),
        ];
    }
}
