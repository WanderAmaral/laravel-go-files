# Como o Laravel e o Go processam um TXT

Imagine o arquivo `exemplo-02.txt`, com 3 linhas e 57 bytes. Para acompanhar o exemplo na aplicação, abra o dashboard, inicie `docker compose logs -f engine` e envie esse arquivo. Para seguir o código, leia as etapas abaixo na ordem.

## 1. O navegador identifica a tentativa

A [view principal](../dashboard/resources/views/dashboard.blade.php) fornece o formulário, o token CSRF e uma chave UUID. O [JavaScript do formulário](../dashboard/public/assets/upload.js) usa `syncFileInput` para atualizar a seleção. Ao enviar, um XMLHttpRequest transmite o formulário multipart para `POST /uploads`. A barra de transferência chegar a 100% significa que o navegador enviou os bytes. A engine ainda pode estar aguardando a próxima varredura.

[UploadRequest](../dashboard/app/Http/Requests/UploadRequest.php) valida o lote. O cabeçalho opcional `Idempotency-Key` tem precedência sobre o campo `key`. O controlador aceita respostas JSON para o dashboard e redirecionamento para o envio HTML tradicional.

## 2. O Laravel reserva o lote no SQLite

[UploadService::receive](../dashboard/app/Services/UploadService.php) monta uma lista ordenada de nomes e hashes SHA-256 dos conteúdos. A assinatura dessa lista permite distinguir uma repetição de uma troca de arquivos.

| Identificador | O que representa | Onde aparece |
| --- | --- | --- |
| Chave UUID | Uma seleção inteira | upload_requests.id e file_processings.batch_id |
| stored_name | Um arquivo físico único, mesmo quando há nomes repetidos | SQLite, pasta ready e mensagens do Go |
| original_name | Nome escolhido pelo usuário | Tabela do dashboard |

A primeira transação reserva a chave e cria uma linha `queued` para cada arquivo. Uma restrição de chave primária resolve tentativas simultâneas. O serviço reutiliza os registros quando a assinatura coincide. Uma chave diferente permite processar de novo o mesmo conteúdo.

| POST /uploads com Accept application/json | Retorno |
| --- | --- |
| Primeira confirmação | 201, batch_id e replayed=false |
| Repetição idêntica | 200, mesmo batch_id e replayed=true |
| Chave reutilizada com nomes, ordem ou conteúdo diferentes | 409 |
| Arquivos ou chave inválidos | 422 |

A seleção mantém a chave após uma falha de rede. Recarregar a página, alterar a seleção ou iniciar outro envio gera outra chave. Sem chave informada, o servidor cria uma por solicitação.

## 3. O volume entrega o arquivo

Veja os dois blocos `volumes` no [docker-compose.yml](../docker-compose.yml) e o disco `incoming` em [filesystems.php](../dashboard/config/filesystems.php).

| Caminho relativo ao volume incoming_files | Laravel | Go |
| --- | --- | --- |
| ready/ | /var/www/html/storage/app/private/incoming/ready/ | /workspace/incoming/ready/ |
| .engine-token | Gera o segredo na inicialização | Lê antes de cada POST |
| .engine.json | Consulta a amostra | Publica uma amostra por segundo |

O método `publish` grava o TXT em `staging` e move o arquivo completo para `ready` no mesmo volume. Essa mudança de nome evita que uma leitura comece pela metade. Uma escrita condicional no SQLite serializa a verificação do destino entre tentativas concorrentes.

O sistema de arquivos e o banco têm mecanismos de persistência separados. Se um envio cair entre a reserva e a publicação, repetir o formulário com a mesma chave permite publicar os arquivos pendentes. Se o usuário abandonar a tentativa, podem sobrar registros em fila ou arquivos temporários.

## 4. O Go encontra o trabalho

O comando do Compose passa `/workspace/incoming/ready` à engine. `processReadyFiles`, em [watcher.go](../engine/watcher.go), usa `os.ReadDir`, verifica extensão, tipo, tamanho e data de modificação. Ela reúne em uma varredura arquivos de um ou mais envios. O [pool](../engine/pool.go) distribui os índices entre workers.

O processo principal aguarda o fim de cada varredura e espera um segundo antes da próxima. As novas tentativas respeitam um horário mínimo por arquivo. Um novo arquivo que chega durante uma leitura demorada pode esperar o lote em curso. A [explicação do Go](../engine/README.md) detalha o controle de concorrência.

## 5. O Go pergunta ao Laravel se deve ler

```mermaid
sequenceDiagram
    participant G as Go processFile
    participant L as Laravel ProcessingService
    participant D as SQLite
    G->>L: POST processing com stored_name, worker_id e workers
    L->>D: Verificar o estado e reservar o arquivo em uma transação
    alt Já finalizado ou cancelado
        L-->>G: 204
    else Outra instância tem a reserva
        L-->>G: 423
    else Leitura autorizada
        L-->>G: 200
        G->>G: countFile em blocos de 64 KiB
        opt Leitura demorada
            G->>L: POST progress com bytes_read
            L->>D: Atualizar progresso e renovar reserva
            L-->>G: 200 para continuar
        end
        G->>L: POST completed ou failed
        L->>D: Gravar contagens, tempo e estado final
        L-->>G: 200
    end
```

O endereço `http://dashboard:8000/api/processing` usa o DNS interno do Compose. Dentro da engine, `localhost` apontaria para a própria engine. [sendReport](../engine/report.go) lê o token privado e monta o cabeçalho Bearer. [bootstrap/app.php](../dashboard/bootstrap/app.php) registra o prefixo /api, [routes/api.php](../dashboard/routes/api.php) seleciona o controlador e [ReportRequest](../dashboard/app/Http/Requests/ReportRequest.php) valida a credencial e o JSON.

O exemplo mostra o POST final de uma leitura bem-sucedida. Cada requisição traz `stored_name` igual ao nome físico no volume, `worker_id` com os 32 caracteres hexadecimais da instância Go e `workers` com o limite configurado de 1 a 64. Os identificadores e o tempo são ilustrativos.

```json
{
  "stored_name": "7243b090-2944-4ad4-8584-06201185f248--exemplo-02.txt",
  "worker_id": "00c1e56531598ecd138dcbb9b79ad413",
  "workers": 4,
  "status": "completed",
  "total_lines": 3,
  "total_bytes": 57,
  "processing_time_ms": 0.12
}
```

[ProcessingService::record](../dashboard/app/Services/ProcessingService.php) faz a primeira escrita dentro de uma transação SQLite antes de consultar o estado. Assim, duas instâncias que encontrarem o mesmo arquivo precisam aguardar sua vez para verificar a reserva. Um TXT antigo em `ready` sem histórico ganha um registro ao iniciar.

- Um início autorizado muda `queued` para `processing` e reserva o arquivo por 15 segundos. Um início repetido preserva `started_at`. O Go envia `progress` a cada 500 ms aproximadamente, entre blocos, para renovar o prazo. Um TXT pequeno pode terminar antes do primeiro aviso.
- Só a instância com a reserva vigente pode atualizar o progresso ou gravar o primeiro resultado. Se a engine parar, outra instância pode assumir após o vencimento. O Laravel rejeita progresso ou conclusão de uma reserva perdida com 423.
- A conclusão muda o estado para `completed` ou `failed`. Se a mesma instância repetir o mesmo estado final e as mesmas contagens, o Laravel preserva a primeira duração e o horário final. Uma contagem diferente gera 409.
- O cancelamento muda itens em fila ou em leitura para `cancelled`. A próxima comunicação da engine recebe 204 e os resultados já concluídos continuam disponíveis.

**Quando a resposta se perde.** A engine espera antes de repetir `processing`. Se o Laravel já gravou o resultado, responde 204. Se ainda falta o resultado, o Go pode ler de novo desde o início. O SQLite mantém um resultado por nome armazenado. A quantidade de tentativas conta inícios aceitos, incluindo retomadas, e o histórico registra a recuperação de uma confirmação perdida quando a instância informa o motivo da repetição.

[retry.go](../engine/retry.go) agenda novas tentativas por arquivo com espera mínima de 1, 2, 4, 8, 16 e depois 30 segundos. O próximo início informa `retry_reason` com `timeout`, `network`, `auth` ou `unavailable`, conforme a falha. A espera por reserva (423) dispensa esse campo. Token inválido (401), arquivo ausente (404), limite de tempo (408), excesso de requisições (429) e falhas 5xx permitem nova tentativa. Conflito (409) e dados inválidos (422) encerram as tentativas para aquela versão na execução atual.

## 6. O painel recebe o resultado

[ActivityService](../dashboard/app/Services/ActivityService.php) consulta o SQLite e a amostra da engine. [activity.blade.php](../dashboard/resources/views/activity.blade.php) e [performance.blade.php](../dashboard/resources/views/performance.blade.php) produzem HTML parcial. Com `GET /api/activity?batch=<uuid>`, o navegador recebe os arquivos do lote e até 50 eventos recentes. Sem o parâmetro, a tabela mostra os 20 arquivos mais recentes. Na visão geral, os cartões superiores contam todo o histórico. Ao abrir um lote, o painel prioriza o resultado desse envio.

O Compose usa vários processos PHP para permitir conexões simultâneas. Durante a leitura, o navegador acompanha `GET /api/activity/stream?batch=<uuid>` com Server-Sent Events (SSE). [ActivityStreamController](../dashboard/app/Http/Controllers/ActivityStreamController.php) verifica o lote a cada 500 ms por até oito amostras e envia o HTML quando ele muda. Sem SSE ou após falha na conexão, o navegador consulta o painel a cada 650 ms enquanto o lote está em andamento. Ao final e no histórico geral, a consulta ocorre a cada dois segundos.

O tempo do lote vai da reserva no Laravel até a última confirmação. A taxa em MB/s divide os bytes concluídos por esse intervalo em segundos e por 1.000.000. A coluna de leitura desconta o tempo dos POSTs de progresso. Somar as durações dos arquivos pode exceder o tempo do lote porque os workers trabalham simultaneamente. O gráfico compara até cinco lotes concluídos com a mesma assinatura, cada um processado por uma instância com quantidade uniforme de workers.

## 7. Cancelar ou baixar o relatório

A sessão que criou o lote pode usar `POST /batches/{batch}/cancel` com token CSRF e, após a finalização, `GET /batches/{batch}/report`. O relatório JSON é gerado a partir dos resultados salvos, mantendo a ordem do envio. Um download antecipado recebe 409. Outra sessão recebe 403 mesmo que conheça a chave do lote.

Para observar uma repetição, um conflito, uma confirmação perdida e um reinício, siga o [laboratório de idempotência](laboratorio.md).
