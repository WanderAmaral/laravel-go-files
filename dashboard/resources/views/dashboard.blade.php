<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#4858e8">
    <title>Visão geral · Laravel Go Files</title>
    <link rel="icon" type="image/svg+xml" href="/assets/brand.svg">
    <link rel="stylesheet" href="/assets/dashboard.css?v={{ filemtime(public_path('assets/dashboard.css')) }}">
    <script>try { document.documentElement.dataset.theme = localStorage.getItem('theme') || 'light' } catch {}</script>
</head>
<body>
    @include('icons')
    <a class="skip" href="#main">Ir para o conteúdo</a>
    <header class="topbar">
        <div class="shell topbar-inner">
            <a class="brand" href="/"><img src="/assets/brand.svg" alt="" width="36" height="36">Laravel Go Files</a>
            <nav aria-label="Navegação principal">
                <button id="overview-nav" type="button" aria-current="page"><svg><use href="#grid"/></svg>Visão geral</button>
                <button id="lab-nav" type="button"><svg><use href="#flask"/></svg>Laboratório</button>
            </nav>
            <div class="tools">
                <button type="button" class="quiet" data-open="guide" aria-label="Como funciona"><svg><use href="#help"/></svg><span>Como funciona</span></button>
                <button type="button" class="icon-button" id="theme-button" aria-label="Alternar tema escuro" aria-pressed="false" title="Alternar tema">
                    <svg><use href="#moon"/></svg>
                </button>
            </div>
        </div>
    </header>

    <main class="shell" id="main">
        <div class="heading">
            <div>
                <h1 id="page-title">Visão geral</h1>
                <p class="subtitle">Acompanhe os envios e o processamento dos seus arquivos TXT.</p>
            </div>
            <button class="primary new-upload" type="button" data-open="upload-panel" aria-haspopup="dialog">
                <svg><use href="#upload"/></svg>Enviar arquivos
            </button>
        </div>

        @include('laboratory')

        @if (session('upload_success'))
            <p class="notice" role="status">O Laravel recebeu {{ session('upload_success') }} arquivo(s).</p>
        @endif
        <div id="tracking" hidden data-stream="{{ (int) config('processing.stream') }}"
             data-uploads="{{ json_encode(array_keys(session('uploads', []))) }}">
            <div class="batch-message">
                <button class="quiet" type="button" id="show-all"><svg class="reverse"><use href="#arrow"/></svg>Ver histórico geral</button>
                <span id="batch-message" role="status"></span>
            </div>
            <button class="danger" type="button" id="cancel-batch" hidden>Cancelar lote</button>
            <a id="download-report" class="secondary" hidden><svg><use href="#download"/></svg>Baixar relatório JSON</a>
        </div>
        <p id="notice" class="notice" role="status" hidden></p>
        <p id="activity-error" class="notice warning" role="alert" hidden>O painel perdeu a conexão. Tentando atualizar novamente…</p>
        <div id="activity">
            <div id="metrics"><p role="status">Carregando atividade…</p></div>
            <div class="summary">
                <div id="batch-card"></div>
                <div id="runtime"></div>
            </div>
            <section class="panel files" aria-labelledby="jobs-title">
                <div class="table-heading">
                    <h2 id="jobs-title">Arquivos recentes</h2>
                    <div class="filters">
                        <label class="field"><svg><use href="#search"/></svg>
                            <input id="search-input" type="search" placeholder="Buscar arquivo" aria-label="Buscar arquivo por nome" autocomplete="off">
                        </label>
                        <label class="field"><svg><use href="#filter"/></svg>
                            <select id="status-filter" aria-label="Filtrar por status">
                                <option value="">Todos os status</option>
                                <option value="completed">Concluído</option>
                                <option value="processing">Processando</option>
                                <option value="queued">Na fila</option>
                                <option value="failed">Falha</option>
                                <option value="cancelled">Cancelado</option>
                            </select>
                            <svg class="down"><use href="#right"/></svg>
                        </label>
                    </div>
                </div>
                <div id="results"></div>
                <div class="empty" id="no-matches" hidden>
                    <svg><use href="#search"/></svg>
                    <h3>Nenhum arquivo encontrado</h3>
                    <p>Tente outro nome ou status nesta lista.</p>
                    <button class="secondary" id="reset-filter" type="button">Limpar filtros</button>
                </div>
                <div class="table-footer" hidden>
                    <span id="result-count" role="status"></span>
                    <div class="pagination">
                        <button class="icon-button" id="previous" aria-label="Página anterior"><svg class="reverse"><use href="#right"/></svg></button>
                        <span id="page-number"></span>
                        <button class="icon-button" id="next" aria-label="Próxima página"><svg><use href="#right"/></svg></button>
                    </div>
                </div>
            </section>
            <div id="events"></div>
        </div>
        <footer><span>Laravel Go Files · Ambiente local</span><span id="connection">Atualização automática</span></footer>
    </main>

    @include('upload')
    @include('dialogs')

    @foreach (['dashboard', 'upload', 'laboratory'] as $script)
        <script defer src="/assets/{{ $script }}.js?v={{ filemtime(public_path('assets/'.$script.'.js')) }}"></script>
    @endforeach
</body>
</html>
