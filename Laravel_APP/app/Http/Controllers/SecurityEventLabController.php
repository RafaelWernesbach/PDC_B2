<?php

namespace App\Http\Controllers;

use App\Models\SecurityEvent;
use App\Services\SecurityEventLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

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
     * Display the external event lab.
     */
    public function index(Request $request): View
    {
        return view('security-event-lab', [
            'eventGroups' => self::EVENT_GROUPS,
            'scenarioButtons' => $this->scenarioButtons(),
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

        $logger->log($eventType, [
            'request' => $request,
            'status_code' => $this->statusCodeFor($eventType),
            'metadata' => [
                'source' => 'security_event_lab',
                'triggered_by_guest' => $request->user() === null,
                'label' => $this->labelFor($eventType),
            ],
        ]);

        return back()->with('status', "Evento {$eventType} disparado com sucesso.");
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
                'metadata' => [
                    'source' => 'security_event_lab',
                    'scenario_iteration' => $iteration,
                    'scenario_total' => $times,
                ],
            ]);
        }
    }
}
