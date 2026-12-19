# Dashboard Laravel

O dashboard recebe uploads, registra estados no SQLite e entrega HTML atualizado ao navegador. A [instalação com Docker](../README.md) inicia também a [engine Go](../engine/README.md).

## Onde encontrar cada responsabilidade

| Entrada | Caminho no código |
| --- | --- |
| GET / | [Rotas web](routes/web.php) e [dashboard.blade.php](resources/views/dashboard.blade.php) |
| POST /uploads | [UploadRequest](app/Http/Requests/UploadRequest.php), [UploadController](app/Http/Controllers/UploadController.php) e [UploadService](app/Services/UploadService.php) |
| POST /api/processing | [Rotas da API](routes/api.php), [ReportRequest](app/Http/Requests/ReportRequest.php), [ProcessingController](app/Http/Controllers/ProcessingController.php) e [ProcessingService](app/Services/ProcessingService.php) |
| GET /api/activity | [ActivityService](app/Services/ActivityService.php), [atividade](resources/views/activity.blade.php) e [desempenho](resources/views/performance.blade.php) |
| Discos e arquivos | [config/filesystems.php](config/filesystems.php) e [volume do Compose](../docker-compose.yml) |
| Interação no navegador | [JavaScript](public/assets/dashboard.js) e [CSS](public/assets/dashboard.css) servidos diretamente pelo Laravel |

Os Form Requests validam entradas antes dos controladores. Os controladores escolhem a resposta HTTP. Os serviços cuidam da reserva e publicação dos arquivos, das transições de estado e da consulta do painel. Veja o [passo a passo da integração](../docs/integracao.md).

## Persistência

As [migrações](database/migrations/) criam a estrutura padrão do framework e três mudanças específicas da aplicação.

| Migração | Objetivo |
| --- | --- |
| 000001_create_file_processings | Uma linha por arquivo, nome armazenado único, estado, contagens, duração e erro |
| 000002_add_batch_metrics | Agrupa um envio por batch_id e mede seu intervalo em milissegundos |
| 000003_create_upload_requests | Mantém a associação entre chave de idempotência e assinatura do lote |

O serviço consulta a maior data de confirmação do lote e a menor data de início. Arquivos anteriores à medição por lote podem ter batch_id nulo. Eles continuam nos indicadores gerais. O Go não precisa de acesso ao SQLite.

## Testes

Execute `docker compose exec -T dashboard php artisan test` na raiz. O [phpunit.xml](phpunit.xml) seleciona SQLite em memória. Os testes de envio usam um disco simulado.

- [ProcessingTest](tests/Feature/ProcessingTest.php) cobre autenticação, falha de leitura, retomada e métricas.
- [IdempotencyTest](tests/Feature/IdempotencyTest.php) cobre reenvio, conflito, publicação parcial e repetição do resultado.
