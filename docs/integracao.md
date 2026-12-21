# Como o Laravel e o Go processam um TXT

Imagine o arquivo `exemplo-02.txt`, com 3 linhas e 57 bytes. Para acompanhar o exemplo na aplicação, abra o dashboard, inicie `docker compose logs -f engine` e envie esse arquivo. Para seguir o código, leia as etapas abaixo na ordem.

## 1. O navegador identifica a tentativa

A [view principal](../dashboard/resources/views/dashboard.blade.php) fornece o formulário, o token CSRF e uma chave UUID. O [JavaScript](../dashboard/public/assets/dashboard.js) usa `syncFileInput` para atualizar a seleção. Ao enviar, um XMLHttpRequest transmite o formulário multipart para `POST /uploads`. A barra de transferência chegar a 100% significa que o navegador enviou os bytes. A engine ainda pode estar aguardando a próxima varredura.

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

O processo principal espera a varredura terminar e então dorme um segundo. Um novo arquivo que chega durante uma leitura demorada pode esperar o lote em curso. A [explicação do Go](../engine/README.md) detalha o controle de concorrência.

## 5. O Go pergunta ao Laravel se deve ler

```mermaid
sequenceDiagram
    participant G as Go processFile
    participant L as Laravel ProcessingService
    participant D as SQLite
    G->>L: POST processing com stored_name
    L->>D: Atualizar queued para processing
    alt Resultado final já salvo
        L-->>G: 204
    else Leitura necessária
        L-->>G: 200
        G->>G: countFile em blocos de 64 KiB
        G->>L: POST completed ou failed
        L->>D: Gravar contagens, tempo e estado final
        L-->>G: 200
    end
```

O endereço `http://dashboard:8000/api/processing` usa o DNS interno do Compose. Dentro da engine, `localhost` apontaria para a própria engine. [sendReport](../engine/report.go) lê o token privado e monta o cabeçalho Bearer. [bootstrap/app.php](../dashboard/bootstrap/app.php) registra o prefixo /api, [routes/api.php](../dashboard/routes/api.php) seleciona o controlador e [ReportRequest](../dashboard/app/Http/Requests/ReportRequest.php) valida a credencial e o JSON.

O exemplo abaixo representa o segundo POST. O UUID e o tempo são ilustrativos. O campo stored_name precisa coincidir com o primeiro POST e com o nome no volume.

```json
{
  "stored_name": "7243b090-2944-4ad4-8584-06201185f248--exemplo-02.txt",
  "status": "completed",
  "total_lines": 3,
  "total_bytes": 57,
  "processing_time_ms": 0.12
}
```

[ProcessingService::record](../dashboard/app/Services/ProcessingService.php) aceita as transições `queued → processing → completed` e `queued → processing → failed`. Um arquivo antigo presente em ready sem histórico ganha um registro ao iniciar. Um início repetido preserva started_at. Repetir um resultado idêntico preserva o horário final. Um resultado conflitante recebe 409. Token inválido recebe 401 e arquivo ausente no início recebe 404.

**Garantia de idempotência.** Se o Go perder a resposta final, a próxima varredura consulta o Laravel outra vez. Se o resultado tiver sido salvo, o 204 evita uma nova leitura. Caso contrário, o TXT pode ser lido novamente. O banco mantém um único resultado por nome armazenado. O desenho pressupõe uma instância da engine com vários workers. Duas instâncias podem ler simultaneamente um registro em processing.

## 6. O painel recebe o resultado

[ActivityService](../dashboard/app/Services/ActivityService.php) consulta SQLite e a amostra da engine. [activity.blade.php](../dashboard/resources/views/activity.blade.php) e [performance.blade.php](../dashboard/resources/views/performance.blade.php) produzem HTML parcial. O navegador solicita `GET /api/activity?batch=<uuid>` a cada 650 ms enquanto acompanha um lote em andamento e a cada dois segundos depois. Sem o parâmetro, a tabela exibe os 20 arquivos mais recentes. Os cartões superiores contam todo o histórico.

O tempo do lote vai da reserva no Laravel até o recebimento do último resultado. A taxa em MB/s divide os bytes concluídos por esse intervalo em segundos e por 1.000.000. A coluna de leitura mede apenas countFile. Somar as durações dos arquivos pode exceder o tempo do lote porque os workers trabalham simultaneamente.
