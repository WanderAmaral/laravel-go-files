# Dashboard Laravel

O dashboard recebe uploads, registra estados no SQLite e entrega HTML atualizado ao navegador. A [instalação com Docker](../README.md) inicia também a [engine Go](../engine/README.md).

## Onde encontrar cada responsabilidade

| Entrada | Caminho no código |
| --- | --- |
| GET / | [Rotas web](routes/web.php) e [dashboard.blade.php](resources/views/dashboard.blade.php) |
| POST /uploads | [UploadRequest](app/Http/Requests/UploadRequest.php), [UploadController](app/Http/Controllers/UploadController.php) e [UploadService](app/Services/UploadService.php) |
| POST /api/processing | [Rotas da API](routes/api.php), [ReportRequest](app/Http/Requests/ReportRequest.php), [ProcessingController](app/Http/Controllers/ProcessingController.php) e [ProcessingService](app/Services/ProcessingService.php) |
| GET /api/activity | [ActivityService](app/Services/ActivityService.php), [atividade](resources/views/activity.blade.php) e [desempenho](resources/views/performance.blade.php) |
| GET /api/activity/stream | [Atualização por SSE](app/Http/Controllers/ActivityStreamController.php) durante a leitura de um lote |
| POST /batches/{batch}/cancel | [ProcessingController](app/Http/Controllers/ProcessingController.php) e [ProcessingService](app/Services/ProcessingService.php) |
| GET /batches/{batch}/report | [BatchReportController](app/Http/Controllers/BatchReportController.php) gera o relatório JSON no download |
| Laboratório | [Painel do experimento](resources/views/laboratory.blade.php) e [requisições reais](public/assets/laboratory.js) |
| Retenção dos TXT | [Comando files:prune e agendamento](routes/console.php) e [configuração](config/processing.php) |
| Discos e arquivos | [config/filesystems.php](config/filesystems.php) e [volume do Compose](../docker-compose.yml) |
| Interação no navegador | [JavaScript](public/assets/dashboard.js) e [CSS](public/assets/dashboard.css) servidos diretamente pelo Laravel |

Os Form Requests validam entradas antes dos controladores. Os controladores escolhem a resposta HTTP. Os serviços cuidam da reserva e publicação dos arquivos, das transições de estado e da consulta do painel. Veja o [passo a passo da integração](../docs/integracao.md).

## Como ler o painel

Em **Como funciona**, veja o que cada serviço faz. Clique em **Enviar arquivos**, depois em **Usar os 3 exemplos** e confirme. O [formulário de envio](resources/views/upload.blade.php) usa [upload.js](public/assets/upload.js) para preparar os arquivos, validar a seleção e acompanhar a transferência. Os exemplos ficam em [public/assets/examples](public/assets/examples).

A visão geral mostra os totais do histórico. Use a busca e o filtro de status nos 20 arquivos recentes ou nos arquivos do lote selecionado. A lista exibe seis arquivos por página.

Clique no identificador de um lote para ver seus arquivos, o progresso, as tentativas e até 50 eventos recentes. Uma leitura curta pode terminar antes da primeira amostra de progresso. A sessão que criou o lote pode cancelar os arquivos pendentes ou em processamento. Quando todos atingem um estado final, essa sessão pode baixar o relatório JSON. Repetir um envio em outra sessão mantém as permissões originais.

O botão **Comparar tempos** mostra até cinco envios concluídos com a mesma assinatura. Para experimentar, envie os mesmos arquivos na mesma ordem, com uma nova chave e outro valor de `ENGINE_WORKERS`. O tempo total inclui espera pela engine e comunicação com o Laravel. A coluna **Leitura (ms)** mede o trabalho em cada arquivo.

O navegador acompanha o lote ativo por eventos enviados pelo servidor (SSE) quando há vários processos PHP disponíveis. Se a conexão falhar, volta às consultas periódicas. O histórico geral usa consultas a cada dois segundos.

## Persistência

As [migrações](database/migrations/) criam a estrutura padrão do framework e quatro mudanças específicas da aplicação.

| Migração | Objetivo |
| --- | --- |
| 000001_create_file_processings | Uma linha por arquivo, nome armazenado único, estado, contagens, duração e erro |
| 000002_add_batch_metrics | Agrupa um envio por batch_id e mede seu intervalo em milissegundos |
| 000003_create_upload_requests | Mantém a associação entre chave de idempotência e assinatura do lote |
| [2026_12_29_000001_add_processing_leases_and_events](database/migrations/2026_12_29_000001_add_processing_leases_and_events.php) | Tamanho esperado, progresso, reserva da engine, tentativas e tabela de eventos |

O serviço consulta a maior data de confirmação do lote e a menor data de início. Arquivos anteriores à medição por lote podem ter batch_id nulo. Eles continuam nos indicadores gerais. O Go não precisa de acesso ao SQLite.

## Testes

Execute `docker compose exec -T dashboard php artisan test` na raiz. O [phpunit.xml](phpunit.xml) seleciona SQLite em memória. Os testes de envio usam um disco simulado.

- [ProcessingTest](tests/Feature/ProcessingTest.php) cobre autenticação, falha de leitura, retomada e métricas.
- [IdempotencyTest](tests/Feature/IdempotencyTest.php) cobre reenvio, conflito, publicação parcial e repetição do resultado.
- [ProcessingLeaseTest](tests/Feature/ProcessingLeaseTest.php) cobre disputa entre instâncias, expiração, retomada e cancelamento.
- [DashboardTest](tests/Feature/DashboardTest.php) cobre relatório, comparação, SSE e limpeza de TXT antigos.

O [laboratório](../docs/laboratorio.md) mostra como simular uma confirmação perdida com Laravel e Go reais em um ambiente isolado.
