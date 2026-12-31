# Construir o Laravel Go Files do zero

Já tem o Laravel, o Go e os dois contêineres no Linux? Abra o [roteiro da live](roteiro-live.md) para começar diretamente pelo formulário e chegar ao primeiro resultado idempotente.

Este guia serve como roteiro de gravação para reconstruir o projeto em etapas. Ele mostra os comandos de criação e aponta os arquivos onde entra a lógica. Comandos como `php artisan make:controller` criam o esqueleto da classe; a lógica específica do projeto é escrita depois, nos arquivos indicados.

O guia assume Windows com PowerShell e uma pasta de destino nova. A versão Laravel fica fixada em 12 para corresponder ao projeto atual.

## O que o projeto demonstra

1. O navegador envia arquivos TXT ao Laravel.
2. O Laravel valida e publica os arquivos numa pasta compartilhada.
3. A engine Go encontra cada TXT e conta linhas e bytes.
4. Go envia o estado e o resultado por HTTP ao Laravel.
5. Laravel grava os resultados no SQLite e o dashboard os apresenta.

A engine preserva os TXT e comunica início, progresso e resultado à API do Laravel. O dashboard acompanha o processamento e gera um relatório JSON para download. A retenção de TXT é opcional e vem desligada.

## 0. Conferir as ferramentas

Abra o PowerShell e verifique as ferramentas. Para criar Laravel localmente, use PHP 8.2 ou superior e Composer 2. Para o restante, use Go 1.26.2 e Docker Engine com Compose v2.

```powershell
php --version
php -m | Select-String 'pdo_sqlite|mbstring|openssl'
composer --version
go version
docker --version
docker compose version
git --version
```

Node e npm não são necessários para executar o dashboard atual: CSS e JavaScript são servidos diretamente pelo Laravel.

## 1. Criar a pasta, o Git e o Laravel

Escolha uma pasta nova. Troque o caminho abaixo se quiser gravar em outro local. Não use uma pasta que já contenha outro projeto.

```powershell
$ProjectRoot = 'F:\laravel-go-files-gravacao'
New-Item -ItemType Directory -Path $ProjectRoot
Set-Location $ProjectRoot

git init
New-Item -ItemType Directory -Path .\engine, .\docs, .\benchmarks
composer create-project laravel/laravel dashboard "^12.0"
```

`composer create-project` baixa o esqueleto oficial do Laravel 12 e instala os pacotes PHP em `dashboard/vendor`. O Composer também cria o arquivo `.env` e executa as tarefas iniciais do Laravel.

Confira a instalação:

```powershell
Set-Location dashboard
php artisan --version
php artisan about
php artisan migrate
Set-Location ..
```

O banco inicial é SQLite. O Laravel mantém o arquivo em `dashboard/database/database.sqlite`; as migrações criam as tabelas.

### Se PHP ou Composer não estiverem instalados no Windows

É possível criar o esqueleto pelo contêiner oficial do Composer. Execute na raiz vazia do projeto. `--no-scripts` deixa a geração da chave e as migrações para a inicialização posterior do Compose.

```powershell
docker run --rm --volume "${PWD}:/app" --workdir /app composer:2 create-project --no-scripts laravel/laravel dashboard "^12.0"
```

Use esta alternativa quando o Docker Engine já estiver funcionando. O comando principal do guia usa Composer instalado localmente.

## 2. Gerar os esqueletos específicos do Laravel

Entre em `dashboard` e peça ao Artisan para criar requests, controllers, serviços e migrações. Rode estes comandos uma única vez; eles não devem ser repetidos sobre classes já criadas.

```powershell
Set-Location dashboard

php artisan make:request UploadRequest
php artisan make:controller UploadController
php artisan make:class Services/UploadService

php artisan make:migration create_file_processings_table
php artisan make:class Services/ProcessingService
php artisan make:request ReportRequest
php artisan make:controller ProcessingController
php artisan make:class Services/ActivityService

php artisan make:migration add_batch_metrics
php artisan make:migration create_upload_requests
php artisan make:migration add_processing_leases_and_events
php artisan make:controller ActivityStreamController --invokable
php artisan make:controller BatchReportController --invokable

Set-Location ..
```

As responsabilidades ficam separadas assim:

| Parte | Arquivos do projeto atual | Por que existe |
| --- | --- | --- |
| Upload e validação | `UploadRequest.php`, `UploadController.php`, `UploadService.php` | Validar o formulário, identificar o lote e publicar os TXT. |
| Relatórios da engine | `ReportRequest.php`, `ProcessingController.php`, `ProcessingService.php` | Receber os estados e gravar as contagens enviadas pelo Go. |
| Painel | `ActivityService.php`, views e `public/assets` | Consultar o histórico e atualizar a interface. |
| Persistência | `database/migrations/*file_processings*`, `*batch_metrics*`, `*upload_requests*` | Guardar estado, resultado, lote e chave de idempotência. |

Os nomes das migrações recebem um prefixo de data gerado pelo Artisan. As regras das tabelas ficam dentro dos arquivos gerados.

### Rotas

O formulário usa `routes/web.php`, com `GET /` e `POST /uploads`. Crie ou edite `routes/api.php` para `POST /processing` e `GET /activity`. Registre o caminho de `routes/api.php` em `dashboard/bootstrap/app.php` dentro de `withRouting`.

Não é preciso instalar um framework HTTP adicional: o Laravel já inclui roteamento e validação. A engine autentica seus relatórios com o token privado compartilhado pelo volume.

## 3. Criar o módulo Go

Na pasta raiz, inicialize o módulo dentro de `engine`:

```powershell
Set-Location engine
go mod init engine
go mod edit -go=1.26.2
go mod tidy
go version
Set-Location ..
```

O módulo atual não usa dependências externas. A biblioteca padrão do Go cobre arquivos, goroutines, channels, HTTP e métricas locais.

## 4. Começar pela leitura sequencial

Implemente primeiro uma versão pequena que recebe uma pasta pelo terminal, encontra TXT e conta linhas e bytes. Esta etapa permite aprender `os.ReadDir`, `os.Open`, leitura em fluxo, erros e `defer` antes de adicionar concorrência.

Arquivos que formam essa base no projeto atual:

- `engine/main.go`: entrada do programa.
- `engine/app.go`: ciclo principal e varreduras.
- `engine/config.go`: argumentos e quantidade de workers.
- `engine/watcher.go`: descoberta dos arquivos TXT.
- `engine/file_counter.go`: leitura em blocos e contagem.

Rode a engine sozinha, apontando para os exemplos:

```powershell
Set-Location engine
go run . ..\arquivos-exemplo
Set-Location ..
```

Use os resultados conhecidos como conferência: `exemplo-01.txt` tem 2 linhas e 61 bytes; `exemplo-02.txt`, 3 linhas e 57 bytes; `exemplo-03.txt`, 4 linhas e 119 bytes.

## 5. Ligar Go ao Laravel

Depois de a leitura sequencial funcionar, adicione o relatório HTTP em Go e o endpoint Laravel. O caminho atual é:

```text
Go --POST /api/processing--> Laravel --grava--> SQLite
```

Arquivos principais:

- `engine/report.go`: cliente HTTP da engine.
- `engine/processor.go`: início, leitura e envio do resultado.
- `dashboard/routes/api.php`: rotas da API Laravel.
- `dashboard/app/Http/Requests/ReportRequest.php`: validação do corpo e do token.
- `dashboard/app/Http/Controllers/ProcessingController.php`: resposta HTTP.
- `dashboard/app/Services/ProcessingService.php`: transições e gravação do resultado.

O Go envia `stored_name`, `worker_id`, `workers`, estado e, conforme a etapa, progresso, linhas, bytes e duração. Consulte o [contrato da integração](integracao.md). O Laravel não precisa abrir o SQLite a partir do Go; cada aplicação mantém sua responsabilidade.

## 6. Publicar e encontrar arquivos com segurança

No Laravel, receba o upload em `staging` e mova o arquivo completo para `ready`. A engine só observa `ready`, então não começa a ler enquanto o upload está sendo gravado.

No Compose, monte o mesmo volume nos dois serviços:

- Laravel: `storage/app/private/incoming`.
- Go: `/workspace/incoming`.

O Laravel publica em `ready/`; o Go lê `/workspace/incoming/ready/`. Essa pasta compartilhada é a entrega de arquivos entre os processos. O estado e as contagens continuam no SQLite.

## 7. Adicionar concorrência depois da versão sequencial

Quando a leitura de um arquivo estiver clara, distribua arquivos diferentes por um pool limitado. Arquivos diferentes são as unidades de trabalho desta versão.

- `engine/pool.go`: workers, channel de índices e `sync.WaitGroup`.
- `engine/watcher.go`: prepara as tarefas e espera o lote terminar.
- `engine/processor.go`: processa um arquivo por tarefa.

Compare um worker com 2, 4 e 8. O benchmark fica em `engine/benchmark_test.go`; os arquivos temporários de benchmark são criados por `engine/cmd/gerar` e `engine/internal/samples`.

```powershell
Set-Location engine
go test -run '^$' -bench . -count=5 .
Set-Location ..
```

Meça antes de escolher um limite maior. O padrão atual do Compose é quatro workers.

## 8. Montar o dashboard

O Laravel serve o HTML Blade, CSS e JavaScript. Comece com uma página que permita selecionar TXT e exibir o estado; em seguida, conecte os dados de atividade.

- `dashboard/resources/views/dashboard.blade.php`: página principal.
- `dashboard/resources/views/activity.blade.php`: lista de arquivos e estados.
- `dashboard/resources/views/performance.blade.php`: métricas do envio e da engine.
- `dashboard/public/assets/dashboard.css`: aparência.
- `dashboard/public/assets/dashboard.js`: upload e atualização periódica.
- `dashboard/app/Services/ActivityService.php`: dados consultados pelo painel.

O painel consulta o Laravel por HTTP. O Laravel lê SQLite e a amostra de métricas escrita pela engine no volume. Comece com consultas periódicas. Adicione SSE para o acompanhamento de um lote ativo quando o servidor PHP aceitar requisições em paralelo. Mantenha as consultas periódicas como alternativa.

## 9. Documentar idempotência e medir

Quando o fluxo básico estiver visível, explique a chave do upload. O Laravel compara a mesma chave com nomes, ordem e hashes do conteúdo. Repetir a mesma solicitação retorna o mesmo lote; usar a chave com outro conteúdo gera conflito.

Arquivos relevantes:

- `dashboard/app/Services/UploadService.php`: assinatura e reserva do lote.
- `dashboard/database/migrations/*upload_requests*`: chave e assinatura persistidas.
- `engine/processor.go` e `dashboard/app/Services/ProcessingService.php`: relatório final repetido.
- `docs/idempotencia.md`: garantia, limites e experimentos.

A engine não salva um checkpoint no meio do TXT. Se parar antes da confirmação final, pode começar a leitura novamente; o resultado confirmado no SQLite evita duplicação do registro final.

## 10. Preparar o Docker Compose e executar

O Compose junta o dashboard, a engine e os volumes. Os arquivos de configuração atuais são `dashboard/Dockerfile`, `engine/Dockerfile` e `docker-compose.yml`. Edite-os conforme o conteúdo do projeto; o Dockerfile do Laravel instala Composer e dependências PHP, e o da engine usa a imagem Go.

Na raiz do projeto, inicie e confira:

```powershell
docker compose up -d --build --wait
docker compose ps
docker compose logs --tail 50 dashboard engine
```

Abra `http://localhost:8000`, envie os três arquivos de `arquivos-exemplo` e acompanhe a engine:

```powershell
docker compose logs -f engine
```

Encerre o acompanhamento dos logs com `Ctrl+C`. Para parar os serviços e preservar os dados:

```powershell
docker compose down
```

Os TXT ficam no volume nomeado `incoming_files`. O SQLite está em `dashboard/database/database.sqlite`. `docker compose down -v` remove o volume nomeado e apaga os TXT guardados nele; use esse comando apenas quando quiser limpar os dados.

## 11. Comandos de validação existentes

Depois de implementar cada etapa, estes comandos executam as verificações que já existem no projeto:

```powershell
docker compose exec -T dashboard php artisan test
docker compose exec -T engine go test -race ./...
docker compose exec -T engine go vet ./...
```

O benchmark compara a leitura em diferentes quantidades de workers, mas não inclui o upload, HTTP ou SQLite.

## Sugestão de ordem para os vídeos

1. Problema, objetivo e desenho dos dois serviços.
2. Laravel 12 vazio: criação, página Blade e upload.
3. Módulo Go: CLI, `os.ReadDir` e leitura sequencial.
4. Pasta compartilhada e comunicação HTTP entre Go e Laravel.
5. Workers, goroutines, channels e sincronização.
6. Dashboard, métricas e benchmark.
7. Idempotência, interrupção e retomada.
8. Reservas de 15 segundos, progresso em bytes, cancelamento e encerramento da engine.
9. Testes de falha com [o laboratório](laboratorio.md), espera progressiva e recuperação após reinício.
10. Comparação entre lotes, SSE, relatório JSON e retenção opcional.

Acompanhe o [mapa atualizado do dashboard](../dashboard/README.md) e o [guia da engine](../engine/README.md) para localizar as implementações correspondentes.
