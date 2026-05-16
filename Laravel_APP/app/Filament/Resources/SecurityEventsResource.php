<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SecurityEventsResource\Pages\ListSecurityEvents;
use App\Filament\Resources\SecurityEventsResource\Pages\ViewSecurityEvent;
use App\Models\SecurityEvent;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SecurityEventsResource extends Resource
{
    protected static ?string $model = SecurityEvent::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $recordTitleAttribute = 'event_type';

    public static function getNavigationGroup(): ?string
    {
        return 'Seguranca';
    }

    public static function getNavigationLabel(): string
    {
        return 'Eventos';
    }

    public static function getModelLabel(): string
    {
        return 'evento';
    }

    public static function getPluralModelLabel(): string
    {
        return 'eventos';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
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
                    ->searchable()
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
                TextColumn::make('user.email')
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
                    ->limit(48)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('method')
                    ->label('Metodo')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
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
                TextColumn::make('processed_at')
                    ->label('Processado em')
                    ->dateTime('d/m/Y H:i:s')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event_type')
                    ->label('Tipo de evento')
                    ->options(fn (): array => SecurityEvent::query()
                        ->select('event_type')
                        ->distinct()
                        ->orderBy('event_type')
                        ->pluck('event_type', 'event_type')
                        ->all()),
                SelectFilter::make('status')
                    ->label('Status do pipeline')
                    ->options([
                        SecurityEvent::STATUS_PENDING => 'pending',
                        SecurityEvent::STATUS_PROCESSING => 'processing',
                        SecurityEvent::STATUS_PROCESSED => 'processed',
                        SecurityEvent::STATUS_FAILED => 'failed',
                    ]),
                Filter::make('only_suspicious')
                    ->label('Somente suspeitos')
                    ->query(fn (Builder $query): Builder => $query->whereIn('event_type', [
                        'ACCESS_DENIED',
                        'ADMIN_ACCESS',
                        'LOGIN_FAILED',
                        'RATE_LIMIT',
                    ])),
            ])
            ->searchPlaceholder('Buscar por evento, usuario, IP ou endpoint')
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Resumo do evento')
                    ->columns(2)
                    ->components([
                        TextEntry::make('id')
                            ->label('ID'),
                        TextEntry::make('event_type')
                            ->label('Evento')
                            ->badge(),
                        TextEntry::make('status')
                            ->label('Status do pipeline')
                            ->badge(),
                        TextEntry::make('status_code')
                            ->label('HTTP')
                            ->placeholder('-'),
                        TextEntry::make('created_at')
                            ->label('Criado em')
                            ->dateTime('d/m/Y H:i:s'),
                        TextEntry::make('processed_at')
                            ->label('Processado em')
                            ->dateTime('d/m/Y H:i:s')
                            ->placeholder('-'),
                    ]),
                Section::make('Contexto da requisicao')
                    ->columns(2)
                    ->components([
                        TextEntry::make('user.email')
                            ->label('Usuario')
                            ->placeholder('Visitante'),
                        TextEntry::make('ip')
                            ->label('IP')
                            ->placeholder('-'),
                        TextEntry::make('endpoint')
                            ->label('Endpoint')
                            ->placeholder('-')
                            ->columnSpanFull(),
                        TextEntry::make('method')
                            ->label('Metodo')
                            ->placeholder('-'),
                        TextEntry::make('user_agent')
                            ->label('User agent')
                            ->placeholder('-')
                            ->columnSpanFull(),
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
            'index' => ListSecurityEvents::route('/'),
            'view' => ViewSecurityEvent::route('/{record}'),
        ];
    }
}
