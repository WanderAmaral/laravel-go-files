<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f5f7fa">
    <title>Laravel Go Files · Visão geral</title>
    <link rel="stylesheet" href="/assets/dashboard.css">
</head>
<body>
    <div class="shell">
        <header class="topbar">
            <div class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z"/><path d="m4.5 7.8 7.5 4.3 7.5-4.3M12 12v8.5"/></svg>
                </span>
                <span>Laravel Go Files</span>
            </div>
            <span class="project-label">Monitoramento de processamento</span>
        </header>

        <main>
            <section class="heading" aria-labelledby="page-title">
                <div>
                    <h1 id="page-title">Visão geral</h1>
                    <p class="subtitle">Processamento de arquivos TXT · Atualização a cada 2 segundos</p>
                </div>
                <button class="new-upload" type="button" aria-controls="upload-panel" aria-expanded="{{ $errors->any() ? 'true' : 'false' }}">{{ $errors->any() ? 'Fechar envio' : '＋ Enviar arquivos' }}</button>
            </section>

            <section id="upload-panel" @if (!$errors->any()) hidden @endif class="panel upload-panel" aria-labelledby="upload-title">


                @if ($errors->any())
                    <div class="upload-feedback upload-error" role="alert">
                        <p><strong>Não foi possível enviar os arquivos:</strong></p>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="section-heading">
                    <div>
                        <h2 id="upload-title">Entrada de arquivos</h2>
                        <p class="section-caption">Envie arquivos .txt para a pasta compartilhada com a engine.</p>
                    </div>
                    <span class="local-only">Até 100 MB por envio</span>
                </div>

                <form id="upload-form" action="{{ route('uploads.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <input class="file-input-hidden" id="file-input" name="files[]" type="file" accept=".txt,text/plain" multiple required>
                    <label class="upload-dropzone" id="upload-dropzone" for="file-input">
                        <span class="upload-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5"/><path d="M5 14v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5"/></svg></span>
                        <span class="upload-title">Arraste arquivos .txt para cá</span>
                        <span class="upload-or">ou</span>
                        <span class="upload-action">Escolher arquivos</span>
                        <span class="upload-hint">Você pode selecionar vários arquivos .txt, até 100 MB no total. Os originais no seu computador não serão alterados.</span>
                    </label>

                    <div id="file-queue" hidden>
                        <div class="queue-heading">
                            <p class="queue-summary" id="queue-summary"></p>
                            <button class="text-button" id="clear-files" type="button">Limpar seleção</button>
                        </div>
                        <ul class="file-list" id="file-list" aria-label="Arquivos selecionados"></ul>
                        <div class="queue-actions">
                            <p class="queue-ready">Pronto para enviar à engine.</p>
                            <button class="submit-upload" id="submit-upload" type="submit" disabled>Enviar arquivos</button>
                        </div>
                    </div>
                </form>
                <progress id="transfer" aria-label="Transferência dos arquivos" max="100" hidden></progress>
                <p class="upload-status" id="upload-status" role="status" aria-live="polite">Acompanhe as contagens de linhas e bytes na atividade recente.</p>
            </section>

            @if (session('upload_success'))
                <div class="upload-feedback upload-success" role="status">
                    Envio recebido. {{ session('upload_success') }} arquivo(s) na pasta de entrada.
                </div>
            @endif
            <div id="tracking" hidden>
                <span id="batch-message" role="status"></span>
                <button class="text-button" type="button" id="show-all">Ver histórico geral</button>
            </div>
            <p id="activity-error" role="status" hidden>Falha ao atualizar. Tentando novamente…</p>
            <div id="activity">Carregando atividade…</div>

            <footer class="footer">
                <span>Laravel Go Files · Ambiente local</span>
                <a href="https://laravel.com/docs" target="_blank" rel="noreferrer">Laravel 12</a>
            </footer>
        </main>
    </div>
    <script defer src="/assets/dashboard.js"></script>
</body>
</html>
