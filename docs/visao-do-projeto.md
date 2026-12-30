# Para que serve o Laravel Go Files

## O que acontece depois do envio

O projeto demonstra um fluxo real de ponta a ponta:

1. O navegador envia um lote de arquivos TXT.
2. O Laravel valida a solicitação, registra o lote e publica os arquivos no volume compartilhado.
3. A engine Go encontra os arquivos, lê seus bytes e conta as linhas. Com mais de um worker, arquivos diferentes podem ser lidos ao mesmo tempo.
4. O Go envia o resultado ao Laravel, que grava o estado e as contagens no SQLite.
5. O dashboard mostra o andamento, o histórico e métricas da engine.

A engine lê os TXT em blocos e preserva o conteúdo. O painel apresenta linhas, bytes, duração, estado e tentativas. A sessão que criou o lote pode baixar os resultados em JSON. Os originais no volume permanecem disponíveis até que seja ativada uma política de retenção.

## Propósito educacional

O projeto funciona como um laboratório de System Design. Ele permite acompanhar uma tarefa concreta e discutir como cada parte trabalha: entrada HTTP, publicação segura do arquivo, leitura em fluxo, concorrência por arquivo, comunicação entre serviços, persistência do resultado, repetição de requisições e medição de desempenho.

O foco não é demonstrar um produto que converte TXT. O foco é executar e observar o trabalho real da engine, e então medir como o sistema responde quando o volume ou o número de workers muda.

## Caminho de estudo

- **Uma execução:** envie um TXT e acompanhe o estado até a contagem aparecer.
- **Concorrência:** compare o mesmo lote com 1, 2, 4 e 8 workers.
- **Falhas:** interrompa uma comunicação e observe quando a engine tenta novamente.
- **Idempotência:** repita a mesma solicitação com a mesma chave e depois reutilize a chave com outro conteúdo.
- **Evolução:** use os resultados e limites observados para decidir se vale mudar a arquitetura.
