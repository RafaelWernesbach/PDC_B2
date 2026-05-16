<?php

namespace App\Services;

use App\Models\SecurityMetric;
use Carbon\CarbonInterface;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class SecurityAnalyticsPySparkRunner
{
    public function __construct(
        protected SecurityAnalyticsSnapshotService $snapshots,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function run(array $filters): SecurityMetric
    {
        $normalized = $this->snapshots->normalizeFilters($filters);
        $process = new Process(
            $this->buildCommand($normalized),
            $this->workingDirectory(),
            $this->buildEnvironment(),
            null,
            $this->timeoutSeconds(),
        );

        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException($this->formatFailureMessage($process));
        }

        $snapshot = $this->snapshots->getLatestSnapshot();

        if (! $snapshot) {
            throw new RuntimeException(
                'O job PySpark foi executado, mas nenhum snapshot novo apareceu em security_metrics.'
            );
        }


        return $snapshot;
    }

    /**
     * @param  array{
     *     start_at: CarbonInterface,
     *     end_at: CarbonInterface,
     *     top_n: int,
     *     timeline_granularity: string,
     *     error_status_threshold: int,
     * }  $filters
     * @return array<int, string>
     */
    protected function buildCommand(array $filters): array
    {
        return [
            $this->requiredPath('python_binary', 'Python do venv do processador'),
            $this->requiredPath('script_path', 'script PySpark de analytics'),
            '--db-path',
            $this->requiredPath('db_path', 'banco SQLite compartilhado'),
            '--sqlite-jdbc-jar',
            $this->requiredPath('sqlite_jdbc_jar', 'driver JDBC do SQLite'),
            '--start-at',
            $filters['start_at']->format('Y-m-d H:i:s'),
            '--end-at',
            $filters['end_at']->format('Y-m-d H:i:s'),
            '--top-n',
            (string) $filters['top_n'],
            '--timeline-granularity',
            $filters['timeline_granularity'],
            '--error-status-threshold',
            (string) $filters['error_status_threshold'],
            '--spark-master',
            (string) config('security_analytics.spark_master', 'local[*]'),
            '--spark-app-name',
            'SecurityAnalyticsFilament',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function buildEnvironment(): array
    {
        $pythonBinary = $this->requiredPath('python_binary', 'Python do venv do processador');
        $environment = array_filter([
            'PATH' => $this->readEnvironmentVariable('PATH'),
            'SystemRoot' => $this->readEnvironmentVariable('SystemRoot'),
            'WINDIR' => $this->readEnvironmentVariable('WINDIR'),
            'ComSpec' => $this->readEnvironmentVariable('ComSpec'),
            'PATHEXT' => $this->readEnvironmentVariable('PATHEXT'),
            'TEMP' => $this->readEnvironmentVariable('TEMP'),
            'TMP' => $this->readEnvironmentVariable('TMP'),
            'PYSPARK_PYTHON' => $pythonBinary,
            'PYSPARK_DRIVER_PYTHON' => $pythonBinary,
            'PYTHONIOENCODING' => 'utf-8',
        ], fn (mixed $value): bool => is_string($value) && $value !== '');

        $javaHome = config('security_analytics.java_home');

        if (filled($javaHome)) {
            $environment['JAVA_HOME'] = (string) $javaHome;
        }

        return $environment;
    }

    protected function workingDirectory(): string
    {
        return $this->resolvePath((string) config('security_analytics.working_directory', $this->projectRoot()));
    }

    protected function timeoutSeconds(): float
    {
        return max(30, (int) config('security_analytics.timeout_seconds', 240));
    }

    protected function requiredPath(string $configKey, string $label): string
    {
        $configuredPath = config("security_analytics.{$configKey}");

        if (! is_string($configuredPath) || trim($configuredPath) === '') {
            throw new RuntimeException("A configuracao '{$configKey}' do analytics PySpark nao foi definida.");
        }

        $resolvedPath = $this->resolvePath($configuredPath);

        if (! file_exists($resolvedPath)) {
            throw new RuntimeException("Nao encontrei {$label} em '{$resolvedPath}'.");
        }

        return $resolvedPath;
    }

    protected function resolvePath(string $path): string
    {
        if ($path === '') {
            return $path;
        }

        if (Str::startsWith($path, ['/', '\\']) || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1) {
            return $path;
        }

        return $this->projectRoot() . DIRECTORY_SEPARATOR . $path;
    }

    protected function formatFailureMessage(Process $process): string
    {
        $errorOutput = trim($process->getErrorOutput());
        $standardOutput = trim($process->getOutput());
        $details = $errorOutput !== '' ? $errorOutput : $standardOutput;

        if ($details === '') {
            return 'O job PySpark falhou sem retornar detalhes no processo filho.';
        }

        return 'Falha ao executar o job PySpark: ' . Str::limit(preg_replace('/\s+/', ' ', $details) ?? $details, 500);
    }

    protected function readEnvironmentVariable(string $name): ?string
    {
        $value = getenv($name);

        return is_string($value) ? $value : null;
    }

    protected function projectRoot(): string
    {
        return dirname(base_path());
    }
}
