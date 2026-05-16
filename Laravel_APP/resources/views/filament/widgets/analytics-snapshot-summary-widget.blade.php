<x-filament-widgets::widget>
    <x-filament::section
        heading="Snapshot atual"
        description="Resumo do ultimo dashboard persistido para reabertura rapida da analise."
    >
        @if ($snapshot)
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-2xl border border-white/10 bg-zinc-950/50 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-zinc-500">Executado em</p>
                    <p class="mt-2 text-sm font-medium text-white">{{ $snapshot['created_at'] ?? '-' }}</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-zinc-950/50 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-zinc-500">Intervalo</p>
                    <p class="mt-2 text-sm font-medium text-white">{{ $snapshot['period_start'] ?? '-' }}</p>
                    <p class="text-sm text-zinc-400">{{ $snapshot['period_end'] ?? '-' }}</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-zinc-950/50 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-zinc-500">Motor</p>
                    <p class="mt-2 text-sm font-medium text-white">{{ data_get($snapshot, 'engine.name', '-') }}</p>
                    <p class="text-sm text-zinc-400">{{ data_get($snapshot, 'engine.mode', '-') }}</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-zinc-950/50 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-zinc-500">Configuracao</p>
                    <p class="mt-2 text-sm font-medium text-white">Top {{ data_get($snapshot, 'filters.top_n', '-') }}</p>
                    <p class="text-sm text-zinc-400">Erro HTTP >= {{ data_get($snapshot, 'filters.error_status_threshold', '-') }}</p>
                </div>
            </div>

            <p class="mt-4 text-sm text-zinc-400">
                {{ data_get($snapshot, 'engine.note', 'Sem observacoes adicionais.') }}
            </p>
        @else
            <div class="rounded-2xl border border-dashed border-white/10 bg-zinc-950/40 p-6 text-sm text-zinc-400">
                Nenhum snapshot foi persistido ainda. Configure o intervalo acima e gere o primeiro dashboard.
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
