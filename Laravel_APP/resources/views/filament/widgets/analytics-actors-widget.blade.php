<x-filament-widgets::widget>
    <x-filament::section
        heading="Principais suspeitos"
        description="Ranking consolidado de usuarios e IPs com maior peso de suspeita no intervalo."
    >
        <div class="grid gap-6 xl:grid-cols-2">
            <div style="overflow: hidden; border-radius: 1rem; border: 1px solid rgba(255, 255, 255, 0.08);">
                <div style="overflow-x: auto;">
                    <table style="width: 100%; min-width: 36rem; table-layout: fixed; border-collapse: separate; border-spacing: 0; font-size: 0.875rem; text-align: left;">
                        <colgroup>
                            <col style="width: 52%;">
                            <col style="width: 16%;">
                            <col style="width: 16%;">
                            <col style="width: 16%;">
                        </colgroup>
                        <thead style="background: rgba(9, 9, 11, 0.65); color: rgb(161, 161, 170);">
                            <tr>
                                <th style="padding: 0.85rem 1rem; font-weight: 600;">Usuarios</th>
                                <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Eventos</th>
                                <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Alertas</th>
                                <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($topUsers as $row)
                                <tr style="background: rgba(0, 0, 0, 0.12);">
                                    <td style="padding: 0.85rem 1rem; color: rgb(244, 244, 245); word-break: break-word; overflow-wrap: anywhere; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['label'] }}</td>
                                    <td style="padding: 0.85rem 1rem; color: rgb(212, 212, 216); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['suspicious_events'] }}</td>
                                    <td style="padding: 0.85rem 1rem; color: rgb(212, 212, 216); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['alerts'] }}</td>
                                    <td style="padding: 0.85rem 1rem; color: rgb(252, 211, 77); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ number_format((float) $row['score'], 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" style="padding: 1.1rem 1rem; text-align: center; color: rgb(113, 113, 122); border-top: 1px solid rgba(255, 255, 255, 0.08);">Sem dados para usuarios no intervalo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="overflow: hidden; border-radius: 1rem; border: 1px solid rgba(255, 255, 255, 0.08);">
                <div style="overflow-x: auto;">
                    <table style="width: 100%; min-width: 32rem; table-layout: fixed; border-collapse: separate; border-spacing: 0; font-size: 0.875rem; text-align: left;">
                        <colgroup>
                            <col style="width: 46%;">
                            <col style="width: 18%;">
                            <col style="width: 18%;">
                            <col style="width: 18%;">
                        </colgroup>
                        <thead style="background: rgba(9, 9, 11, 0.65); color: rgb(161, 161, 170);">
                            <tr>
                                <th style="padding: 0.85rem 1rem; font-weight: 600;">IPs</th>
                                <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Eventos</th>
                                <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Alertas</th>
                                <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($topIps as $row)
                                <tr style="background: rgba(0, 0, 0, 0.12);">
                                    <td style="padding: 0.85rem 1rem; color: rgb(244, 244, 245); word-break: break-word; overflow-wrap: anywhere; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['label'] }}</td>
                                    <td style="padding: 0.85rem 1rem; color: rgb(212, 212, 216); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['suspicious_events'] }}</td>
                                    <td style="padding: 0.85rem 1rem; color: rgb(212, 212, 216); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['alerts'] }}</td>
                                    <td style="padding: 0.85rem 1rem; color: rgb(252, 211, 77); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ number_format((float) $row['score'], 2, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" style="padding: 1.1rem 1rem; text-align: center; color: rgb(113, 113, 122); border-top: 1px solid rgba(255, 255, 255, 0.08);">Sem dados para IPs no intervalo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
