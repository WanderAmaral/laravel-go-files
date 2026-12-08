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
