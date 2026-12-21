# Diário de desenvolvimento

Este arquivo registra as mudanças feitas no projeto, os motivos e os passos para reproduzi-las. Ele servirá de roteiro para revisar as decisões e preparar os vídeos.

## Etapa 1 — Interface inicial do dashboard

**Objetivo:** criar uma tela simples para dar um ponto de partida visual ao projeto.

**Arquivos alterados/criados:**

- `dashboard/routes/web.php`: a rota `/` agora retorna a view `dashboard`, substituindo a página de boas-vindas padrão.
- `dashboard/resources/views/dashboard.blade.php`: nova tela responsiva de monitoramento, com status da engine, cartões de métricas vazios e estado sem atividade.
- `docs/diario-de-desenvolvimento.md`: registro desta etapa para orientar a reprodução e os vídeos.

**Por que:** o projeto prevê Laravel como camada de apresentação. A tela torna essa camada visível sem presumir o tipo de arquivo, a operação ou os valores das métricas. Os traços indicam que ainda não há fonte de dados conectada.

**Como reproduzir:**

1. No Laravel, apontar a rota raiz (`/`) para uma view específica do dashboard.
2. Criar a view Blade com HTML semântico e estilos responsivos básicos.
3. Mostrar estado de conexão pendente e estado vazio, sem inventar dados de processamento.
4. Abrir a aplicação local para conferir a apresentação em desktop e celular.

**Validação:** `php artisan route:list --path=/` confirmou que a rota raiz está registrada, e `git diff --check` não apontou problemas de whitespace. A validação visual no navegador ainda está pendente.

## Etapa 2 — Requisito inicial da engine

**Objetivo:** definir um primeiro processamento de arquivos que permita validar leitura de arquivos grandes e criar uma linha de base de desempenho.

**Arquivos alterados/criados:**

- `docs/requisitos-mvp.md`: registra o fluxo para leitura sequencial de arquivos `.txt`, contagem de linhas e bytes, apresentação no terminal, regras de contagem, critérios de aceite e decisões ainda pendentes.
- `docs/diario-de-desenvolvimento.md`: registra esta etapa e como reproduzir a definição do requisito.

**Por que:** antes de implementar a engine, precisamos saber o que significa processar um arquivo e quais resultados comparar. A primeira versão será sequencial para fornecer uma referência mensurável antes da concorrência.

**Como reproduzir:**

1. Definir a entrada como arquivos `.txt` em uma pasta.
2. Descrever o percurso da entrada até a leitura em fluxo e a saída no terminal.
3. Especificar o que conta como linha e como medir bytes para eliminar ambiguidades.
4. Registrar os critérios de aceite e separar as escolhas que ainda precisam ser feitas.
5. Consultar `docs/requisitos-mvp.md` antes de iniciar a implementação.

**Validação:** revisão documental concluída. Nenhum código da engine foi implementado nesta etapa; as decisões em aberto estão listadas no requisito.

## Etapa 3 — Entrada local de arquivos no dashboard

**Objetivo:** permitir selecionar arquivos `.txt` pela interface e conferir a seleção antes de definir como o dashboard e a engine vão se comunicar.

**Arquivos alterados:**

- `dashboard/resources/views/dashboard.blade.php`: adiciona seleção múltipla pelo explorador de arquivos, área de arrastar e soltar, lista com tamanho dos arquivos e ações para remover um arquivo ou limpar a seleção.
- `docs/diario-de-desenvolvimento.md`: registra o escopo e o limite desta etapa.

**Por que:** a interface pode começar a receber arquivos enquanto o fluxo de envio, armazenamento e processamento ainda está em definição.

**Limite desta etapa:** a seleção existe somente na memória da página; nenhum arquivo é enviado ao servidor, salvo ou processado. A entrada aceita `.txt`, em linha com o requisito inicial da engine. O mecanismo de integração fica para uma etapa posterior.

## Etapa 4 — Upload e leitura pela engine Go

**Objetivo:** fazer um arquivo `.txt` selecionado no dashboard chegar à engine e produzir as contagens de linhas e bytes nos logs.

**Arquivos alterados/criados:**

- `dashboard/routes/web.php` e `dashboard/app/Http/Controllers/UploadController.php`: recebem múltiplos `.txt`, limitam cada envio a 100 MB e movem arquivos concluídos de `staging` para `ready`.
- `dashboard/config/filesystems.php` e `dashboard/docker/uploads.ini`: definem o disco de entrada e os limites de upload do PHP.
- `dashboard/resources/views/dashboard.blade.php`: envia a seleção e mostra confirmação ou erros.
- `docker-compose.yml`: monta o mesmo volume nos contêineres `dashboard` e `engine`.
- `engine/main.go`: observa a pasta `ready`, lê arquivos em sequência com buffer fixo de 64 KiB e imprime linhas e bytes, sem remover os arquivos.
- `docs/requisitos-mvp.md`: atualiza o fluxo e registra os limites conhecidos desta primeira integração.

**Como reproduzir:** subir os contêineres com `docker compose up --build`, abrir `http://localhost:8000`, selecionar e enviar arquivos `.txt`, e acompanhar `docker compose logs -f engine`.

**Limites desta etapa:** as contagens aparecem nos logs, não no dashboard. A engine guarda os arquivos processados apenas em memória; se o contêiner reiniciar, arquivos que continuam na pasta serão lidos novamente.

**Validação:** `docker compose config --quiet` passou. A engine compilou com Go 1.26.2 e uma amostra de duas linhas produziu `linhas=2 bytes=19`. A execução dos contêineres Laravel e Go juntos ainda precisa ser feita no ambiente com acesso ao daemon Docker.

## 19/12/2026 — Histórico de processamento no dashboard

Após o MVP de leitura sequencial, o Laravel registra cada envio no SQLite antes de publicar o arquivo em `ready`. A engine comunica o início e o resultado pelo endpoint `POST /api/processing`. O Compose cria um token aleatório no volume privado ao iniciar o dashboard. Sem `PROCESSING_URL`, a engine continua funcionando localmente apenas com logs.

O painel consulta `GET /api/activity` a cada dois segundos. Os indicadores abrangem todo o histórico e a tabela mostra os 20 registros mais recentes. O tempo em milissegundos mede só a leitura. Arquivos pequenos podem passar de enfileirados a concluídos entre duas consultas.

O nome armazenado identifica cada envio. Arquivos antigos em `ready` entram no histórico na primeira leitura. A API responde com 204 para registros concluídos ou com falha, evitando reprocessamento após reinício. Um novo envio do mesmo arquivo cria outro registro. Se a API estiver indisponível, a engine tenta novamente na próxima varredura e pode repetir a leitura se não conseguiu salvar o resultado.

Para atualizar uma instalação existente, execute `docker compose up -d` e acesse http://localhost:8000. Para testar, execute `docker compose exec dashboard php artisan test` e `docker compose exec engine go test ./...`.

## 19/12/2026 — Referência de desempenho sequencial

Para gerar um lote para envio manual pelo dashboard, execute na raiz do projeto com Go instalado.

```bash
(cd engine && go run ./cmd/gerar -destino ../arquivos-exemplo -arquivos 8 -mib 10)
```

Cada execução cria uma pasta exclusiva `lote-*` ignorada pelo Git. Cada arquivo tem 81.920 linhas de 128 bytes incluindo LF. O lote soma 655.360 linhas e 83.886.080 bytes. Se mudar os parâmetros, observe o limite total de 100 MiB por envio.

Para repetir os testes e a medição no contêiner em execução, use os comandos abaixo.

```bash
docker compose exec -T engine go test ./...
docker compose exec -T engine go test -run '^$' -bench BenchmarkSequential -count=5 -benchtime=1s .
```

Cada operação abre, lê e verifica oito arquivos de 10 MiB em sequência com a função `countFile`. O benchmark gera seus próprios arquivos temporários antes da medição e reutiliza o lote nas iterações. A leitura pode aproveitar o cache do sistema operacional. Upload, espera pela varredura da pasta, API e SQLite ficam fora da medição.

No Intel Core i3-1115G4 em Docker Linux amd64, os tempos médios por lote em cinco execuções foram 79,18, 85,91, 78,58, 71,69 e 70,50 ms. A mediana foi 78,58 ms por lote e 1.067,50 MB/s. O Go registrou 24 alocações e 1.472 bytes alocados no heap por lote. Para comparar com um worker pool, repetir as duas versões na mesma máquina com o mesmo lote e condições de carga semelhantes.

## 19/12/2026 — Processamento concorrente por arquivo

A cada varredura a engine monta um lote de arquivos pendentes. Um canal distribui índices entre goroutines. Cada goroutine envia o início, conta linhas e bytes e comunica o resultado. O WaitGroup garante que a atualização do mapa de arquivos processados ocorra depois que todos os workers terminam. Uma falha de comunicação deixa o arquivo pendente para a próxima varredura. A ordem de conclusão pode variar.

O Compose usa 4 workers por padrão. Para trocar, execute na raiz do projeto, por exemplo, `ENGINE_WORKERS=2 docker compose up -d engine`. Para persistir, defina ENGINE_WORKERS no .env da raiz do projeto. O intervalo permitido é de 1 a 64. Com 1 a leitura é sequencial, também o padrão ao executar Go diretamente sem a variável.

| Workers | Mediana por lote de 80 MiB | Aceleração |
| --- | ---: | ---: |
| 1 | 74,29 ms | 1,00× |
| 2 | 40,49 ms | 1,83× |
| 4 | 35,15 ms | 2,11× |
| 8 | 32,46 ms | 2,29× |

Cinco medições por configuração no mesmo contêiner. A comparação inclui distribuição e leitura de oito arquivos de 10 MiB com possível cache do sistema. O tempo total de upload, comunicação HTTP e persistência precisa ser medido separadamente. A diferença de cerca de 2,7 ms entre 4 e 8 motivou a escolha de 4 para limitar as requisições simultâneas ao servidor local.

Para reproduzir, execute os comandos separadamente na raiz do projeto.

```bash
docker compose exec -T engine go test -run '^$' -bench . -count=5 .
(cd engine && go test -race -count=5 ./... && go vet ./...)
```

## 19/12/2026 — Dashboard de desempenho

O botão **Enviar arquivos** abre o formulário. O painel atualiza a cada dois segundos e mantém o histórico de 20 arquivos. Cada novo envio recebe um UUID compartilhado pelos arquivos do lote. A migração mantém os registros antigos sem atribuir agrupamentos fictícios.

O tempo do último envio começa no Laravel após a validação e termina quando o servidor recebe o último resultado. Inclui publicação, espera pela engine e comunicação, excluindo a transferência inicial pelo navegador. A velocidade divide os bytes concluídos pelo tempo decorrido em segundos e por 1.000.000. Arquivos com falha também contam como finalizados. O gráfico usa as medianas fixas da seção anterior para comparar apenas a leitura.

No Linux, a engine publica uma amostra por segundo em `.engine.json` no volume privado, usando substituição atômica. CPU de 100% corresponde a um núcleo. RSS mede a memória residente do processo Go. Workers ocupados incluem comunicação com a API e leitura. Trabalhos curtos podem terminar entre amostras. Após cinco segundos sem dados recentes o painel indica perda de sinal.

Para atualizar uma instalação existente com os contêineres já iniciados, execute `docker compose exec dashboard php artisan migrate` e `docker compose restart engine`. Em uma instalação nova use `docker compose up -d --build`.

## 19/12/2026 — Envios idempotentes e acompanhamento sem recarregar

O formulário usa XMLHttpRequest para mostrar a transferência e manter os arquivos selecionados em caso de erro de rede. Após a confirmação, o painel consulta `GET /api/activity?batch=<uuid>` a cada 650 ms enquanto o lote está em andamento. A tabela lista todos os arquivos desse lote. Os indicadores superiores continuam globais. **Ver histórico geral** restaura os últimos 20 registros.

O cliente envia um UUID no campo `key` de `POST /uploads`. A API também aceita o cabeçalho `Idempotency-Key`, que tem precedência. Clientes sem chave geram um novo envio por requisição. Com `Accept: application/json`, a criação retorna 201 e uma repetição retorna 200 com o mesmo `batch_id`. Nomes, ordem e conteúdo compõem a assinatura do lote. A mesma chave com assinatura diferente retorna 409. O SQLite reserva o lote e os registros em uma transação. Uma nova tentativa pode publicar arquivos pendentes após interrupção. A engine pode repetir uma leitura após uma falha de comunicação, mas o resultado final permanece único.

A chave da seleção dura enquanto a página permanece aberta e a seleção não muda. Selecionar de novo inicia outro lote. As chaves persistem na tabela `upload_requests` até o reset da base. A idempotência protege o registro e a publicação do lote. Uma tentativa repetida ainda transfere os arquivos para validar a assinatura.

Validação em ambiente isolado com Chrome, Go e SQLite. Simulamos perda de confirmação no navegador e dois POST simultâneos em processos PHP separados. Cada cenário gerou um único registro e uma única leitura. Testes automatizados em `dashboard/tests/Feature/IdempotencyTest.php`.

## 19/12/2026 — Organização e documentação

A validação passou para UploadRequest e ReportRequest. UploadService publica os arquivos, ProcessingService registra os retornos do Go e ActivityService consulta o histórico e as métricas. CSS e JavaScript saíram da view e ficam em dashboard/public/assets.

A porta do painel foi limitada ao computador local. O Compose agora espera a resposta de /up antes de iniciar a engine. O workflow na raiz executa testes e verificações em pushes e pull requests.

Em um ambiente isolado, um envio pelo Chrome dos três TXT de exemplo retornou 9 linhas e 237 bytes. O [guia de integração](integracao.md) detalha os pontos em que os dois serviços se comunicam.

## 21/12/2026 — Mapa do fluxo e refatoração da engine

**Objetivo:** tornar o caminho de execução mais fácil de acompanhar durante o aprendizado de Go e explicar o resultado do processamento e a idempotência.

**Arquivos Go alterados/criados:**

- `engine/main.go`: ficou como ponto de entrada pequeno.
- `engine/app.go`: passou a concentrar o ciclo de vida da aplicação e as varreduras.
- `engine/config.go`: passou a ler a pasta de entrada e `ENGINE_WORKERS`.
- `engine/watcher.go`: passou a descobrir arquivos pendentes e preparar o lote.
- `engine/processor.go`: passou a executar o fluxo de um arquivo e contar trabalhos ativos.
- `engine/file_counter.go`: passou a conter a leitura em blocos e a contagem de linhas/bytes.
- `engine/README.md`: atualizado com mapa de arquivos e caminho das chamadas.

**Documentação alterada/criada:**

- `docs/visao-do-projeto.md`: explica que o projeto observa processamento real e apresenta os resultados, embora não transforme os TXT.
- `docs/idempotencia.md`: explica a chave do lote, o relatório por arquivo, as repetições seguras e os limites atuais.
- `README.md`: ganhou links para os guias de propósito, idempotência e operação.
- `docs/diario-de-desenvolvimento.md`: registra esta etapa.

**Por que:** a engine concentrava descoberta, coordenação, processamento e leitura no mesmo arquivo. Separar por responsabilidade permite estudar uma parte de cada vez mantendo as funções dentro do mesmo pacote Go, sem acrescentar dependências nem mudar o fluxo de processamento.

**Como reproduzir:**

1. Começar em `engine/main.go` e seguir `run` em `engine/app.go`.
2. Ver a leitura de opções em `engine/config.go`.
3. Seguir a descoberta em `engine/watcher.go`, a distribuição em `engine/pool.go` e a execução em `engine/processor.go`.
4. Abrir `engine/file_counter.go` para estudar a leitura em blocos.
5. Ler `docs/visao-do-projeto.md` e `docs/idempotencia.md` para ligar o código ao fluxo visível no Laravel.

**Validação:** `gofmt` foi aplicado e `go build ./...` compilou todos os pacotes Go. `git diff --check` não apontou problemas de whitespace. A suíte de testes existente não foi executada nesta etapa.
