# Guia de leitura da engine Go

Comece em [main.go](main.go) e acompanhe uma chamada a `processReadyFiles`. Para ver o que acontece do lado PHP, consulte o [contrato de integração](../docs/integracao.md).

## Quem chama quem

```text
main
├── publishMetrics                 goroutine de amostragem no Linux
└── processReadyFiles              descobre as versões pendentes
    └── runBatch                   distribui índices de arquivos
        └── processFile            executa uma tarefa
            ├── sendReport         pergunta se deve ler
            ├── countFile          conta linhas e bytes
            └── sendReport         confirma conclusão ou falha
```

## Uma tarefa, do início ao fim

1. **Descoberta.** A primeira posição de `os.Args` depois do executável define a pasta. O padrão é `./incoming/ready`. A engine aceita arquivos regulares com extensão TXT, inclusive em maiúsculas. A chave do mapa local é o caminho e a versão contém tamanho e horário de modificação.
2. **Distribuição.** [runBatch](pool.go) recebe a quantidade de tarefas e uma função que conhece a lista de pendências. Um worker ou um único item usa um laço simples. Nos outros casos, `min(n, workers)` goroutines consomem um canal de inteiros sem buffer. Cada envio bloqueia até que um worker esteja disponível.
3. **Sincronização.** O produtor fecha o canal depois do último índice. Os consumidores saem do laço quando não há mais tarefas. `sync.WaitGroup.Go` registra cada goroutine e `Wait` aguarda sua conclusão. Cada índice é escrito por um único worker. A goroutine principal atualiza o mapa de versões depois dessa espera, evitando escritas concorrentes no mapa.
4. **Comunicação.** [sendReport](report.go) compartilha um cliente HTTP com timeout de cinco segundos. O token é lido antes de cada POST para aceitar a rotação no reinício do Laravel. A ausência de PROCESSING_URL ativa a execução independente. O retorno booleano de sendReport indica se a leitura deve ser pulada. Já o de processFile indica se a versão pode ser marcada como tratada.
5. **Leitura.** `countFile` abre o TXT e usa `defer file.Close()` para garantir o fechamento. Um buffer de 65.536 bytes é reutilizado até EOF. A função conta os bytes retornados por Read antes de tratar o erro, pois uma leitura pode devolver bytes junto com EOF. Cada LF encerra uma linha. O último byte permite identificar uma linha final sem LF.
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
