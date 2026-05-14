<x-filament-widgets::widget>
    <x-filament::section
        heading="Principais suspeitos"
        description="Ranking consolidado de usuarios e IPs com maior peso de suspeita no intervalo."
    >
        <div class="grid gap-6 xl:grid-cols-2">
            <div class="overflow-hidden rounded-2xl border border-white/10">
                <div class="overflow-x-auto">
                    <table class="min-w-[34rem] w-full divide-y divide-white/10 text-left text-sm">
                        <thead class="bg-zinc-950/60 text-zinc-400">
                            <tr>
                                <th class="px-4 py-3 font-medium">Usuarios</th>
                                <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Eventos</th>
                                <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Alertas</th>
                                <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Score</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/10">
                            @forelse ($topUsers as $row)
                                <tr class="bg-black/10">
                                    <td class="max-w-0 px-4 py-3 text-white break-all">{{ $row['label'] }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-zinc-300">{{ $row['suspicious_events'] }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-zinc-300">{{ $row['alerts'] }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-amber-300">{{ number_format((float) $row['score'], 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-5 text-center text-zinc-500">Sem dados para usuarios no intervalo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-white/10">
                <div class="overflow-x-auto">
                    <table class="min-w-[30rem] w-full divide-y divide-white/10 text-left text-sm">
                        <thead class="bg-zinc-950/60 text-zinc-400">
                            <tr>
                                <th class="px-4 py-3 font-medium">IPs</th>
                                <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Eventos</th>
                                <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Alertas</th>
                                <th class="px-4 py-3 text-right font-medium whitespace-nowrap">Score</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/10">
                            @forelse ($topIps as $row)
                                <tr class="bg-black/10">
                                    <td class="px-4 py-3 text-white whitespace-nowrap">{{ $row['label'] }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-zinc-300">{{ $row['suspicious_events'] }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-zinc-300">{{ $row['alerts'] }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap text-amber-300">{{ number_format((float) $row['score'], 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-5 text-center text-zinc-500">Sem dados para IPs no intervalo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
