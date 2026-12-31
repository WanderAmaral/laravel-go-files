# Ensaio antes de abrir a live

[Voltar à cola da live](../roteiro-live.md) · [Começar a tela e o upload →](laravel.md)

Use o **projeto inicial** em Linux com Bash. O código completo fica aberto em outra janela, apenas para consulta. A preparação abaixo é para o esqueleto do commit `a0a9e6f`. Ela preserva os dois Dockerfiles e o `docker-compose.yml` original.

## 1. Prepare a bancada

```bash
cd ~/projetos/prod-laravel-go-files/laravel-file-processing
git status --short
docker compose version
php -v
php -m | grep -Ei '^(pdo_sqlite|mbstring|openssl|dom|fileinfo)$'
composer --version
```

Use PHP 8.2 ou superior com essas extensões, Composer 2 e Docker com Compose. Vamos usar o PHP local para instalar as dependências e gerar arquivos com o Artisan. O servidor e o Go rodam nos dois contêineres. O Blade desta aula dispensa Node e Vite.

Copie o [Compose de desenvolvimento](compose.live.yml) ao lado do Compose original. Se já personalizou essa cópia, mantenha a sua versão.

```bash
test -e compose.live.yml || cp ~/projetos/laravel-go-files/docs/live/compose.live.yml .
```

**Por que preparar isso antes?** No esqueleto, o Dockerfile roda o Composer antes de copiar o `artisan` exigido pelo script de instalação. O código só entra nas imagens durante o build. O volume do banco cobre também `database/migrations` e a imagem final do Go só tem o executável. Isso atrapalha editar e testar ao vivo.

Na versão para a aula o conteúdo de `dashboard/` e `engine/` vem diretamente do computador. O Laravel grava no SQLite local e o Go tem acesso somente de leitura à pasta de entrada. O único volume nomeado desta configuração guarda o cache do compilador. O Compose original continua disponível para estudar o empacotamento depois.

## 2. Prepare a configuração privada uma única vez

Este bloco cria o `dashboard/.env` apenas quando ele ainda não existe. Ele gera o segredo da API sem mostrá-lo no terminal. O caminho padrão do SQLite do Laravel funciona tanto no computador quanto no contêiner.

```bash
(
    set -e
    cd dashboard
    if [ ! -f .env ]; then
        cp .env.example .env
        chmod 600 .env
        sed -i '/^DB_DATABASE=/d; s|^APP_URL=.*|APP_URL=http://127.0.0.1:8001|; s/^APP_DEBUG=.*/APP_DEBUG=false/' .env
        php -r '$p = ".env"; file_put_contents($p, str_replace("ENGINE_REPORT_TOKEN=change-me", "ENGINE_REPORT_TOKEN=".bin2hex(random_bytes(32)), file_get_contents($p)));'
    fi
    mkdir -p storage/app/private/incoming/{staging,ready}
    touch database/database.sqlite
    composer install --no-dev --no-interaction --prefer-dist
    grep -q '^APP_KEY=.' .env || php artisan key:generate
)
git check-ignore dashboard/.env dashboard/database/database.sqlite
```

- Se já existe um `.env`, confira em privado `DB_CONNECTION=sqlite`, remova o `DB_DATABASE` fixo do contêiner, ajuste `APP_URL` e use `APP_DEBUG=false`. Substitua `change-me` por um segredo aleatório. Guarde a `APP_KEY` existente.
- O `composer.lock` inicial está dessincronizado com o `composer.json`. O aviso aparece no `install`. Confira que a instalação terminou e `php dashboard/artisan --version` mostra Laravel 12. Reserve a revisão das dependências para antes da transmissão.
- O `git check-ignore` deve listar os dois caminhos. Evite abrir o `.env`, imprimir o token ou executar `docker compose config` sem `--quiet` durante a live.

O Compose da aula monta o código localmente. Antes de voltar a construir a imagem do Dockerfile original, crie `dashboard/.dockerignore` com as entradas abaixo. O `COPY . .` daquele arquivo também copiaria os segredos e os dados da aula para a imagem.

```text
.env
vendor/
database/*.sqlite*
storage/app/private/
storage/framework/**
!storage/framework/**/.gitignore
storage/logs/
bootstrap/cache/*.php
```

## 3. Suba o Laravel

Defina este atalho na raiz do projeto em **cada terminal** que usar. Ele seleciona o arquivo e o projeto Docker da aula. Os IDs fazem o PHP criar arquivos com o seu usuário Linux.

```bash
live() {
    HOST_UID="$(id -u)" HOST_GID="$(id -g)" docker compose \
        -p arquivos-live --env-file dashboard/.env -f compose.live.yml "$@"
}
```

```bash
live config --quiet
live pull
live run --rm --no-deps dashboard php artisan migrate
live up -d dashboard
live ps
curl --retry 8 --retry-connrefused --retry-delay 1 -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8001/up
```

Espere o servidor iniciar e confirme `200`. Abra [127.0.0.1:8001](http://127.0.0.1:8001) e veja a página de boas-vindas. A primeira migração cria também a tabela de sessões usada pelo formulário.

| Onde estou? | Como encontro o Laravel? | Onde estão os TXT prontos? |
| --- | --- | --- |
| Seu computador | `http://127.0.0.1:8001` | `dashboard/storage/app/private/incoming/ready` |
| Contêiner Laravel | `http://127.0.0.1:8000` | `/var/www/html/storage/app/private/incoming/ready` |
| Contêiner Go | `http://dashboard:8000` | `/workspace/incoming/ready` |

O navegador usa a porta publicada no computador. O Go usa o nome do serviço dentro da rede do Compose. A porta 8001 deixa a 8000 livre para o projeto de referência.

## 4. Ensaie o primeiro minuto

```bash
live run --rm --no-deps engine
printf 'a\nb' > /tmp/aula.txt
wc -c /tmp/aula.txt
```

O `main.go` inicial imprime `engine skeleton ready` e termina. O programa só verifica se a pasta existe. Cada `live run --rm --no-deps engine` compila e executa a versão que você acabou de salvar. A primeira compilação costuma demorar mais. Só vamos manter a engine ligada continuamente em uma etapa posterior.

O `wc` deve mostrar **3 bytes**. Abra o arquivo e mostre as duas linhas. A letra `a`, a quebra de linha e a letra `b` ocupam um byte cada. O `wc -l` mostraria 1 porque conta quebras de linha. A nossa regra também conta o trecho final sem quebra.

## Se algo falhar

| Sintoma | Próxima ação |
| --- | --- |
| `live: command not found` | Volte à raiz e defina a função do passo 3 nesse terminal. |
| O navegador não abre | Veja `live ps -a` e `live logs --tail=30 dashboard`. Confira a porta 8001 e o endereço 127.0.0.1. |
| Aparece erro sobre `artisan` no build | Confira se usou `live`. O arquivo da aula usa imagens prontas. |
| Página 500 ou tabela ausente | Veja `tail -n 30 dashboard/storage/logs/laravel.log` em privado. Confira a chave e rode `live exec dashboard php artisan migrate:status`. |
| O Laravel não escreve em `storage` | Confira `id`, `ls -ld dashboard/storage dashboard/bootstrap/cache dashboard/database` e o usuário em `live exec dashboard id`. Corrija o dono da pasta afetada antes de continuar. |
| Mudou o `.env` | Execute `live up -d --force-recreate dashboard`. O próximo `live run` pega o novo token. |

Para encerrar, use `live down`. O banco e os TXT desta aula permanecem no computador. Uma nova execução pode encontrar envios anteriores. Use só arquivos de demonstração.

**Deixe abertos** `dashboard/routes/web.php`, o navegador e um terminal na raiz. [Agora comece a live pelo formulário →](laravel.md)
