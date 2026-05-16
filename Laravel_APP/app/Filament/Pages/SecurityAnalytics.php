<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AnalyticsActivityChartWidget;
use App\Filament\Widgets\AnalyticsActorsWidget;
use App\Filament\Widgets\AnalyticsBreakdownChartWidget;
use App\Filament\Widgets\AnalyticsEndpointsChartWidget;
use App\Filament\Widgets\AnalyticsEndpointsTableWidget;
use App\Filament\Widgets\AnalyticsOverviewStatsWidget;
use App\Filament\Widgets\AnalyticsSnapshotSummaryWidget;
use App\Models\SecurityMetric;
use App\Services\SecurityAnalyticsPySparkRunner;
use App\Services\SecurityAnalyticsSnapshotService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class SecurityAnalytics extends Dashboard
{
    use HasFiltersForm;

    protected static string $routePath = 'security-analytics';

    public ?array $analysisSnapshot = null;

    public function mount(): void
    {
        $this->loadLatestSnapshot();

        if (! filled($this->filters)) {
            $this->filters = $this->analysisSnapshot['filters']
                ?? app(SecurityAnalyticsSnapshotService::class)->defaultFilters();
        }

        $this->getFiltersForm()->fill($this->filters);
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Seguranca';
    }

    public static function getNavigationIcon(): string | BackedEnum | Htmlable | null
    {
        return Heroicon::OutlinedPresentationChartLine;
    }

    public static function getNavigationLabel(): string
    {
        return 'Metricas';
    }

    public static function getNavigationSort(): ?int
    {
        return 4;
    }

    public function getTitle(): string | Htmlable
    {
        return 'Analise Global de Seguranca';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Snapshot consolidado do intervalo selecionado, recalculado pelo job PySpark e persistido para reuso nas proximas aberturas.';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Configurar analise')
                    ->description('Selecione o intervalo e os parametros que devem reger a montagem do dashboard consolidado.')
                    // ->columns([
                    //     'md' => 2,
                    //     'xl' => 4,
                    // ])
                    ->schema([
                        DateTimePicker::make('start_at')
                            ->label('Inicio')
                            ->seconds(false)
                            ->native(false)
                            ->required(),
                        DateTimePicker::make('end_at')
                            ->label('Fim')
                            ->seconds(false)
                            ->native(false)
                            ->required(),
                        TextInput::make('top_n')
                            ->label('Top itens')
                            ->numeric()
                            ->minValue(3)
                            ->maxValue(10)
                            ->required(),
                        Select::make('error_status_threshold')
                            ->label('Limiar de erro HTTP')
                            ->options([
                                400 => '4xx e 5xx',
                                500 => 'Apenas 5xx',
                            ])
                            ->required(),
                        Select::make('timeline_granularity')
                            ->label('Granularidade da serie')
                            ->options([
                                'auto' => 'Automatica',
                                'hour' => 'Por hora',
                                'day' => 'Por dia',
                            ])
                            ->required(),
                        Actions::make([
                            Action::make('runAnalysis')
                                ->label('Gerar dashboard')
                                ->icon(Heroicon::OutlinedPlay)
                                ->color('primary')
                                ->action('runAnalysis'),
                            Action::make('restoreLastSnapshot')
                                ->label('Usar ultimo snapshot')
                                ->icon(Heroicon::OutlinedArrowPath)
                                ->color('gray')
                                ->action('restoreLastSnapshot'),
                        ])
                            ->columnSpanFull()
                            ->fullWidth(),
                    ]),
            ]);
    }

    public function runAnalysis(): void
    {
        try {
            $snapshot = app(SecurityAnalyticsPySparkRunner::class)
                ->run($this->getFiltersForm()->getState());
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Falha ao gerar dashboard')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        $this->hydrateSnapshot($snapshot);
        $this->filters = $this->analysisSnapshot['filters'];
        $this->getFiltersForm()->fill($this->filters);

        Notification::make()
            ->success()
            ->title('Dashboard atualizado')
            ->body('A analise PySpark foi recalculada e o ultimo snapshot salvo foi substituido.')
            ->send();
    }

    public function restoreLastSnapshot(): void
    {
        $snapshot = app(SecurityAnalyticsSnapshotService::class)->getLatestSnapshot();

        if (! $snapshot) {
            Notification::make()
                ->warning()
                ->title('Nenhum snapshot salvo')
                ->body('Execute a analise ao menos uma vez para persistir um dashboard.')
                ->send();

            return;
        }

        $this->hydrateSnapshot($snapshot);
        $this->filters = $this->analysisSnapshot['filters'];
        $this->getFiltersForm()->fill($this->filters);

        Notification::make()
            ->success()
            ->title('Snapshot restaurado')
            ->body('O dashboard voltou a refletir a ultima analise persistida.')
            ->send();
    }

    /**
     * @return array<class-string>
     */
    public function getWidgets(): array
    {
        return [
            AnalyticsSnapshotSummaryWidget::class,
            AnalyticsOverviewStatsWidget::class,
            AnalyticsActivityChartWidget::class,
            AnalyticsBreakdownChartWidget::class,
            AnalyticsEndpointsChartWidget::class,
            AnalyticsActorsWidget::class,
            AnalyticsEndpointsTableWidget::class,
        ];
    }

    /**
     * @return int | array<string, ?int>
     */
    public function getColumns(): int | array
    {
        return [
            'md' => 2,
            'xl' => 2,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getWidgetData(): array
    {
        return [
            'analysisSnapshot' => $this->analysisSnapshot,
        ];
    }

    protected function loadLatestSnapshot(): void
    {
        $snapshot = app(SecurityAnalyticsSnapshotService::class)->getLatestSnapshot();

        if (! $snapshot) {
            $this->analysisSnapshot = null;

            return;
        }

        $this->hydrateSnapshot($snapshot);
    }

    protected function hydrateSnapshot(SecurityMetric $snapshot): void
    {
        $metadata = $snapshot->metadata ?? [];

        $this->analysisSnapshot = [
            'created_at' => $snapshot->created_at?->format('d/m/Y H:i:s'),
            'period_start' => $snapshot->period_start?->format('d/m/Y H:i:s'),
            'period_end' => $snapshot->period_end?->format('d/m/Y H:i:s'),
            'filters' => $metadata['filters'] ?? [],
            'engine' => $metadata['engine'] ?? [],
            'summary' => $metadata['summary'] ?? [],
            'charts' => $metadata['charts'] ?? [],
            'tables' => $metadata['tables'] ?? [],
            'generated_at' => $metadata['generated_at'] ?? null,
        ];
    }
}
