# Operação local

Execute os comandos na raiz do repositório. O [Compose](../docker-compose.yml) usa PHP 8.2 com SQLite e uma imagem Go 1.26. A engine aguarda o endpoint /up do Laravel na inicialização pelo Compose.

## Atualizar uma instalação existente

Atualize o Laravel e a engine juntos. Os relatórios agora exigem `worker_id` e `workers`. A [migração de reservas e eventos](../dashboard/database/migrations/2026_12_29_000001_add_processing_leases_and_events.php) acrescenta colunas e uma tabela ao banco existente.

```bash
docker compose stop engine
docker compose up -d --build --force-recreate --wait
docker compose exec -T dashboard php artisan migrate:status
```

O Compose executa `php artisan migrate --force` ao iniciar o dashboard. Recarregue o navegador para receber o JavaScript atualizado. A sessão precisa ter criado o lote nesta versão para poder cancelá-lo ou baixar seu relatório. Lotes antigos continuam no histórico.

Para restringir a porta a `127.0.0.1` mesmo se houver um arquivo de configuração local que acrescente outras interfaces, use `docker compose -f docker-compose.yml` no lugar de `docker compose` em todos os comandos.

## Configuração

| Item | Valor inicial | Uso |
| --- | --- | --- |
| ENGINE_WORKERS | 4 no Compose, 1 diretamente em Go | Aceita inteiros de 1 a 64 |
| PROCESSING_URL | http://dashboard:8000/api/processing | Destino interno de início, progresso e resultado |
| PHP_CLI_SERVER_WORKERS | 4 no Compose | Permite atender a engine enquanto o navegador acompanha um lote por SSE |
| FILE_RETENTION_DAYS | 0 | Mantém os TXT até que você ative a limpeza opcional |
| dashboard/.env | Gerado a partir de .env.example | Configuração da aplicação e APP_KEY |
| dashboard/database/database.sqlite | Criado na inicialização | Histórico, sessões e chaves de envio |
| dashboard_vendor | Volume Docker | Pacotes PHP instalados pelo Composer |
| incoming_files | Volume Docker | TXT, token e métricas compartilhados |

Para manter uma configuração, coloque `ENGINE_WORKERS=2` em `.env` na raiz do repositório e execute `docker compose up -d engine`. A configuração do Laravel fica em outro arquivo, `dashboard/.env`. Alterar .env.example não substitui uma configuração existente.

## Ciclo de desenvolvimento

```bash
docker compose up -d --build --wait
docker compose ps
docker compose logs --tail 30 engine dashboard
docker compose exec -T dashboard php artisan migrate:status
docker compose exec -T dashboard php artisan route:list --except-vendor
docker compose restart engine
docker compose down
```

Os fontes são montados nos contêineres. Reinicie a engine após editar Go para recompilar. Para aplicar novas migrações em um dashboard já em execução, use `docker compose exec dashboard php artisan migrate`. Os arquivos CSS e JS do painel ficam em public/assets e dispensam build do frontend.

## Acompanhar uma execução

Abra um lote para ver os arquivos, as tentativas e os eventos. O navegador usa SSE durante o processamento quando o servidor tem vários processos PHP, com consultas periódicas como alternativa. O progresso em bytes aparece nas leituras que atingem o intervalo de atualização de 500 ms. A amostra de CPU e memória corresponde à última instância que atualizou `.engine.json`.

Para observar o cancelamento, pare a engine com `docker compose stop engine`, envie dois TXT e clique em **Cancelar lote**. Inicie a engine com `docker compose start engine`. Os arquivos continuam cancelados e a sessão que fez o envio pode baixar o relatório JSON.

## Retenção opcional dos TXT

Por padrão, a limpeza está desativada. Para saber quantos TXT seriam removidos com uma retenção de sete dias, execute a simulação.

```bash
docker compose exec -T dashboard php artisan files:prune --days=7 --dry-run
```

Para ativar a limpeza automática, defina `FILE_RETENTION_DAYS=7` no `.env` da raiz e execute `docker compose up -d --wait`. O agendador verifica a cada hora os arquivos de uploads concluídos, com falha ou cancelados há mais de sete dias. A remoção dos TXT do volume é permanente. Arquivos em fila ou em processamento, histórico, chaves e relatórios permanecem disponíveis. A contagem considera a data de finalização de cada arquivo.

A configuração aceita de 1 a 36500 dias. Para desativar, volte a `FILE_RETENTION_DAYS=0` e reaplique o Compose. O [comando de limpeza](../dashboard/routes/console.php) pode ser executado manualmente sem `--dry-run` para efetuar a remoção.

## Diagnóstico

| Sintoma | Verificação |
| --- | --- |
| Build com `permission denied` em `storage/framework/testing/disks` | O [arquivo de exclusões do Docker](../dashboard/.dockerignore) exclui os discos simulados dos testes. Mantenha essa regra e o volume temporário de testes no Compose. A compilação dispensa alterações nas permissões da pasta. |
| `cannot assign requested address` na porta 8000 | Confira os endereços de `ports` em `docker compose config`. Um override pode apontar para um IP antigo do Wi-Fi. Para usar apenas localhost, execute `docker compose -f docker-compose.yml up -d --build --wait`. |
| Porta 8000 indisponível | Consulte docker compose ps e os logs do dashboard. A primeira instalação do Composer pode demorar. |
| Sem sinal da engine | Confira os logs e o arquivo incoming/.engine.json no contêiner da engine. A primeira compilação leva algum tempo. |
| Lote em fila | Confira a pasta ready e a disponibilidade de /up. Uma publicação interrompida pode exigir repetir o envio sem alterar a seleção. |
| HTTP 401 da engine | Confirme que os dois serviços montam incoming_files. Reiniciar o dashboard gera outro token. Nunca imprima o segredo nos logs. |
| HTTP 409 | Uma chave foi reutilizada com outro conteúdo ou o resultado conflita com um registro final. |
| HTTP 423 | Outra instância tem a reserva ou a reserva expirou. A engine consulta novamente após a espera progressiva. |
| HTTP 422 da engine | Verifique se Go e Laravel estão atualizados e se os relatórios incluem os campos exigidos. |
| HTTP 403 ao cancelar ou baixar | A ação exige a sessão que criou o lote. |
| HTTP 419 no envio | A sessão expirou. Reabra a página e confira o histórico antes de iniciar outra tentativa. |
| Classes PHP ausentes no editor | Abra dashboard no VS Code. Com PHP e Composer compatíveis, instale as dependências locais a partir de composer.lock. O vendor do contêiner fica em volume separado. |

## Validação antes de publicar

```bash
docker compose config --quiet
docker compose exec -T dashboard vendor/bin/pint --test app tests routes bootstrap/app.php database/migrations
docker compose exec -T dashboard php artisan test
docker compose exec -T engine go vet ./...
docker compose exec -T engine go test -race ./...
node --check dashboard/public/assets/dashboard.js
node --check dashboard/public/assets/upload.js
node --check dashboard/public/assets/laboratory.js
```

As três últimas verificações usam Node local. O [workflow](../.github/workflows/ci.yml) executa as suítes Laravel e Go em jobs separados. Para validar a integração completa, envie os três exemplos, confira as contagens no README e reinicie a engine. O número de registros deve permanecer igual. O [laboratório isolado](laboratorio.md) executa o fluxo com uma falha simulada usando `php scripts/laboratorio.php` na raiz, com as dependências locais descritas no guia.

## Limites de uso

O Compose principal publica a porta em 127.0.0.1. Confira os endereços em `docker compose ps` se usar uma configuração local adicional. O token protege os relatórios da engine. Pessoas com acesso à interface podem consultar o histórico e enviar arquivos. Use exemplos sem dados confidenciais. A extensão TXT é validada, mas o conteúdo é contado como bytes brutos.

O histórico e as chaves permanecem no banco mesmo quando a limpeza dos TXT está ativa. O comando down preserva os volumes nomeados. Remover só os registros pode fazer a engine importar novamente arquivos antigos após reinício. Para backup consistente, interrompa primeiro os envios e os dois serviços e preserve em conjunto o SQLite, o volume incoming_files e a configuração privada. Evite incluir esses dados em commits.
