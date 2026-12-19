# Operação local

Execute os comandos na raiz do repositório. O [Compose](../docker-compose.yml) usa PHP 8.2 com SQLite e uma imagem Go 1.26. A engine aguarda o endpoint /up do Laravel na inicialização pelo Compose.

## Configuração

| Item | Valor inicial | Uso |
| --- | --- | --- |
| ENGINE_WORKERS | 4 no Compose, 1 diretamente em Go | Aceita inteiros de 1 a 64 |
| PROCESSING_URL | http://dashboard:8000/api/processing | Destino interno de início e resultado |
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

## Diagnóstico

| Sintoma | Verificação |
| --- | --- |
| Porta 8000 indisponível | Consulte docker compose ps e os logs do dashboard. A primeira instalação do Composer pode demorar. |
| Sem sinal da engine | Confira os logs e o arquivo incoming/.engine.json no contêiner da engine. A primeira compilação leva algum tempo. |
| Lote em fila | Confira a pasta ready e a disponibilidade de /up. Uma publicação interrompida pode exigir repetir o envio sem alterar a seleção. |
| HTTP 401 da engine | Confirme que os dois serviços montam incoming_files. Reiniciar o dashboard gera outro token. Nunca imprima o segredo nos logs. |
| HTTP 409 | Uma chave foi reutilizada com outro conteúdo ou o resultado conflita com um registro final. |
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
```

A última verificação usa Node local. O [workflow](../.github/workflows/ci.yml) executa as suítes Laravel e Go em jobs separados. Para validar a integração completa, envie os três exemplos, confira as contagens no README e reinicie a engine. O número de registros deve permanecer igual.

## Limites de uso

O servidor de desenvolvimento fica em 127.0.0.1. O token protege os relatórios da engine. Pessoas com acesso à interface podem consultar o histórico e enviar arquivos. Use exemplos sem dados confidenciais. A extensão TXT é validada, mas o conteúdo é contado como bytes brutos.

Não há expiração automática para TXT, histórico ou chaves. O comando down preserva os volumes nomeados. Remover só os registros pode fazer a engine importar novamente arquivos antigos após reinício. Para backup consistente, interrompa primeiro os envios e os dois serviços e preserve em conjunto o SQLite, o volume incoming_files e a configuração privada. Evite incluir esses dados em commits.
