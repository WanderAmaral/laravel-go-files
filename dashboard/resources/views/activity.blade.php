<section class="metrics" aria-label="Métricas de processamento">
    <article class="metric">
        <div class="metric-top"><span>Arquivos processados</span><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10Z"/><path d="M13 3v7h7M8 15h8M8 18h5"/></svg></span></div>
        <div class="metric-value">{{ $counts['completed'] ?? 0 }}</div>
    </article>
    <article class="metric">
        <div class="metric-top"><span>Em processamento</span><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span></div>
        <div class="metric-value">{{ $counts['processing'] ?? 0 }}</div>
    </article>
    <article class="metric">
        <div class="metric-top"><span>Na fila</span><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h10M4 18h7"/><circle cx="18" cy="15" r="3"/><path d="m16.8 15 0.8 0.8 1.6-1.7"/></svg></span></div>
        <div class="metric-value">{{ $counts['queued'] ?? 0 }}</div>
    </article>
    <article class="metric">
        <div class="metric-top"><span>Falhas</span><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2.8 19h18.4L12 3Z"/><path d="M12 9v4M12 16.5v.1"/></svg></span></div>
        <div class="metric-value">{{ $counts['failed'] ?? 0 }}</div>
    </article>
</section>

@include("performance")

<section class="panel" aria-labelledby="jobs-title">
    <div class="section-heading">
        <div>
            <h2 id="jobs-title">{{ $selected ? 'Arquivos deste envio' : 'Atividade recente' }}</h2>
            <p class="section-caption">{{ $selected ? 'Atualização automática' : 'Últimos 20 arquivos' }}</p>
        </div>
    </div>
    @php
        $labels = ['queued' => 'Na fila', 'processing' => 'Processando', 'completed' => 'Concluído', 'failed' => 'Falha'];
    @endphp
    <div class="results">
        <table aria-labelledby="jobs-title">
            <thead><tr><th>Arquivo</th><th>Status</th><th>Linhas</th><th>Bytes</th><th>Leitura (ms)</th></tr></thead>
            <tbody>
                @forelse ($recent as $file)
                    <tr>
                        <td>{{ $file->original_name }}</td>
                        <td><span class="state {{ $file->status }}">{{ $labels[$file->status] }}</span>
                            @if ($file->error_message)
                                <small>{{ $file->error_message }}</small>
                            @endif
                        </td>
                        <td>{{ $file->total_lines ?? '—' }}</td>
                        <td>{{ $file->total_bytes ?? '—' }}</td>
                        <td>{{ $file->processing_time_ms === null ? '—' : number_format($file->processing_time_ms, 3, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">Envie um arquivo para acompanhar a leitura.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
