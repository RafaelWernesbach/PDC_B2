<?php
namespace App\Jobs;

use App\Services\SecurityAnalyticsPySparkRunner;
use Illuminate\Bus\Queueable;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunSecurityAnalyticsPySpark implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public array $filters;

    public function __construct(array $filters)
    {
        $this->filters = $filters;
    }

    public function notifySuccess(int $userId): void
{
    $user = User::find($userId);
    
    if (! $user) {
        return;
    }

    Notification::make()
        ->title('Análise de Segurança Concluída')
        ->body('O job PySpark de análise de segurança foi concluído com sucesso.')
        ->success()
        ->sendToDatabase($user);
}

public function notifyFailure(int $userId, \Throwable $exception): void
{
    $user = User::find($userId);
    
    if (! $user) {
        return;
    }

    Notification::make()
        ->title('Falha na Análise de Segurança')
        ->body($exception->getMessage())
        ->danger()
        ->sendToDatabase($user);
}



     public function handle(SecurityAnalyticsPySparkRunner $runner): void
    {
        try {
            $runner->run($this->filters);
            self::notifySuccess(1);
        } catch (\Throwable $exception) {
            self::notifyFailure(1, $exception);
            throw $exception;
        }
    }
}