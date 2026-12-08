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
