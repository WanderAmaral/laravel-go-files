# Laravel Go Files

Envie arquivos TXT pelo navegador e acompanhe a contagem de linhas e bytes sem recarregar a página. O Laravel organiza os envios e salva os resultados em SQLite. Uma engine em Go lê os arquivos em paralelo, com um limite de workers configurável.

![Resultado de um envio com três arquivos, métricas da engine e comparação de tempos](docs/imagens/painel.png)

## Rodar localmente

Use Docker com o plugin Docker Compose. Os contêineres incluem PHP, Composer e Go. Execute na raiz do repositório.

```bash
docker compose up -d --build --wait
docker compose ps
```

Abra [localhost:8000](http://localhost:8000). No primeiro acesso, o Compose prepara o ambiente do Laravel, as dependências, o SQLite, as tabelas e o token da engine. A compilação inicial do Go pode demorar alguns segundos após o início do contêiner.

1. Clique em **Enviar arquivos** e selecione os três TXT de [arquivos-exemplo](arquivos-exemplo/).
2. Confira a seleção e confirme o envio. O limite por lote é de 100 arquivos e 100 MiB no total.
3. Acompanhe a transferência e depois o processamento. O botão **Ver histórico geral** volta aos 20 registros mais recentes.

| Arquivo | Linhas | Bytes |
| --- | ---: | ---: |
| exemplo-01.txt | 2 | 61 |
| exemplo-02.txt | 3 | 57 |
| exemplo-03.txt | 4 | 119 |
| **Total** | **9** | **237** |

<details>
<summary>Ver a seleção de arquivos</summary>

![Seleção dos três arquivos de exemplo antes do envio](docs/imagens/envio.png)
</details>

## Onde Laravel e Go se encontram

```mermaid
flowchart LR
    UI[Navegador] -->|POST /uploads| L[Laravel]
    L -->|staging e depois ready| V[(Volume incoming_files)]
    V -->|TXT completos| G[Go]
    G -->|POST /api/processing| L
    G -->|.engine.json| V
    V -->|Métricas| L
    L -->|Envios e resultados| DB[(SQLite)]
    UI -->|GET /api/activity| L
    L -->|HTML parcial| UI
```

O mesmo arquivo aparece em dois caminhos. [UploadService](dashboard/app/Services/UploadService.php) publica em `incoming/ready`. A [engine](engine/watcher.go) vê o arquivo em `/workspace/incoming/ready` graças ao [Compose](docker-compose.yml). O [cliente HTTP em Go](engine/report.go) envia o estado e as contagens. O [ProcessingService](dashboard/app/Services/ProcessingService.php) persiste o resultado.

**Para estudar o código**, siga o [guia da integração, passo a passo](docs/integracao.md). Ele acompanha um TXT, explica os canais, o WaitGroup, a leitura em blocos, os retornos HTTP e as falhas que podem provocar outra tentativa.

## Concorrência e desempenho

Medições locais em Linux amd64, Intel Core i3-1115G4. Cada valor é a mediana de cinco execuções com oito arquivos de 10 MiB. Os arquivos são reutilizados e podem estar no cache do sistema.

| Workers | Tempo por lote | Aceleração |
| ---: | ---: | ---: |
| 1 | 74,29 ms | 1,00× |
| 2 | 40,49 ms | 1,83× |
| 4 | 35,15 ms | 2,11× |
| 8 | 32,46 ms | 2,29× |

O gráfico do dashboard usa essa referência fixa de leitura. O tempo de cada envio inclui também a fila e a comunicação com o Laravel. O padrão de quatro workers limita as requisições simultâneas e ficou próximo de oito neste teste.

```bash
# Alterar a concorrência neste comando
ENGINE_WORKERS=2 docker compose up -d engine

# Repetir a comparação, sem criar registros no dashboard
docker compose exec -T engine go test -run '^$' -bench . -count=5 .
```

## Verificar e encerrar

```bash
docker compose logs --tail 30 -f dashboard engine
# Ctrl+C encerra o acompanhamento dos logs
docker compose exec -T dashboard php artisan test
docker compose exec -T engine go test -race ./...
docker compose down
```

O SQLite fica no diretório local do dashboard e os TXT permanecem no volume nomeado. Use arquivos de demonstração. A aplicação foi preparada para uso local, sem login, com a porta 8000 vinculada a 127.0.0.1.

- [Construção passo a passo desde o Laravel vazio](docs/README-construcao-do-zero.md)
- [Propósito e fluxo do projeto](docs/visao-do-projeto.md), [idempotência](docs/idempotencia.md) e [operação local](docs/operacao.md)
- [Mapa do Laravel](dashboard/README.md) e [guia da engine Go](engine/README.md)
- [Integração contínua](.github/workflows/ci.yml) para pushes e pull requests
- [Requisitos iniciais](docs/requisitos-mvp.md) e [diário de desenvolvimento](docs/diario-de-desenvolvimento.md)
