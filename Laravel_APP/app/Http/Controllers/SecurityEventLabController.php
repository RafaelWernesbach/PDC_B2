<?php

namespace App\Http\Controllers;

use App\Models\SecurityEvent;
use App\Services\SecurityEventLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

class SecurityEventLabController extends Controller
{
    /**
     * @var array<string, array<string, string>>
     */
    protected const EVENT_GROUPS = [
        'Autenticacao' => [
            'LOGIN_SUCCESS' => 'Simula autenticacao bem-sucedida.',
            'LOGIN_FAILED' => 'Simula falha de login.',
            'LOGOUT' => 'Simula encerramento de sessao.',
            'PASSWORD_RESET' => 'Simula redefinicao de senha.',
        ],
        'HTTP e Acesso' => [
            'REQUEST' => 'Evento generico de requisicao.',
            'ACCESS_DENIED' => 'Acesso negado a uma rota protegida.',
            'RATE_LIMIT' => 'Cliente bloqueado por limite de taxa.',
            'ADMIN_ACCESS' => 'Acesso a area administrativa.',
        ],
        'Suspeitos' => [
            'BRUTE_FORCE' => 'Evento suspeito de forca bruta.',
            'FLOOD_DETECTED' => 'Volume anormal de requisicoes.',
            'SCANNER_DETECTED' => 'Varredura automatizada detectada.',
            'ANOMALOUS_BEHAVIOR' => 'Comportamento fora do padrao.',
        ],
    ];

    /**
     * @var array<string, string>
     */
    protected const HTTP_METHODS = [
        'GET' => 'GET',
        'POST' => 'POST',
        'PUT' => 'PUT',
        'PATCH' => 'PATCH',
        'DELETE' => 'DELETE',
        'OPTIONS' => 'OPTIONS',
    ];

    /**
     * @var array<int, string>
     */
    protected const STATUS_CODE_OPTIONS = [
        200 => '200 OK',
        201 => '201 Created',
        204 => '204 No Content',
        400 => '400 Bad Request',
        401 => '401 Unauthorized',
        403 => '403 Forbidden',
        404 => '404 Not Found',
        409 => '409 Conflict',
        429 => '429 Too Many Requests',
        500 => '500 Internal Server Error',
        502 => '502 Bad Gateway',
        503 => '503 Service Unavailable',
    ];

    /**
     * Display the external event lab.
     */
    public function index(Request $request): View
    {
        return view('security-event-lab', [
            'eventGroups' => self::EVENT_GROUPS,
            'scenarioButtons' => $this->scenarioButtons(),
            'eventOptions' => $this->eventOptions(),
            'httpMethodOptions' => self::HTTP_METHODS,
            'statusCodeOptions' => self::STATUS_CODE_OPTIONS,
            'recentEvents' => SecurityEvent::query()
                ->with('user')
                ->latest('id')
                ->limit(12)
                ->get(),
            'processorIsReachable' => Route::has('filament.admin.pages.security-monitoring'),
            'request' => $request,
        ]);
    }

    /**
     * Trigger a single event from the lab.
     */
    public function trigger(Request $request, string $eventType, SecurityEventLogger $logger): RedirectResponse
    {
        abort_unless($this->isAllowedEvent($eventType), 404);

        $payload = $this->validateManualTriggerPayload($request, $eventType);

        $this->dispatchManualTrigger($request, $logger, $payload, [
            'label' => $this->labelFor($eventType),
            'trigger_variant' => 'single_event_button',
        ]);

        $quantityLabel = $payload['quantity'] > 1 ? " ({$payload['quantity']}x)" : '';

        return back()->with('status', "Evento {$eventType}{$quantityLabel} disparado com sucesso.");
    }

    /**
     * Trigger a custom HTTP burst from the lab.
     */
    public function customTrigger(Request $request, SecurityEventLogger $logger): RedirectResponse
    {
        $payload = $this->validateManualTriggerPayload($request);

        $this->dispatchManualTrigger($request, $logger, $payload, [
            'label' => $this->labelFor($payload['event_type']),
            'trigger_variant' => 'custom_http_builder',
        ]);

        return back()->with(
            'status',
            "Burst HTTP gerado: {$payload['quantity']} request(s) {$payload['method']} com status {$payload['status_code']}."
        );
    }

    /**
     * Trigger a composed scenario to exercise the realtime processor.
     */
    public function scenario(Request $request, string $scenario, SecurityEventLogger $logger): RedirectResponse
    {
        $supportedScenarios = collect($this->scenarioButtons())->pluck('description', 'slug');
        abort_unless($supportedScenarios->has($scenario), 404);

        match ($scenario) {
            'brute-force-burst' => $this->simulateRepeatedEvent($request, $logger, 'LOGIN_FAILED', 5),
            'flood-burst' => $this->simulateRepeatedEvent($request, $logger, 'RATE_LIMIT', 6),
            'scanner-sweep' => $this->simulateRepeatedEvent($request, $logger, 'SCANNER_DETECTED', 4),
            default => null,
        };

        return back()->with('status', "Cenario {$scenario} executado.");
    }

    /**
     * @return array<int, array<string, string>>
     */
    protected function scenarioButtons(): array
    {
        return [
            [
                'slug' => 'brute-force-burst',
                'title' => 'Rajada de brute force',
                'description' => 'Dispara 5 LOGIN_FAILED seguidos do mesmo IP para o processor detectar a janela.',
            ],
            [
                'slug' => 'flood-burst',
                'title' => 'Rajada de flood',
                'description' => 'Dispara RATE_LIMIT em sequencia para popular os alertas de volume.',
            ],
            [
                'slug' => 'scanner-sweep',
                'title' => 'Varredura automatizada',
                'description' => 'Gera varios SCANNER_DETECTED para enriquecer a tabela de suspeitas.',
            ],
        ];
    }

    protected function isAllowedEvent(string $eventType): bool
    {
        return collect(self::EVENT_GROUPS)
            ->flatMap(fn (array $events): array => array_keys($events))
            ->contains($eventType);
    }

    protected function labelFor(string $eventType): string
    {
        /** @var Collection<int, array<string, string>> $groups */
        $groups = collect(self::EVENT_GROUPS);

        return (string) $groups
            ->map(fn (array $events): ?string => $events[$eventType] ?? null)
            ->first(fn (?string $description): bool => $description !== null);
    }

    protected function statusCodeFor(string $eventType): int
    {
        return match ($eventType) {
            'LOGIN_FAILED' => 401,
            'ACCESS_DENIED' => 403,
            'RATE_LIMIT', 'FLOOD_DETECTED' => 429,
            default => 200,
        };
    }

    protected function simulateRepeatedEvent(
        Request $request,
        SecurityEventLogger $logger,
        string $eventType,
        int $times,
    ): void {
        for ($iteration = 1; $iteration <= $times; $iteration++) {
            $logger->log($eventType, [
                'request' => $request,
                'status_code' => $this->statusCodeFor($eventType),
                'endpoint' => $this->defaultEndpointFor($eventType),
                'method' => $this->defaultMethodFor($eventType),
                'metadata' => [
                    'source' => 'security_event_lab',
                    'scenario_iteration' => $iteration,
                    'scenario_total' => $times,
                ],
            ]);
        }
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    protected function eventOptions(): array
    {
        $options = [];

        foreach (self::EVENT_GROUPS as $group => $events) {
            foreach ($events as $eventType => $description) {
                $options[] = [
                    'value' => $eventType,
                    'label' => "{$eventType} - {$group}",
                ];
            }
        }

        return $options;
    }

    /**
     * @return array{event_type: string, method: string, status_code: int, endpoint: string, quantity: int}
     */
    protected function validateManualTriggerPayload(Request $request, ?string $forcedEventType = null): array
    {
        $validated = $request->validate([
            'event_type' => [
                $forcedEventType === null ? 'required' : 'nullable',
                'string',
                Rule::in($this->allowedEventTypes()),
            ],
            'method' => ['nullable', 'string', Rule::in(array_keys(self::HTTP_METHODS))],
            'status_code' => ['nullable', 'integer', 'between:100,599'],
            'endpoint' => ['nullable', 'string', 'max:255'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $eventType = $forcedEventType ?? (string) $validated['event_type'];

        return [
            'event_type' => $eventType,
            'method' => strtoupper((string) ($validated['method'] ?? $this->defaultMethodFor($eventType))),
            'status_code' => (int) ($validated['status_code'] ?? $this->statusCodeFor($eventType)),
            'endpoint' => $this->normalizeEndpoint((string) ($validated['endpoint'] ?? $this->defaultEndpointFor($eventType))),
            'quantity' => (int) ($validated['quantity'] ?? 1),
        ];
    }

    /**
     * @param  array{event_type: string, method: string, status_code: int, endpoint: string, quantity: int}  $payload
     * @param  array<string, mixed>  $extraMetadata
     */
    protected function dispatchManualTrigger(
        Request $request,
        SecurityEventLogger $logger,
        array $payload,
        array $extraMetadata = [],
    ): void {
        for ($iteration = 1; $iteration <= $payload['quantity']; $iteration++) {
            $logger->log($payload['event_type'], [
                'request' => $request,
                'endpoint' => $payload['endpoint'],
                'method' => $payload['method'],
                'status_code' => $payload['status_code'],
                'metadata' => [
                    'source' => 'security_event_lab',
                    'trigger_iteration' => $iteration,
                    'trigger_total' => $payload['quantity'],
                    'simulated_http_method' => $payload['method'],
                    'simulated_http_status' => $payload['status_code'],
                    'triggered_by_guest' => $request->user() === null,
                    ...$extraMetadata,
                ],
            ]);
        }
    }

    /**
     * @return array<int, string>
     */
    protected function allowedEventTypes(): array
    {
        return collect(self::EVENT_GROUPS)
            ->flatMap(fn (array $events): array => array_keys($events))
            ->values()
            ->all();
    }

    protected function defaultMethodFor(string $eventType): string
    {
        return match ($eventType) {
            'LOGIN_SUCCESS', 'LOGIN_FAILED', 'LOGOUT', 'PASSWORD_RESET' => 'POST',
            default => 'GET',
        };
    }

    protected function defaultEndpointFor(string $eventType): string
    {
        return 'security-event-lab/' . str($eventType)->lower()->replace('_', '-');
    }

    protected function normalizeEndpoint(string $endpoint): string
    {
        $normalized = trim($endpoint);

        if ($normalized === '' || $normalized === '/') {
            return '/';
        }

        return ltrim($normalized, '/');
    }
}
