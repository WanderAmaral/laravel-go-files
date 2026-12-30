# Guia de leitura da engine Go

Comece em [main.go](main.go), que chama `run` em [app.go](app.go). Depois siga `loadConfig` em [config.go](config.go), `processReadyFiles` em [watcher.go](watcher.go) e `processFile` em [processor.go](processor.go). Para ver o que acontece do lado PHP, consulte o [contrato de integração](../docs/integracao.md).

## Responsabilidade de cada arquivo

| Arquivo | Responsabilidade |
| --- | --- |
| `main.go` | Cria o contexto que recebe Ctrl+C e SIGTERM. |
| `app.go` | Prepara as pastas, inicia métricas e repete as varreduras. |
| `config.go` | Lê pasta, workers e URL e gera um identificador por execução. |
| `watcher.go` | Seleciona arquivos novos, alterados ou com nova tentativa vencida. |
| `processor.go` | Marca o início, lê o arquivo e envia o resultado ao Laravel. |
| `file_counter.go` | Conta linhas e bytes usando um buffer fixo. |
| `pool.go` | Executa tarefas em sequência ou distribui índices entre workers. |
| `report.go` | Envia os estados e as contagens para a API do Laravel. |
| `retry.go` | Classifica falhas e calcula quanto esperar por arquivo. |
| `metrics_linux.go` / `metrics_other.go` | Publica métricas do processo no Linux e mantém a compilação em outros sistemas. |
| `cmd/gerar` e `internal/samples` | Geram lotes repetíveis para demonstrações e benchmarks. |

## Quem chama quem

```text
main.go
└── run                             app.go: prepara e mantém a engine ativa
    ├── publishMetrics              goroutine de amostragem no Linux
    └── processReadyFiles           watcher.go: descobre arquivos pendentes
        └── runBatch                pool.go: distribui índices entre workers
            └── tryFile                 watcher.go: agenda nova tentativa se necessário
                └── processFile         processor.go: executa um arquivo
                    ├── sendReport      solicita a reserva ao Laravel
                    ├── countFile       conta linhas e bytes
                    │   └── sendReport  informa progresso em leituras longas
                    └── sendReport      confirma conclusão ou falha
```

## Uma tarefa, do início ao fim

1. **Configuração e descoberta.** `loadConfig` em `config.go` usa a primeira posição da linha de comando como pasta. O padrão é `./incoming/ready`. `processReadyFiles` em `watcher.go` aceita arquivos regulares com extensão TXT, inclusive em maiúsculas. A chave do mapa local é o caminho e a versão contém tamanho e horário de modificação.
2. **Distribuição.** [runBatch](pool.go) recebe a quantidade de tarefas e uma função que conhece a lista de pendências. Um worker ou um único item usa um laço simples. Nos outros casos, `min(n, workers)` goroutines consomem um canal de inteiros sem buffer. Cada envio bloqueia até que um worker esteja disponível.
3. **Sincronização.** O produtor fecha o canal depois do último índice. Os consumidores saem do laço quando não há mais tarefas. `sync.WaitGroup.Go` registra cada goroutine e `Wait` aguarda sua conclusão. Cada índice é escrito por um único worker. A goroutine principal atualiza o mapa de versões depois dessa espera, evitando escritas concorrentes no mapa.
4. **Reserva.** [sendReport](report.go) envia `processing` com o nome armazenado, o identificador da instância e o número de workers. HTTP 200 autoriza a leitura por 15 segundos, 204 indica que o arquivo já está finalizado ou cancelado e 423 indica que a engine deve aguardar. Todas as goroutines desta execução compartilham o mesmo `worker_id`. O cliente HTTP tem limite de cinco segundos e lê o token antes de cada POST. Sem `PROCESSING_URL`, a engine trabalha apenas com os arquivos e os logs locais.
5. **Leitura.** [countFile](file_counter.go) reutiliza um buffer de 64 KiB. Primeiro processa os bytes retornados por `Read`, depois verifica o erro, pois a última leitura pode retornar bytes junto com `io.EOF`. A chamada `bytes.Count` conta os caracteres LF apenas na parte preenchida do buffer. Se o arquivo termina sem LF, o trecho final também conta como uma linha.
6. **Progresso.** Ao terminar um bloco, [processFile](processor.go) verifica se já passaram 500 ms desde o início ou o último envio. Se necessário, envia `progress` com os bytes lidos e renova a reserva. A resposta 204 interrompe a leitura. Arquivos pequenos podem terminar antes do primeiro aviso. A duração da leitura exclui o tempo gasto nesses POSTs.
7. **Confirmação.** A engine envia `completed` ou `failed`. Se a confirmação se perder, a tentativa seguinte começa por `processing`. O Laravel responde 204 se já gravou o resultado. Caso contrário, uma nova leitura começa do primeiro byte.

| Conteúdo em bytes | Linhas | Bytes |
| --- | ---: | ---: |
| vazio | 0 | 0 |
| `a\nb` | 2 | 3 |
| `a\r\nb\r\n` | 2 | 6 |
| `\n\n` | 2 | 2 |

O consumo do buffer cresce com o número de leituras simultâneas. Quatro leituras usam 256 KiB em buffers, além dos demais custos do processo. A lista de entradas e o mapa de versões crescem com a quantidade de arquivos. O código pressupõe que cada arquivo publicado permaneça imutável.

## Falhas e encerramento

[retry.go](retry.go) calcula a espera mínima de cada arquivo em segundos. A sequência é 1, 2, 4, 8, 16 e depois 30. O worker fica livre para outro TXT. [watcher.go](watcher.go) consulta o horário agendado em cada varredura e remove do mapa os caminhos que desapareceram.

- Falhas de rede, de token e respostas 401, 404, 408, 429 e 5xx permitem nova tentativa. O próximo `processing` leva a causa em `retry_reason`.
- O código 423 também leva a uma espera. Uma reserva em disputa pode ficar disponível quando o prazo vencer.
- Erros como 409 e 422 ficam registrados no log e encerram as tentativas para essa versão do arquivo na execução atual.

Ctrl+C e SIGTERM cancelam o contexto usado pelo pool, pelas requisições HTTP, pela leitura entre blocos e pelas métricas. A engine espera as goroutines saírem. Uma reserva interrompida pode ser retomada após expirar. O cancelamento de um lote no painel, por sua vez, grava o estado final `cancelled` no Laravel.

## Métricas de processo

[metrics_linux.go](metrics_linux.go) calcula o uso de CPU pela variação do tempo de usuário e sistema dividida pelo intervalo real. Um núcleo ocupado equivale a 100%. O RSS vem de `/proc/self/statm` em páginas convertidas para bytes. O contador atômico `active` inclui o tempo de comunicação com o Laravel.

Cada instância grava uma amostra por segundo em um arquivo temporário próprio e usa `os.Rename` para publicar `.engine.json`. O painel mostra a última amostra publicada por uma das instâncias. Após cinco segundos sem atualização o Laravel indica perda de sinal. Leituras curtas podem terminar entre duas amostras. [metrics_other.go](metrics_other.go) permite compilar em outros sistemas sem publicar métricas Linux.

## Experimentos

Com Go compatível com [go.mod](go.mod), execute dentro de engine.

```bash
# Ler os exemplos originais sem usar o Laravel. Encerre com Ctrl+C.
go run . ../arquivos-exemplo

# Criar uma nova pasta de 80 MiB para enviar pelo dashboard.
go run ./cmd/gerar -destino ../arquivos-exemplo -arquivos 8 -mib 10

go vet ./...
go test -race ./...
go test -run '^$' -bench . -count=5 .
```

[cmd/gerar](cmd/gerar/main.go) recebe os parâmetros e [internal/samples](internal/samples/samples.go) escreve linhas de 128 bytes. O [benchmark](benchmark_test.go) cria seu próprio lote temporário antes do trecho cronometrado. Ele mede distribuição, leitura e conferência de contagens. Upload, HTTP e SQLite ficam fora da medição.

O [laboratório de idempotência](../docs/laboratorio.md) executa os dois serviços reais em um ambiente isolado. Os [testes de repetição](retry_test.go) conferem os intervalos e a classificação das falhas. Os [testes da engine](main_test.go) simulam o servidor HTTP, falhas de entrega, reinício, CRLF e linhas maiores que o buffer. O [teste do pool](pool_test.go) verifica o limite de concorrência e se cada índice foi entregue uma vez.
