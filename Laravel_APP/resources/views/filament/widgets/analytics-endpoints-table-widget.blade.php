<x-filament-widgets::widget>
    <x-filament::section
        heading="Endpoints mais batidos"
        description="Tabela detalhada para investigar concentracao de hits, suspeita e erros por endpoint."
    >
        <div class="overflow-hidden rounded-2xl border border-white/10">
            <div class="overflow-x-auto">
                <table class="min-w-[52rem] w-full divide-y divide-white/10 text-left text-sm">
                    <thead class="bg-zinc-950/60 text-zinc-400">
                        <tr>
                            <th class="px-4 py-3 font-medium">Endpoint</th>
                            <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Hits</th>
                            <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Suspeitos</th>
                            <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Erros</th>
                            <th class="px-4 py-3 font-medium whitespace-nowrap">Ultimo visto</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        @forelse ($rows as $row)
                            <tr class="bg-black/10 align-top">
                                <td class="max-w-0 w-[45%] px-4 py-3 text-white break-all">{{ $row['endpoint'] }}</td>
                                <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-zinc-300">{{ $row['hits'] }}</td>
                                <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-amber-300">{{ $row['suspicious_hits'] }}</td>
                                <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-rose-300">{{ $row['error_hits'] }}</td>
                                <td class="px-4 py-3 whitespace-nowrap text-zinc-400">{{ $row['last_seen'] ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-5 text-center text-zinc-500">Sem endpoints no intervalo selecionado.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
