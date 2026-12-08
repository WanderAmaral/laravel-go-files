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
                <div class="connection"><span class="connection-dot"></span>Engine Go desconectada</div>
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
                        <p class="section-caption">Os trabalhos aparecerão aqui quando a engine estiver conectada.</p>
                    </div>
                </div>
                <div class="empty-state">
                    <div class="empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10Z"/><path d="M13 3v7h7M8 15h8M8 18h5"/></svg></div>
                    <h3>Nenhuma atividade por enquanto</h3>
                    <p>Esta tela está pronta para acompanhar os trabalhos. As métricas serão preenchidas quando definirmos e conectarmos o fluxo de processamento.</p>
                    <span class="waiting-label"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>Aguardando a engine Go</span>
                </div>
            </section>

            <footer class="footer">
                <span>Laravel Go Files · Ambiente local</span>
                <a href="https://laravel.com/docs" target="_blank" rel="noreferrer">Laravel 12</a>
            </footer>
        </main>
    </div>
</body>
</html>
