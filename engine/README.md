# Guia de leitura da engine Go

Comece em [main.go](main.go), que chama `run` em [app.go](app.go). Depois siga `loadConfig` em [config.go](config.go), `processReadyFiles` em [watcher.go](watcher.go) e `processFile` em [processor.go](processor.go). Para ver o que acontece do lado PHP, consulte o [contrato de integração](../docs/integracao.md).

## Responsabilidade de cada arquivo

| Arquivo | Responsabilidade |
| --- | --- |
| `main.go` | Ponto de entrada do programa. |
| `app.go` | Prepara as pastas, inicia métricas e repete as varreduras. |
| `config.go` | Lê a pasta de entrada e a quantidade de workers. |
| `watcher.go` | Encontra arquivos TXT novos ou alterados e monta o lote. |
| `processor.go` | Marca o início, lê o arquivo e envia o resultado ao Laravel. |
| `file_counter.go` | Conta linhas e bytes usando um buffer fixo. |
| `pool.go` | Executa tarefas em sequência ou distribui índices entre workers. |
| `report.go` | Envia os estados e as contagens para a API do Laravel. |
| `metrics_linux.go` / `metrics_other.go` | Publica métricas do processo no Linux e mantém a compilação em outros sistemas. |
| `cmd/gerar` e `internal/samples` | Geram lotes repetíveis para demonstrações e benchmarks. |

## Quem chama quem

```text
main.go
└── run                             app.go: prepara e mantém a engine ativa
    ├── publishMetrics              goroutine de amostragem no Linux
    └── processReadyFiles           watcher.go: descobre arquivos pendentes
        └── runBatch                pool.go: distribui índices entre workers
            └── processFile         processor.go: executa um arquivo
                ├── sendReport     report.go: pergunta se deve ler
                ├── countFile      file_counter.go: conta linhas e bytes
                └── sendReport     report.go: confirma conclusão ou falha
```

## Uma tarefa, do início ao fim

1. **Configuração e descoberta.** `loadConfig` em `config.go` usa a primeira posição da linha de comando como pasta. O padrão é `./incoming/ready`. `processReadyFiles` em `watcher.go` aceita arquivos regulares com extensão TXT, inclusive em maiúsculas. A chave do mapa local é o caminho e a versão contém tamanho e horário de modificação.
2. **Distribuição.** [runBatch](pool.go) recebe a quantidade de tarefas e uma função que conhece a lista de pendências. Um worker ou um único item usa um laço simples. Nos outros casos, `min(n, workers)` goroutines consomem um canal de inteiros sem buffer. Cada envio bloqueia até que um worker esteja disponível.
3. **Sincronização.** O produtor fecha o canal depois do último índice. Os consumidores saem do laço quando não há mais tarefas. `sync.WaitGroup.Go` registra cada goroutine e `Wait` aguarda sua conclusão. Cada índice é escrito por um único worker. A goroutine principal atualiza o mapa de versões depois dessa espera, evitando escritas concorrentes no mapa.
4. **Comunicação.** [sendReport](report.go) compartilha um cliente HTTP com timeout de cinco segundos. O token é lido antes de cada POST para aceitar a rotação no reinício do Laravel. A ausência de PROCESSING_URL ativa a execução independente. O retorno booleano de sendReport indica se a leitura deve ser pulada. Já o de processFile indica se a versão pode ser marcada como tratada.
5. **Leitura.** `countFile` em `file_counter.go` abre o TXT e usa `defer file.Close()` para garantir o fechamento. Um buffer de 65.536 bytes é reutilizado até EOF. A função conta os bytes retornados por Read antes de tratar o erro, pois uma leitura pode devolver bytes junto com EOF. Cada LF encerra uma linha. O último byte permite identificar uma linha final sem LF.
6. **Confirmação.** Um erro de leitura produz failed e é terminal se o Laravel confirmar. Um erro de comunicação deixa o item para uma nova varredura. Após reiniciar, o mapa está vazio e a resposta 204 do Laravel protege os resultados já persistidos.

| Conteúdo em bytes | Linhas | Bytes |
| --- | ---: | ---: |
| vazio | 0 | 0 |
| `a\nb` | 2 | 3 |
| `a\r\nb\r\n` | 2 | 6 |
| `\n\n` | 2 | 2 |

O consumo do buffer cresce com o número de leituras simultâneas. Quatro leituras usam 256 KiB em buffers, além dos demais custos do processo. A lista de entradas e o mapa de versões crescem com a quantidade de arquivos. O código pressupõe que cada arquivo publicado permaneça imutável.

## Métricas de processo

[metrics_linux.go](metrics_linux.go) calcula o uso de CPU pela variação do tempo de usuário e sistema dividida pelo intervalo real. Um núcleo ocupado equivale a 100%. O RSS vem de `/proc/self/statm` em páginas convertidas para bytes. O contador atômico `active` inclui o tempo de comunicação com o Laravel.

A goroutine grava uma amostra temporária por segundo e usa Rename para publicar `.engine.json`. Após cinco segundos sem atualização o Laravel indica perda de sinal. Leituras curtas podem terminar entre duas amostras. [metrics_other.go](metrics_other.go) permite compilar em outros sistemas sem publicar métricas Linux.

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

Os [testes da engine](main_test.go) simulam o servidor HTTP, falhas de entrega, reinício, CRLF e linhas maiores que o buffer. O [teste do pool](pool_test.go) verifica o limite de concorrência e se cada índice foi entregue uma vez.
