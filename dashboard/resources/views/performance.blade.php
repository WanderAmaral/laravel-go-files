<section id="batch-card" class="panel batch" aria-label="Resumo do lote">
    @if ($batch)
        @php
            $bytesPerSecond = $batch->elapsed > 0 ? $batch->bytes * 1000 / $batch->elapsed : null;
            $speed = match (true) {
                $bytesPerSecond === null => '—',
                $bytesPerSecond >= 1000000 => $format($bytesPerSecond / 1000000, 2).' MB/s',
                $bytesPerSecond >= 1000 => $format($bytesPerSecond / 1000, 2).' kB/s',
                $bytesPerSecond > 0 && $bytesPerSecond < 1 => '< 1 B/s',
                default => $format($bytesPerSecond).' B/s',
            };
        @endphp
        <div class="batch-heading">
            <h2>{{ $selected ? 'Lote selecionado' : 'Último envio' }}</h2>
            @if ($selected)
                <span class="batch-id">#{{ substr($batch->id, 0, 8) }}</span>
            @else
                <button type="button" class="batch-id" data-batch="{{ $batch->id }}" title="Abrir lote">
                    #{{ substr($batch->id, 0, 8) }}<svg><use href="#right"/></svg>
                </button>
            @endif
        </div>
        <div class="batch-progress" data-done="{{ $batch->done }}" data-total="{{ $batch->files }}"
            data-failed="{{ $batch->failures }}" data-cancelled="{{ $batch->cancelled }}">
            <strong>{{ $batch->done }} de {{ $batch->files }} finalizados</strong>
            @if ($batch->failures || $batch->cancelled)
                <span>{{ $batch->failures }} com falha · {{ $batch->cancelled }} cancelados</span>
            @else
                <span>{{ $format($batch->lines) }} {{ $batch->lines === 1 ? 'linha' : 'linhas' }} · {{ $format($batch->read) }}@if ($batch->expected && $batch->done !== $batch->files) de {{ $format($batch->expected) }}@endif bytes</span>
            @endif
            <progress value="{{ $batch->done }}" max="{{ $batch->files }}" aria-label="Arquivos finalizados"></progress>
        </div>
        <dl class="figures">
            <div><dt>Tempo total</dt><dd>{{ $batch->elapsed === null ? 'Em curso' : $format($batch->elapsed).' ms' }}</dd></div>
            <div><dt>Velocidade</dt><dd>{{ $speed }}</dd></div>
            <div><dt>Tentativas</dt><dd>{{ $format($batch->attempts) }}</dd></div>
        </dl>
        <button class="compare-link" data-open="compare" type="button"><svg><use href="#chart"/></svg>Comparar tempos</button>
    @else
        <div class="first-run">
            <h2>Faça seu primeiro envio</h2>
            <p>Veja o Go contar as linhas e os bytes de três arquivos de exemplo.</p>
            <button type="button" class="secondary" data-open="upload-panel">Experimentar agora <svg><use href="#arrow"/></svg></button>
        </div>
    @endif
</section>

<section id="runtime" class="panel runtime" aria-label="Recursos do processo Go">
    <div class="runtime-heading">
        <h2><svg><use href="#pulse"/></svg>Engine Go</h2>
        <span class="state {{ $engine ? 'completed' : 'queued' }}">{{ $engine ? 'Engine online' : 'Sem sinal da engine' }}</span>
    </div>
    <dl>
        <div title="Arquivos em processamento e limite de leituras simultâneas">
            <dt><svg><use href="#workers"/></svg>Workers ocupados</dt>
            <dd>
                @if ($engine && $engine['workers'] <= 8)
                    <span class="slots" aria-hidden="true">
                        @for ($i = 0; $i < $engine['workers']; $i++)<i @class(['busy' => $i < $engine['active']])></i>@endfor
                    </span>
                @endif
                {{ $engine ? $engine['active'].' / '.$engine['workers'] : '—' }}
            </dd>
        </div>
        <div title="100% representa um núcleo do processador">
            <dt><svg><use href="#cpu"/></svg>Uso de CPU</dt>
            <dd>{{ $engine ? $format($engine['cpu'], 1).'%' : '—' }}</dd>
        </div>
        <div>
            <dt><svg><use href="#memory"/></svg>Memória em uso</dt>
            <dd>{{ $engine ? $format($engine['rss'] / 1048576, 1).' MiB' : '—' }}</dd>
        </div>
    </dl>
    @unless ($engine)<p>Sem atualização há mais de 5 s. Os envios podem ficar na fila.</p>@endunless
</section>

<div id="comparison">
    <p>Até cinco envios concluídos com os mesmos arquivos na mesma ordem. O tempo inclui a espera na fila, a leitura e o retorno ao Laravel.</p>
    @forelse ($runs as $run)
        <div class="bar">
            <button type="button" class="batch-id" data-batch="{{ $run->batch_id }}" aria-label="Ver lote {{ substr($run->batch_id, 0, 8) }}">#{{ substr($run->batch_id, 0, 8) }}</button>
            <span>{{ $run->workers }} {{ $run->workers === 1 ? 'worker' : 'workers' }}</span>
            <div><i style="width: {{ $run->elapsed / max(1, $runs->max('elapsed')) * 100 }}%"></i></div>
            <b>{{ $format($run->elapsed) }} ms</b>
        </div>
    @empty
        <p>Ainda não há uma execução concluída com esses arquivos e dados de workers.</p>
    @endforelse
    <p class="hint">Para comparar, altere <code>ENGINE_WORKERS</code> e envie os mesmos TXT em um novo lote. Repetir a chave mantém o lote original.</p>
</div>
