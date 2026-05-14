<?php

namespace App\Services;

use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class SecurityEventLogger
{
    /**
     * Persist a security event for downstream processing.
     *
     * @param  array<string, mixed>  $context
     */
    public function log(string $eventType, array $context = []): SecurityEvent
    {
        $request = $context['request'] ?? $this->resolveRequest();
        $user = $context['user'] ?? $request?->user();
        $metadata = $this->buildMetadata($request, $context);

        return SecurityEvent::create([
            'event_type' => $eventType,
            'user_id' => $this->resolveUserId($user),
            'ip' => $context['ip'] ?? $request?->ip(),
            'endpoint' => $context['endpoint'] ?? $request?->path(),
            'method' => $context['method'] ?? $request?->method(),
            'status_code' => $context['status_code'] ?? null,
            'user_agent' => $context['user_agent'] ?? $request?->userAgent(),
            'metadata' => $metadata,
            'status' => $context['status'] ?? SecurityEvent::STATUS_PENDING,
            'created_at' => $context['created_at'] ?? now(),
            'processed_at' => $context['processed_at'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function buildMetadata(?Request $request, array $context): array
    {
        $contextMetadata = Arr::wrap($context['metadata'] ?? []);

        $requestMetadata = $request instanceof Request
            ? array_filter([
                'route_name' => $request->route()?->getName(),
                'route_uri' => $request->route()?->uri(),
                'query' => $request->query(),
            ], fn (mixed $value): bool => $value !== null && $value !== [])
            : [];

        $extraContext = Arr::except($context, [
            'request',
            'user',
            'ip',
            'endpoint',
            'method',
            'status_code',
            'user_agent',
            'status',
            'processed_at',
            'metadata',
        ]);

        return array_merge($requestMetadata, $contextMetadata, $extraContext);
    }

    protected function resolveRequest(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = request();

        return $request instanceof Request ? $request : null;
    }

    protected function resolveUserId(mixed $user): ?int
    {
        return $user instanceof User ? $user->getKey() : null;
    }
}
