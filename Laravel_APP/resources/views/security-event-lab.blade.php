<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => 'Laboratorio de Eventos'])
    </head>
    <body class="min-h-screen bg-zinc-950 text-zinc-100">
        <div class="relative overflow-hidden">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top,rgba(245,158,11,0.18),transparent_38%),radial-gradient(circle_at_bottom_right,rgba(234,88,12,0.16),transparent_28%)]"></div>

            <main class="relative mx-auto flex min-h-screen w-full max-w-7xl flex-col gap-8 px-4 py-8 sm:px-6 lg:px-8">
                <section class="rounded-3xl border border-white/10 bg-white/5 p-6 shadow-2xl shadow-black/30 backdrop-blur md:p-8">
                    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                        <div class="max-w-3xl space-y-4">
                            <p class="text-sm font-semibold uppercase tracking-[0.3em] text-amber-300">Security Event Lab</p>
                            <h1 class="text-4xl font-semibold tracking-tight text-white md:text-5xl">Rotas externas para disparar eventos do monitoramento</h1>
                            <p class="max-w-2xl text-base leading-7 text-zinc-300">
                                Cada botao usa o logger central do Laravel e funciona com usuario autenticado ou visitante.
                                Isso facilita alimentar o SQLite, exercitar o processor Python e visualizar tudo no painel do Filament.
                            </p>
                        </div>

                        <div class="grid gap-3 rounded-2xl border border-amber-400/20 bg-black/30 p-4 text-sm text-zinc-300 sm:grid-cols-2">
                            <div>
                                <p class="text-zinc-500">Contexto atual</p>
                                <p class="mt-1 font-medium text-white">{{ auth()->check() ? 'Autenticado' : 'Visitante' }}</p>
                            </div>
                            <div>
                                <p class="text-zinc-500">Usuario</p>
                                <p class="mt-1 font-medium text-white">{{ auth()->user()?->email ?? 'guest' }}</p>
                            </div>
                            <div>
                                <p class="text-zinc-500">IP observado</p>
                                <p class="mt-1 font-medium text-white">{{ request()->ip() }}</p>
                            </div>
                            <div>
                                <p class="text-zinc-500">Painel admin</p>
                                <p class="mt-1 font-medium text-white">
                                    @if ($processorIsReachable)
                                        <a href="{{ route('filament.admin.pages.security-monitoring') }}" class="text-amber-300 hover:text-amber-200">
                                            abrir monitoramento
                                        </a>
                                    @else
                                        indisponivel
                                    @endif
                                </p>
                            </div>
                        </div>
                    </div>

                    @if (session('status'))
                        <div class="mt-6 rounded-2xl border border-emerald-400/20 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
                            {{ session('status') }}
                        </div>
                    @endif
                </section>

                <section class="grid gap-4 lg:grid-cols-3">
                    @foreach ($scenarioButtons as $scenario)
                        <form method="POST" action="{{ route('security-event-lab.scenario', $scenario['slug']) }}" class="rounded-3xl border border-white/10 bg-zinc-900/70 p-5 shadow-xl shadow-black/20">
                            @csrf
                            <div class="space-y-3">
                                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-orange-300">Cenario composto</p>
                                <h2 class="text-xl font-semibold text-white">{{ $scenario['title'] }}</h2>
                                <p class="text-sm leading-6 text-zinc-400">{{ $scenario['description'] }}</p>
                                <button
                                    type="submit"
                                    class="inline-flex items-center justify-center rounded-xl bg-orange-500 px-4 py-2 text-sm font-semibold text-zinc-950 transition hover:bg-orange-400"
                                >
                                    Executar cenario
                                </button>
                            </div>
                        </form>
                    @endforeach
                </section>

                <section class="grid gap-6 xl:grid-cols-3">
                    @foreach ($eventGroups as $group => $events)
                        <div class="rounded-3xl border border-white/10 bg-zinc-900/75 p-6 shadow-xl shadow-black/20">
                            <div class="mb-5 space-y-2">
                                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-amber-300">{{ $group }}</p>
                                <p class="text-sm text-zinc-400">Eventos individuais para alimentar o pipeline de forma controlada.</p>
                            </div>

                            <div class="space-y-3">
                                @foreach ($events as $eventType => $description)
                                    <form method="POST" action="{{ route('security-event-lab.trigger', $eventType) }}" class="rounded-2xl border border-white/8 bg-white/[0.03] p-4">
                                        @csrf
                                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                            <div class="space-y-1">
                                                <h3 class="text-sm font-semibold tracking-wide text-white">{{ $eventType }}</h3>
                                                <p class="text-sm leading-6 text-zinc-400">{{ $description }}</p>
                                            </div>

                                            <button
                                                type="submit"
                                                class="inline-flex shrink-0 items-center justify-center rounded-xl border border-amber-300/30 bg-amber-400/10 px-4 py-2 text-sm font-semibold text-amber-200 transition hover:bg-amber-400/20"
                                            >
                                                Disparar
                                            </button>
                                        </div>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </section>

                <section class="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
                    <div class="rounded-3xl border border-white/10 bg-zinc-900/75 p-6 shadow-xl shadow-black/20">
                        <div class="mb-5 flex items-center justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.25em] text-amber-300">Ultimos eventos</p>
                                <h2 class="mt-2 text-2xl font-semibold text-white">Saida recente do logger</h2>
                            </div>
                        </div>

                        <div class="overflow-hidden rounded-2xl border border-white/8">
                            <table class="min-w-full divide-y divide-white/8 text-left text-sm">
                                <thead class="bg-white/[0.03] text-zinc-400">
                                    <tr>
                                        <th class="px-4 py-3 font-medium">Evento</th>
                                        <th class="px-4 py-3 font-medium">Usuario</th>
                                        <th class="px-4 py-3 font-medium">IP</th>
                                        <th class="px-4 py-3 font-medium">Status</th>
                                        <th class="px-4 py-3 font-medium">Criado</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/8">
                                    @forelse ($recentEvents as $event)
                                        <tr class="bg-black/10">
                                            <td class="px-4 py-3 font-medium text-white">{{ $event->event_type }}</td>
                                            <td class="px-4 py-3 text-zinc-300">{{ $event->user?->email ?? 'guest' }}</td>
                                            <td class="px-4 py-3 text-zinc-400">{{ $event->ip ?? '-' }}</td>
                                            <td class="px-4 py-3 text-zinc-300">{{ $event->status }}</td>
                                            <td class="px-4 py-3 text-zinc-400">{{ $event->created_at?->format('d/m H:i:s') }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="px-4 py-6 text-center text-zinc-500">
                                                Nenhum evento registrado ainda.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="rounded-3xl border border-white/10 bg-zinc-900/75 p-6 shadow-xl shadow-black/20">
                        <p class="text-xs font-semibold uppercase tracking-[0.25em] text-amber-300">Como usar</p>
                        <div class="mt-4 space-y-4 text-sm leading-7 text-zinc-300">
                            <p>Os eventos vao para a tabela <code class="rounded bg-white/8 px-1.5 py-0.5 text-xs">security_events</code> e podem ser consumidos pelo processor Python em tempo real.</p>
                            <p>Cada clique nesta tela tambem gera um evento HTTP do proprio request, entao e normal aparecer um <code class="rounded bg-white/8 px-1.5 py-0.5 text-xs">REQUEST</code> junto do evento manual.</p>
                            <p>Para testar deteccao de janela, use primeiro os cenarios compostos. Depois acompanhe o resultado em <code class="rounded bg-white/8 px-1.5 py-0.5 text-xs">/admin/security-monitoring</code>.</p>
                        </div>
                    </div>
                </section>
            </main>
        </div>

        @fluxScripts
    </body>
</html>
