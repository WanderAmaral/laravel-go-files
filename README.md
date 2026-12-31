# Laravel Go Files

Envie arquivos TXT pelo navegador e acompanhe a contagem de linhas e bytes sem recarregar a página. O Laravel organiza os envios e salva os resultados em SQLite. Uma engine em Go lê os arquivos em paralelo, com um limite de workers configurável.

**Primeiro acesso?** Siga o [teste guiado de três arquivos](docs/primeiro-teste.md) ou abra **Como funciona** no painel.

**Vai desenvolver ao vivo?** O [roteiro da live](docs/roteiro-live.md) parte do esqueleto com Laravel, Go e Docker. Ele traz a ordem dos arquivos, os trechos para digitar e o que conferir a cada etapa.

![Painel com a contagem dos três TXT de exemplo](docs/imagens/painel.png)

## Rodar localmente

Use Docker com o plugin Docker Compose. Os contêineres incluem PHP, Composer e Go. Execute na raiz do repositório.

```bash
docker compose up -d --build --wait
docker compose ps
```

Ao atualizar uma instalação existente, [reinicie os dois serviços juntos](docs/operacao.md#atualizar-uma-instalação-existente). O Laravel executa a migração de reservas e eventos. O protocolo da engine passou a exigir a identificação da instância e a quantidade de workers.

Abra [localhost:8000](http://localhost:8000). No primeiro acesso, o Compose prepara o ambiente do Laravel, as dependências, o SQLite, as tabelas e o token da engine. A compilação inicial do Go pode demorar alguns segundos após o início do contêiner.

1. Clique em **Enviar arquivos** e depois em **Usar os 3 exemplos**. O painel prepara os três TXT de [arquivos-exemplo](arquivos-exemplo/).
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

## Laboratório de idempotência

1. Clique em **Laboratório** no topo da página. O navegador gera dois TXT pequenos e uma chave para este experimento.
2. Envie os arquivos, repita a seleção e inverta a ordem. Observe os retornos 201, 200 e 409. A tabela continua com dois arquivos no mesmo lote.
3. Consulte as tentativas no histórico. Enquanto houver arquivos pendentes, a sessão que criou o lote pode cancelá-los. Após a conclusão ou o cancelamento, ela pode baixar o relatório JSON.

Para simular uma resposta perdida e reiniciar a engine, execute o [laboratório isolado](docs/laboratorio.md) na raiz com PHP, dependências do Laravel e Go instalados localmente.

```bash
php scripts/laboratorio.php
```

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
    L -->|HTML parcial e SSE| UI
```

O mesmo arquivo aparece em dois caminhos. [UploadService](dashboard/app/Services/UploadService.php) publica em `incoming/ready`. A [engine](engine/watcher.go) vê o arquivo em `/workspace/incoming/ready` graças ao [Compose](docker-compose.yml). O [cliente HTTP em Go](engine/report.go) envia o estado e as contagens. O [ProcessingService](dashboard/app/Services/ProcessingService.php) persiste o resultado.

**Para estudar o código**, siga o [guia da integração, passo a passo](docs/integracao.md). Ele acompanha um TXT, explica os canais, o WaitGroup, a leitura em blocos, os retornos HTTP e as falhas que podem provocar outra tentativa.

## Concorrência e desempenho

A engine usa `bytes.Count` em blocos de 64 KiB. O benchmark em Go mede distribuição e leitura de oito arquivos de 10 MiB com 1, 2, 4 e 8 workers. Os arquivos podem estar no cache do sistema.

O botão **Comparar tempos** abre um gráfico com até cinco envios reais concluídos com nomes, ordem e conteúdo iguais. O tempo do lote inclui publicação, fila e comunicação com o Laravel. Para comparar duas configurações, envie os mesmos arquivos em um novo lote após alterar `ENGINE_WORKERS`. O padrão no Compose é 4.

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

O SQLite fica no diretório local do dashboard. Os TXT permanecem no volume nomeado por padrão. A [limpeza automática](docs/operacao.md#retenção-opcional-dos-txt) é opcional e mantém os registros e as chaves. Use arquivos de demonstração. A aplicação foi preparada para uso local, sem login, com a porta 8000 vinculada a 127.0.0.1 no Compose principal. Se houver um override local, use `docker compose -f docker-compose.yml` para aplicar somente a configuração principal.

- [Construção passo a passo desde o Laravel vazio](docs/README-construcao-do-zero.md)
- [Propósito e fluxo do projeto](docs/visao-do-projeto.md), [idempotência](docs/idempotencia.md) e [operação local](docs/operacao.md)
- [Mapa do Laravel](dashboard/README.md) e [guia da engine Go](engine/README.md)
- [Integração contínua](.github/workflows/ci.yml) para pushes e pull requests
- [Requisitos iniciais](docs/requisitos-mvp.md) e [diário de desenvolvimento](docs/diario-de-desenvolvimento.md)
