<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f5f7fa">
    <title>Laravel Go Files · Visão geral</title>
    <style>
        :root {
            color-scheme: light;
            --ink: #19232f;
            --muted: #748091;
            --line: #e6eaf0;
            --surface: #ffffff;
            --canvas: #f5f7fa;
            --green: #16845b;
            --green-soft: #e8f5ee;
            --amber: #9a6814;
            --amber-soft: #fff5df;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: var(--canvas);
            color: var(--ink);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .shell { width: min(1120px, calc(100% - 48px)); margin: 0 auto; }

        .topbar {
            height: 76px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid var(--line);
        }

        .brand { display: flex; align-items: center; gap: 12px; font-size: 15px; font-weight: 700; letter-spacing: -.02em; }
        .brand-mark { display: grid; width: 36px; height: 36px; place-items: center; border-radius: 11px; background: #19352c; color: #fff; }
        .brand-mark svg { width: 20px; height: 20px; }
        .project-label { color: var(--muted); font-size: 13px; font-weight: 500; }

        main { padding: 48px 0 64px; }
        .heading { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; margin-bottom: 30px; }
        .eyebrow { margin: 0 0 9px; color: var(--muted); font-size: 12px; font-weight: 650; letter-spacing: .08em; text-transform: uppercase; }
        h1 { margin: 0; font-size: clamp(28px, 4vw, 36px); line-height: 1.15; letter-spacing: -.045em; }
        .subtitle { margin: 11px 0 0; color: var(--muted); font-size: 15px; line-height: 1.6; }

        .connection { display: inline-flex; align-items: center; gap: 9px; padding: 9px 13px; border: 1px solid #f0dfb8; border-radius: 999px; background: var(--amber-soft); color: var(--amber); font-size: 12px; font-weight: 650; white-space: nowrap; }
        .connection-dot { width: 7px; height: 7px; border-radius: 50%; background: #d89b2b; box-shadow: 0 0 0 3px #f8e9c7; }

        .upload-panel { margin-bottom: 22px; }
        .local-only { flex: 0 0 auto; padding: 7px 10px; border-radius: 999px; background: #f3f5f7; color: #657283; font-size: 11px; font-weight: 600; }
        .upload-feedback { margin: 0 0 14px; padding: 12px 14px; border: 1px solid; border-radius: 9px; font-size: 12px; line-height: 1.55; }
        .upload-feedback p { margin: 0; }
        .upload-feedback ul { margin: 7px 0 0; padding-left: 18px; }
        .upload-success { border-color: #cce8d8; background: #f2f8f4; color: #246346; }
        .upload-error { border-color: #f0cece; background: #fff6f6; color: #923e3e; }
        .file-input-hidden { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
        .file-input-hidden:focus-visible + .upload-dropzone { outline: 3px solid #9acbb3; outline-offset: 4px; }
        .upload-dropzone { display: flex; min-height: 210px; flex-direction: column; align-items: center; justify-content: center; gap: 10px; margin-top: 20px; padding: 24px; border: 1px dashed #cbd5df; border-radius: 12px; background: #fbfcfd; color: var(--ink); text-align: center; cursor: pointer; transition: border-color .15s ease, background .15s ease; }
        .upload-dropzone:hover, .upload-dropzone.is-dragging { border-color: #16845b; background: #f2f8f4; }
        .upload-icon { display: grid; width: 42px; height: 42px; place-items: center; border-radius: 12px; background: #e8f5ee; color: var(--green); }
        .upload-icon svg { width: 21px; height: 21px; }
        .upload-title { margin: 0; font-size: 14px; font-weight: 650; }
        .upload-or { color: var(--muted); font-size: 12px; }
        .upload-action { padding: 9px 13px; border: 0; border-radius: 8px; background: #19352c; color: #fff; font: inherit; font-size: 12px; font-weight: 650; }
        .upload-hint { color: var(--muted); font-size: 11px; line-height: 1.5; }
        .upload-status { min-height: 18px; margin: 12px 0 0; color: var(--muted); font-size: 12px; line-height: 1.5; }
        .queue-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-top: 20px; }
        .queue-summary { margin: 0; color: #536273; font-size: 12px; font-weight: 650; }
        .text-button { padding: 5px 0; border: 0; background: transparent; color: #667487; font: inherit; font-size: 12px; cursor: pointer; }
        .text-button:hover { color: var(--green); }
        .file-list { display: grid; gap: 8px; margin: 10px 0 0; padding: 0; list-style: none; }
        .file-item { display: flex; align-items: center; gap: 12px; padding: 12px; border: 1px solid var(--line); border-radius: 10px; background: #fff; }
        .file-badge { display: grid; width: 38px; height: 38px; flex: 0 0 auto; place-items: center; border-radius: 9px; background: #f2f5f8; color: #596879; font-size: 10px; font-weight: 700; }
        .file-details { min-width: 0; flex: 1; }
        .file-name { overflow: hidden; margin: 0; color: var(--ink); font-size: 12px; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
        .file-meta { display: block; margin-top: 4px; color: var(--muted); font-size: 11px; }
        .remove-file { flex: 0 0 auto; padding: 6px 8px; border: 0; border-radius: 6px; background: transparent; color: #667487; font: inherit; font-size: 11px; cursor: pointer; }
        .remove-file:hover { background: #f3f5f7; color: #9a3b3b; }
        .queue-actions { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-top: 14px; }
        .queue-ready { margin: 0; color: var(--muted); font-size: 11px; }
        .submit-upload { padding: 10px 15px; border: 0; border-radius: 8px; background: #19352c; color: #fff; font: inherit; font-size: 12px; font-weight: 650; cursor: pointer; }
        .submit-upload:disabled { background: #aab4ae; cursor: not-allowed; }

        .metrics { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin-bottom: 22px; }
        .metric, .panel { border: 1px solid var(--line); border-radius: 14px; background: var(--surface); box-shadow: 0 2px 8px rgb(27 39 51 / 2%); }
        .metric { min-height: 132px; padding: 20px; }
        .metric-top { display: flex; align-items: center; justify-content: space-between; color: var(--muted); font-size: 13px; font-weight: 550; }
        .metric-icon { display: grid; width: 30px; height: 30px; place-items: center; border-radius: 9px; background: #f2f5f8; color: #596879; }
        .metric-icon svg { width: 16px; height: 16px; }
        .metric-value { margin-top: 17px; color: #a0a9b5; font-size: 28px; font-weight: 650; letter-spacing: -.04em; }
        .metric-note { margin-top: 3px; color: #9aa3af; font-size: 11px; }

        .panel { padding: 26px; }
        .section-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding-bottom: 19px; border-bottom: 1px solid var(--line); }
        h2 { margin: 0; font-size: 15px; letter-spacing: -.015em; }
        .section-caption { margin: 6px 0 0; color: var(--muted); font-size: 12px; }
        .empty-state { display: flex; min-height: 280px; flex-direction: column; align-items: center; justify-content: center; padding: 34px 16px; text-align: center; }
        .empty-icon { display: grid; width: 58px; height: 58px; place-items: center; border: 1px solid #e6eee9; border-radius: 18px; background: #f2f8f4; color: var(--green); }
        .empty-icon svg { width: 27px; height: 27px; }
        .empty-state h3 { margin: 18px 0 7px; font-size: 16px; letter-spacing: -.02em; }
        .empty-state p { max-width: 380px; margin: 0; color: var(--muted); font-size: 13px; line-height: 1.65; }
        .waiting-label { display: inline-flex; align-items: center; gap: 7px; margin-top: 18px; padding: 7px 10px; border-radius: 7px; background: #f3f5f7; color: #657283; font-size: 11px; font-weight: 600; }
        .waiting-label svg { width: 13px; height: 13px; }

        .footer { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-top: 20px; color: #929ba7; font-size: 11px; }
        .footer a { color: #667487; text-decoration: none; }
        .footer a:hover { color: var(--green); }

        @media (max-width: 760px) {
            .shell { width: min(100% - 32px, 560px); }
            main { padding-top: 34px; }
            .heading { align-items: flex-start; flex-direction: column; gap: 18px; }
            .metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 11px; }
            .metric { min-height: 120px; padding: 16px; }
            .panel { padding: 19px; }
            .empty-state { min-height: 250px; }
            .footer { align-items: flex-start; flex-direction: column; }
        }

        @media (max-width: 380px) {
            .shell { width: calc(100% - 24px); }
            .project-label { display: none; }
            .metric-top { font-size: 12px; }
        }
    </style>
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
                    <p class="eyebrow">Projeto</p>
                    <h1 id="page-title">Visão geral</h1>
                    <p class="subtitle">Acompanhe o processamento de arquivos em um só lugar.</p>
                </div>
                <div class="connection"><span class="connection-dot"></span>Entrada via pasta compartilhada</div>
            </section>

            <section class="panel upload-panel" aria-labelledby="upload-title">
                @if (session('upload_success'))
                    <div class="upload-feedback upload-success" role="status">
                        <p><strong>{{ session('upload_success') }} arquivo(s) enviados para a pasta de entrada.</strong> A engine vai processá-los e mostrar as contagens nos logs.</p>
                        <ul>
                            @foreach (session('upload_files', []) as $uploadedFile)
                                <li>{{ $uploadedFile }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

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
                    <p class="upload-status" id="upload-status" role="status" aria-live="polite">A engine lê os arquivos em sequência e informa linhas e bytes nos logs do contêiner.</p>
                </form>
            </section>

            <section class="metrics" aria-label="Métricas de processamento">
                <article class="metric">
                    <div class="metric-top"><span>Arquivos processados</span><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10Z"/><path d="M13 3v7h7M8 15h8M8 18h5"/></svg></span></div>
                    <div class="metric-value">—</div><div class="metric-note">Aguardando conexão</div>
                </article>
                <article class="metric">
                    <div class="metric-top"><span>Em processamento</span><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span></div>
                    <div class="metric-value">—</div><div class="metric-note">Aguardando conexão</div>
                </article>
                <article class="metric">
                    <div class="metric-top"><span>Na fila</span><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h10M4 18h7"/><circle cx="18" cy="15" r="3"/><path d="m16.8 15 0.8 0.8 1.6-1.7"/></svg></span></div>
                    <div class="metric-value">—</div><div class="metric-note">Aguardando conexão</div>
                </article>
                <article class="metric">
                    <div class="metric-top"><span>Falhas</span><span class="metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2.8 19h18.4L12 3Z"/><path d="M12 9v4M12 16.5v.1"/></svg></span></div>
                    <div class="metric-value">—</div><div class="metric-note">Aguardando conexão</div>
                </article>
            </section>

            <section class="panel" aria-labelledby="jobs-title">
                <div class="section-heading">
                    <div>
                        <h2 id="jobs-title">Atividade recente</h2>
                        <p class="section-caption">Esta etapa mostra os resultados da leitura nos logs do contêiner da engine.</p>
                    </div>
                </div>
                <div class="empty-state">
                    <div class="empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10Z"/><path d="M13 3v7h7M8 15h8M8 18h5"/></svg></div>
                    <h3>Nenhuma atividade por enquanto</h3>
                    <p>Depois de enviar um arquivo, veja as contagens nos logs da engine. O histórico ainda não aparece no dashboard.</p>
                    <span class="waiting-label"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>Veja os resultados nos logs da engine</span>
                </div>
            </section>

            <footer class="footer">
                <span>Laravel Go Files · Ambiente local</span>
                <a href="https://laravel.com/docs" target="_blank" rel="noreferrer">Laravel 12</a>
            </footer>
        </main>
    </div>
    <script>
        (() => {
            const input = document.getElementById('file-input');
            const dropzone = document.getElementById('upload-dropzone');
            const form = document.getElementById('upload-form');
            const queue = document.getElementById('file-queue');
            const queueSummary = document.getElementById('queue-summary');
            const fileList = document.getElementById('file-list');
            const status = document.getElementById('upload-status');
            const submitButton = document.getElementById('submit-upload');
            const selectedFiles = [];

            function syncFileInput() {
                const transfer = new DataTransfer();
                selectedFiles.forEach((file) => transfer.items.add(file));
                input.files = transfer.files;
                submitButton.disabled = selectedFiles.length === 0;
            }

            function formatSize(bytes) {
                if (bytes < 1024) return `${bytes} B`;

                const units = ['KB', 'MB', 'GB', 'TB'];
                let size = bytes;

                for (const unit of units) {
                    size /= 1024;
                    if (size < 1024 || unit === units[units.length - 1]) {
                        return `${size.toLocaleString('pt-BR', { maximumFractionDigits: 1 })} ${unit}`;
                    }
                }
            }

            function renderFiles() {
                fileList.replaceChildren();
                queue.hidden = selectedFiles.length === 0;

                const totalSize = selectedFiles.reduce((total, file) => total + file.size, 0);
                const count = selectedFiles.length;
                queueSummary.textContent = `${count} ${count === 1 ? 'arquivo selecionado' : 'arquivos selecionados'} · ${formatSize(totalSize)}`;

                selectedFiles.forEach((file, index) => {
                    const item = document.createElement('li');
                    item.className = 'file-item';

                    const badge = document.createElement('span');
                    badge.className = 'file-badge';
                    badge.setAttribute('aria-hidden', 'true');
                    badge.textContent = 'TXT';

                    const details = document.createElement('div');
                    details.className = 'file-details';

                    const name = document.createElement('p');
                    name.className = 'file-name';
                    name.textContent = file.name;

                    const meta = document.createElement('span');
                    meta.className = 'file-meta';
                    meta.textContent = `${formatSize(file.size)} · Selecionado localmente`;

                    const remove = document.createElement('button');
                    remove.className = 'remove-file';
                    remove.type = 'button';
                    remove.textContent = 'Remover';
                    remove.setAttribute('aria-label', `Remover ${file.name} da seleção`);
                    remove.addEventListener('click', () => {
                        selectedFiles.splice(index, 1);
                        syncFileInput();
                        renderFiles();
                        status.textContent = selectedFiles.length
                            ? 'Arquivo removido da lista. Envie os restantes quando estiver pronto.'
                            : 'Seleção limpa. Nenhum arquivo foi enviado.';
                    });

                    details.append(name, meta);
                    item.append(badge, details, remove);
                    fileList.append(item);
                });
            }

            function addFiles(files) {
                const accepted = [];
                let ignored = 0;

                Array.from(files).forEach((file) => {
                    if (file.name.toLowerCase().endsWith('.txt')) {
                        accepted.push(file);
                    } else {
                        ignored += 1;
                    }
                });

                selectedFiles.push(...accepted);
                syncFileInput();
                renderFiles();

                if (accepted.length && ignored) {
                    status.textContent = `${accepted.length} arquivo(s) .txt selecionado(s); ${ignored} item(ns) ignorado(s). Clique em Enviar arquivos para continuar.`;
                } else if (accepted.length) {
                    status.textContent = `${accepted.length} arquivo(s) .txt selecionado(s). Clique em Enviar arquivos para continuar.`;
                } else if (ignored) {
                    status.textContent = 'Nenhum arquivo foi adicionado. Esta entrada aceita somente arquivos .txt.';
                }
            }

            input.addEventListener('change', () => {
                addFiles(input.files || []);
            });

            dropzone.addEventListener('dragover', (event) => {
                event.preventDefault();
                dropzone.classList.add('is-dragging');
            });

            dropzone.addEventListener('dragleave', (event) => {
                if (!dropzone.contains(event.relatedTarget)) {
                    dropzone.classList.remove('is-dragging');
                }
            });

            dropzone.addEventListener('drop', (event) => {
                event.preventDefault();
                dropzone.classList.remove('is-dragging');
                addFiles(event.dataTransfer?.files || []);
            });

            document.getElementById('clear-files').addEventListener('click', () => {
                selectedFiles.length = 0;
                syncFileInput();
                renderFiles();
                status.textContent = 'Seleção limpa. Nenhum arquivo foi enviado.';
            });

            form.addEventListener('submit', () => {
                submitButton.disabled = true;
                submitButton.textContent = 'Enviando arquivos...';
            });
        })();
    </script>
</body>
</html>
