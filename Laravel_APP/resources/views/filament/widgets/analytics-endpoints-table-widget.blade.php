<x-filament-widgets::widget>
    <x-filament::section
        heading="Endpoints mais batidos"
        description="Tabela detalhada para investigar concentracao de hits, suspeita e erros por endpoint."
    >
        <div style="overflow: hidden; border-radius: 1rem; border: 1px solid rgba(255, 255, 255, 0.08);">
            <div style="overflow-x: auto;">
                <table style="width: 100%; min-width: 56rem; table-layout: fixed; border-collapse: separate; border-spacing: 0; font-size: 0.875rem; text-align: left;">
                    <colgroup>
                        <col style="width: 46%;">
                        <col style="width: 10%;">
                        <col style="width: 14%;">
                        <col style="width: 10%;">
                        <col style="width: 20%;">
                    </colgroup>
                    <thead style="background: rgba(9, 9, 11, 0.65); color: rgb(161, 161, 170);">
                        <tr>
                            <th style="padding: 0.85rem 1rem; font-weight: 600;">Endpoint</th>
                            <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Hits</th>
                            <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Suspeitos</th>
                            <th style="padding: 0.85rem 1rem; text-align: right; font-weight: 600; white-space: nowrap;">Erros</th>
                            <th style="padding: 0.85rem 1rem; font-weight: 600; white-space: nowrap;">Ultimo visto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr style="background: rgba(0, 0, 0, 0.12); vertical-align: top;">
                                <td style="padding: 0.85rem 1rem; color: rgb(244, 244, 245); word-break: break-word; overflow-wrap: anywhere; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['endpoint'] }}</td>
                                <td style="padding: 0.85rem 1rem; color: rgb(212, 212, 216); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['hits'] }}</td>
                                <td style="padding: 0.85rem 1rem; color: rgb(252, 211, 77); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['suspicious_hits'] }}</td>
                                <td style="padding: 0.85rem 1rem; color: rgb(251, 113, 133); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['error_hits'] }}</td>
                                <td style="padding: 0.85rem 1rem; color: rgb(161, 161, 170); white-space: nowrap; border-top: 1px solid rgba(255, 255, 255, 0.08);">{{ $row['last_seen'] ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="padding: 1.1rem 1rem; text-align: center; color: rgb(113, 113, 122); border-top: 1px solid rgba(255, 255, 255, 0.08);">Sem endpoints no intervalo selecionado.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
