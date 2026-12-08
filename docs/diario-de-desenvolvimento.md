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
