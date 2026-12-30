@php
    $format = fn ($value, $places = 0) => number_format($value, $places, ',', '.');
    $labels = ['completed' => 'Concluído', 'processing' => 'Processando', 'queued' => 'Na fila', 'failed' => 'Falha', 'cancelled' => 'Cancelado'];
    $metrics = [
        'completed' => ['Concluídos', 'check'],
        'processing' => ['Em processamento', 'loader'],
        'queued' => ['Na fila', 'clock'],
        'failed' => ['Falhas', 'alert'],
    ];
@endphp

<section id="metrics" aria-label="Totais de todos os envios">
    @foreach ($metrics as $status => [$title, $icon])
        <article class="metric panel {{ $status }}">
            <span class="tile"><svg><use href="#{{ $icon }}"/></svg></span>
            <div><h2>{{ $title }}</h2><strong>{{ $format($counts[$status] ?? 0) }}</strong></div>
        </article>
    @endforeach
</section>

@include('performance')

<div id="results" class="results">
    @if ($recent->isNotEmpty())
        <table aria-labelledby="jobs-title">
            <thead><tr>
                <th scope="col">Arquivo</th><th scope="col">Status</th><th scope="col">Linhas</th>
                <th scope="col">Bytes lidos</th><th scope="col">Leitura</th><th scope="col">Tentativas</th>
                @unless ($selected)<th scope="col">Lote</th>@endunless
            </tr></thead>
            <tbody>
                @foreach ($recent as $file)
                    <tr data-status="{{ $file->status }}">
                        <td class="filename">
                            <div><span class="file-icon"><svg><use href="#file"/></svg></span>
                                <span title="{{ $file->original_name }}">{{ $file->original_name }}</span>
                            </div>
                        </td>
                        <td class="file-state">
                            <span class="state {{ $file->status }}">{{ $labels[$file->status] }}</span>
                            @if ($file->error_message)<small>{{ $file->error_message }}</small>@endif
                        </td>
                        <td data-label="Linhas">{{ $file->total_lines === null ? '—' : $format($file->total_lines) }}</td>
                        <td data-label="Bytes lidos">
                            @if ($file->status === 'processing' && $file->expected_bytes)
                                {{ $format($file->bytes_read) }} / {{ $format($file->expected_bytes) }}
                                <progress aria-label="Bytes lidos de {{ $file->original_name }}" max="{{ $file->expected_bytes }}" value="{{ $file->bytes_read }}"></progress>
                            @else
                                {{ $file->total_bytes !== null ? $format($file->total_bytes) : ($file->bytes_read ? $format($file->bytes_read) : '—') }}
                            @endif
                        </td>
                        <td data-label="Leitura">{{ $file->processing_time_ms === null ? '—' : $format($file->processing_time_ms, 3).' ms' }}</td>
                        <td data-label="Tentativas">{{ $file->attempts }}</td>
                        @unless ($selected)
                            <td class="file-batch">
                                @if ($file->batch_id)
                                    <button type="button" class="batch-id" data-batch="{{ $file->batch_id }}" aria-label="Ver lote {{ substr($file->batch_id, 0, 8) }}">
                                        #{{ substr($file->batch_id, 0, 8) }}<svg><use href="#right"/></svg>
                                    </button>
                                @else
                                    —
                                @endif
                            </td>
                        @endunless
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="empty">
            <span class="tile"><svg><use href="#file"/></svg></span>
            <h3>Seus arquivos vão aparecer aqui</h3>
            <p>Comece com os três exemplos ou selecione seus próprios TXT.</p>
            <button class="secondary" type="button" data-open="upload-panel">Selecionar arquivos</button>
        </div>
    @endif
</div>

<div id="events">
    @if ($selected && $events->isNotEmpty())
        <section class="panel history">
            <h2>Histórico do lote</h2>
            <p>Até 50 eventos, do mais recente ao mais antigo · Horário do servidor (UTC)</p>
            <ol>
                @foreach ($events as $event)
                    <li class="{{ $event->event }}">
                        <time>{{ substr($event->created_at, 11, 8) }}</time>
                        <strong>{{ $event->original_name }}</strong>
                        <span>{{ $event->message }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
