@php
    $format = fn ($value, $places = 0) => number_format($value, $places, ',', '.');
@endphp
<section class="runtime panel" aria-label="Recursos do processo Go">
    <strong class="{{ $engine ? 'online' : '' }}">● &nbsp;{{ $engine ? 'Engine online' : 'Sem sinal da engine' }}</strong>
    <span>Workers ocupados <b>{{ $engine ? $engine['active'].' / '.$engine['workers'] : '—' }}</b></span>
    <span title="100% equivale a um núcleo">CPU <b>{{ $engine ? $format($engine['cpu'], 1).'%' : '—' }}</b></span>
    <span>Memória RSS <b>{{ $engine ? $format($engine['rss'] / 1048576, 1).' MiB' : '—' }}</b></span>
</section>
<div class="analysis">
    <section class="batch panel">
        <h2>{{ $selected ? 'Seu envio' : 'Último envio' }}</h2>
        @if ($batch)
            <p data-done="{{ $batch->done }}" data-total="{{ $batch->files }}" data-failed="{{ $batch->failures }}">{{ $batch->done }} de {{ $batch->files }} finalizados · {{ $format($batch->lines ?? 0) }} linhas lidas</p>
            <progress value="{{ $batch->done }}" max="{{ $batch->files }}" aria-label="Arquivos finalizados"></progress>
            <div class="figures">
                <div>Tempo total<b>{{ $batch->elapsed === null ? 'Em curso' : $format($batch->elapsed).' ms' }}</b></div>
                <div>Velocidade<b>{{ $batch->elapsed > 0 ? $format($batch->bytes / ($batch->elapsed * 1000), 2).' MB/s' : '—' }}</b></div>
            </div>
            <small>{{ $format($batch->bytes ?? 0) }} bytes lidos · Inclui fila, leitura e comunicação com o Laravel.</small>
        @else
            <p>Envie arquivos para medir o tempo total e a velocidade do lote.</p>
            <a href="#upload-title">Selecionar arquivos ↑</a>
            <small>Os envios anteriores à medição por lote continuam no histórico.</small>
        @endif
    </section>
    <section class="panel comparison">
        <h2>Leitura sequencial e concorrente</h2>
        <p>Benchmark de referência · 8 arquivos de 10 MiB</p>
        @foreach ([1 => 74.29, 2 => 40.49, 4 => 35.15, 8 => 32.46] as $workers => $ms)
            <div class="bar">
                <span>{{ $workers === 1 ? 'Sequencial' : $workers.' workers' }}</span>
                <div><i style="width: {{ $ms / 74.29 * 100 }}%"></i></div>
                <b>{{ $format($ms, 2) }} ms</b>
            </div>
        @endforeach
        <small>Mediana de 5 testes de leitura · Menor tempo é melhor.</small>
    </section>
</div>
