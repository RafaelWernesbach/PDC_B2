<?php

namespace App\Http\Middleware;

use App\Services\SecurityEventLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class SecurityEventMiddleware
{
    public function __construct(
        protected SecurityEventLogger $logger,
    ) {
    }

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        try {
            $response = $next($request);

            $this->logger->log($this->resolveEventType($request, $response->getStatusCode()), [
                'request' => $request,
                'status_code' => $response->getStatusCode(),
                'metadata' => [
                    'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    'is_authenticated' => $request->user() !== null,
                ],
            ]);

            return $response;
        } catch (Throwable $exception) {
            $statusCode = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            $this->logger->log($this->resolveEventType($request, $statusCode), [
                'request' => $request,
                'status_code' => $statusCode,
                'metadata' => [
                    'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                    'exception' => class_basename($exception),
                    'message' => $exception->getMessage(),
                    'is_authenticated' => $request->user() !== null,
                ],
            ]);

            throw $exception;
        }
    }

    protected function resolveEventType(Request $request, int $statusCode): string
    {
        return match (true) {
            $statusCode === 429 => 'RATE_LIMIT',
            $statusCode === 403 => 'ACCESS_DENIED',
            $request->is('admin') || $request->is('admin/*') => 'ADMIN_ACCESS',
            default => 'REQUEST',
        };
    }
}
