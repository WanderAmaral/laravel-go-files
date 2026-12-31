# Depois do primeiro TXT · Como chegar ao projeto completo

[Cola da live](../roteiro-live.md) · [Experimento de repetição da primeira live](retorno.md#12-faça-a-demonstração-de-idempotência)

Use estes capítulos como plano de implementação. Os links abrem a versão completa para consulta. Volte ao editor do projeto inicial para escrever uma regra por vez. A primeira live termina com um único TXT, leitura manual e uma resposta protegida contra repetição.

## Live 2 · O que acontece se o navegador enviar duas vezes?

**Abra com um defeito visível.** Na versão da primeira aula, envie `aula.txt` pelo formulário duas vezes. Mostre os dois UUIDs na pasta. O Go protege a entrega do resultado de cada arquivo. Ainda falta saber se os dois envios representam a mesma intenção.

### 13. Passe de um arquivo para um lote

1. Crie uma migration para acrescentar `batch_id` do tipo UUID, indexado e inicialmente anulável em `file_processings`. Os envios antigos já existem. Crie também `upload_requests` com `id` UUID como chave primária e `fingerprint` de 64 caracteres. Confira a [tabela de pedidos](../../dashboard/database/migrations/2026_12_19_000003_create_upload_requests.php) e a [referência para os lotes](../../dashboard/database/migrations/2026_12_19_000002_add_batch_metrics.php).
2. Rode `live exec dashboard php artisan migrate`. No Blade troque `name="file"` por `name="files[]" multiple`. No Laravel, mova a validação para [UploadRequest](../../dashboard/app/Http/Requests/UploadRequest.php). Valide a lista, cada `files.*`, a soma dos tamanhos e a chave UUID. Comece com dois TXT pequenos.
3. No JavaScript, gere uma chave com `crypto.randomUUID()` quando o usuário começar um envio. Guarde-a junto da seleção original até a resposta. Uma tentativa de novo envio do mesmo pedido reutiliza a chave. Um novo pedido intencional recebe outra.
4. Separe a lógica de disco e banco em `app/Services/UploadService.php`. O [controller](../../dashboard/app/Http/Controllers/UploadController.php) recebe o pedido, chama o serviço e devolve o identificador do lote. Só a sessão que criou o lote ganha permissão para cancelá-lo ou baixar o relatório.

**Pare e confira** se A e B geram duas linhas com o mesmo `batch_id` e dois `stored_name` distintos. O caminho de cada arquivo precisa permanecer único mesmo se os nomes originais forem iguais.

### 14. Descubra se o pedido continua igual

Implemente [UploadService::receive](../../dashboard/app/Services/UploadService.php) nesta ordem.

1. Para cada arquivo, obtenha o nome original e o SHA-256 do conteúdo. Preserve a ordem e calcule o SHA-256 do JSON dessa lista. Essa é a impressão digital do lote.
2. Dentro de uma transação, tente inserir a chave única e a impressão digital com `insertOrIgnore`. Se criou a chave, reserve as linhas dos arquivos. O índice único decide qual tentativa cria o lote mesmo que dois pedidos cheguem juntos.
3. Se a chave já existe, compare a impressão digital. Quando for a mesma, devolva o lote já criado. Se mudou, responda `409`. A chave identifica a intenção do usuário. A impressão digital permite conferir os dados dessa intenção.
4. Publique os arquivos pendentes **depois** da reserva. Na repetição, recupere apenas os que estiverem em `queued` e faltarem em `ready`. No método `publish` da referência, observe o temporário exclusivo, a segunda conferência antes do `move` e a limpeza no `finally`. Para retomar falhas de publicação, mantenha o pedido recuperável em `queued`.
5. Ao usar [um disco chamado incoming](../../dashboard/config/filesystems.php), passe a usar `ready/...` e `staging/...` dentro dele. Na aula anterior o disco `local` precisava do prefixo `incoming/`.

### 15. Construa o laboratório antes de embelezar a tela

Prepare dois arquivos pequenos com nomes diferentes. Monte um `FormData` com o `_token` do formulário, `key` e os dois `files[]`. Envie o cabeçalho `Accept: application/json` para observar os códigos HTTP sem redirecionamento. Mostre o status e o identificador que veio na resposta. Consulte o [JavaScript do laboratório](../../dashboard/public/assets/laboratory.js) e os [testes de idempotência](../../dashboard/tests/Feature/IdempotencyTest.php).

| Botão ou ação | Chave | Sequência | Resposta | Total de arquivos criados no experimento |
| --- | --- | --- | --- | ---: |
| Enviar | K1 | A, B | 201 e `replayed=false` | 2 |
| Repetir | K1 | A, B | 200 e mesmo `batch_id` | 2 |
| Inverter | K1 | B, A | 409 | 2 |
| Novo pedido | K2 | A, B | 201 e outro `batch_id` | 4 |

Faça a turma prever o resultado de mudar apenas o nome de A usando K1. O resultado é `409` porque o nome faz parte da impressão digital. Para aumentar o limite até os 100 arquivos e 100 MiB da referência, ajuste também os [limites do PHP](../../dashboard/docker/uploads.ini) no contêiner e valide o total no servidor.

## Live 3 · Como o Go descobre trabalho novo e sobrevive a uma queda?

### 16. Antes de abrir um arquivo, peça permissão

Ao executar o Go da primeira aula duas vezes, o banco continua correto, mas o TXT é lido de novo. Mostre esse custo. Acrescente o estado `processing` e passe a consultar o Laravel **antes de abrir o arquivo**.

- **Banco** — Em novas migrations adicione `started_at`, `finished_at`, `processing_time_ms`, `error_message`, `bytes_read`, `worker_id`, `workers`, `lease_until` e `attempts`. A primeira aula já criou `expected_bytes`. Consulte a [migration de reservas e eventos](../../dashboard/database/migrations/2026_12_29_000001_add_processing_leases_and_events.php) e evite criar a mesma coluna duas vezes.
- **Laravel** — Evolua [ReportRequest](../../dashboard/app/Http/Requests/ReportRequest.php) e extraia as transições para [ProcessingService](../../dashboard/app/Services/ProcessingService.php). Mantenha as decisões de reserva em transação. O controller pode trocar `__invoke` pelo método `report` se você também ajustar [a rota](../../dashboard/routes/api.php).
- **Go** — Em [report.go](../../engine/report.go) e [processor.go](../../engine/processor.go), envie um `worker_id` de 32 caracteres hexadecimais minúsculos gerado uma vez por processo e o total de `workers`, de 1 a 64. A reserva identifica a instância da engine. Várias goroutines dela compartilham o identificador.

| Momento | Dados adicionais | Comportamento esperado |
| --- | --- | --- |
| Antes da leitura | `status=processing` | `200` permite ler. `204` encerra. `423` indica reserva ativa de outra instância. |
| Durante uma leitura longa | `status=progress` e `bytes_read` | Renove por 15 segundos a reserva do dono. O Go informa progresso aproximadamente a cada 500 ms. |
| Ao completar | `status=completed`, totais e `processing_time_ms` | O mesmo dono pode repetir a mesma contagem. O primeiro tempo permanece salvo. Contagem diferente recebe `409`. |
| Se a leitura falhar | `status=failed` e `processing_time_ms` | Registre a falha e mostre uma mensagem. Uma falha de comunicação exige tratamento separado. |

**Atenção na troca do contrato.** A API da referência responde ao Go com corpo vazio em `200` e `204`. Retire o decodificador de `replayed` de `report.go` ao fazer essa mudança. O campo continua existindo no JSON de **upload**. Na configuração completa, `PROCESSING_URL` já contém `/api/processing` e o token passa a ser lido de `.engine-token` no diretório privado compartilhado. Faça a troca nos dois serviços juntos.

**Prova** — reinicie a engine com um TXT já concluído. O Laravel devolve `204` e a leitura é pulada. Experimente dois donos diferentes enquanto a reserva estiver válida. O segundo recebe `423`. Compare com os [testes de reserva](../../dashboard/tests/Feature/ProcessingLeaseTest.php).

### 17. Automatize a busca e recupere falhas

1. Mova a varredura de `main.go` para [watcher.go](../../engine/watcher.go). Execute imediatamente e depois a cada segundo. Use um mapa por caminho com tamanho e data de modificação. Uma versão já tratada pode ser ignorada até mudar.
2. Em [retry.go](../../engine/retry.go), programe novas tentativas diante de falhas transitórias. Comece com 1 segundo, depois 2, 4, 8, 16 e no máximo 30. Guarde a hora da próxima tentativa de cada arquivo para os demais continuarem funcionando. `409` e `422` precisam de correção.
3. Em [app.go](../../engine/app.go), permita sair com o cancelamento do contexto. Com o laço implementado, use `live up -d engine`, `live logs -f engine` e `live restart engine` ao editar o Go. O `go run .` do Compose da aula compila ao iniciar.
4. Passe a registrar tentativas e suas causas em `processing_events`. Se o Laravel salvar e a conexão cair, a próxima tentativa começa em `processing`. Se o arquivo já foi concluído, a resposta `204` encerra a tentativa.

**Demonstração extra no projeto completo** — com PHP, dependências e Go instalados, rode o [laboratório isolado](../laboratorio.md). O script usa dados temporários e simula a perda da confirmação. O esqueleto inicial ainda não possui esse script.

```bash
(cd ~/projetos/laravel-go-files && php scripts/laboratorio.php)
```

## Live 4 · O que o Go ganha com mais workers?

### 18. Meça a versão sequencial e depois distribua o trabalho

1. Separe a lista de arquivos pendentes da função que processa **um** arquivo. Faça a medição inicial com um worker.
2. Em [pool.go](../../engine/pool.go), crie um canal de índices e inicie no máximo `min(workers, quantidadeDeArquivos)` goroutines. Cada uma recebe um índice e processa o arquivo correspondente. Feche o canal depois do último envio e aguarde todas com `sync.WaitGroup`.
3. Cada goroutine escreve no próprio índice. Atualize o mapa compartilhado apenas depois de `Wait`. Faça um [teste do limite de concorrência](../../engine/pool_test.go).
4. Reproduza o [benchmark](../../engine/benchmark_test.go) para 1, 2, 4 e 8 workers com a mesma carga. Execute os comandos depois de implementar os testes e o benchmark no projeto inicial.

```bash
live run --rm --no-deps engine go test -race ./...
live run --rm --no-deps engine go test -run '^$' -bench . -benchmem -count=5 .
```

**O que perguntar** — “Dobrar os workers reduziu o tempo pela metade?” Compare as medições e explique a influência do disco, da CPU e do cache. O benchmark mede a parte em Go. O tempo percebido no painel inclui upload, espera e HTTP.

## Live 5 · Transforme a prova em um painel utilizável

### 19. Atualize a tela sem perder o formulário

Extraia a lista do Blade para [activity.blade.php](../../dashboard/resources/views/activity.blade.php). Crie `GET /api/activity` com [ActivityService](../../dashboard/app/Services/ActivityService.php). Em [dashboard.js](../../dashboard/public/assets/dashboard.js) atualize só a lista periodicamente. Coloque SSE depois, com vários processos PHP disponíveis e retorno à consulta periódica se a conexão cair. A configuração simples da live começa com um único servidor PHP.

### 20. Feche com uma demonstração reproduzível

- Mostre aguardando, lendo, concluído, falha e cancelamento também em texto. Separe a barra de transferência do navegador da leitura em Go.
- Só a sessão que criou o lote pode cancelar ou [baixar o relatório](../../dashboard/app/Http/Controllers/BatchReportController.php). Disponibilize o JSON depois que todos os arquivos estiverem em estado final.
- Mostre o histórico das tentativas, o laboratório, a comparação de tempos e teste a tela pelo teclado e em uma janela estreita.
- Envie os [três TXT de exemplo](../../arquivos-exemplo/). O lote deve somar **9 linhas e 237 bytes**. Repita o laboratório de A e B e confira `201 → 200 → 409`.

Para automatizar os testes do Laravel, prepare primeiro as dependências de desenvolvimento, o autoload dos testes e o SQLite em memória. Compare o [composer.json](../../dashboard/composer.json) e o [phpunit.xml](../../dashboard/phpunit.xml) com o esqueleto. O `composer install --no-dev` do primeiro ensaio prepara apenas a execução da aplicação.

Ao terminar, use o [guia da integração](../integracao.md) para acompanhar um arquivo de ponta a ponta e o [primeiro teste do projeto completo](../primeiro-teste.md) para conferir a demonstração.
