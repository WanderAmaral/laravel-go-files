# Idempotência neste projeto

## A ideia

Uma operação é idempotente quando repetir a mesma solicitação deixa o sistema no mesmo estado final que uma única execução. Isso importa em redes porque o cliente pode não receber a resposta, mesmo quando o servidor já concluiu a operação. Sem uma forma de reconhecer a repetição, o usuário pode criar registros ou trabalhos duplicados ao tentar de novo.

Idempotência não significa que o código só executa uma vez. Uma leitura pode acontecer de novo; o objetivo é impedir que a repetição produza efeitos finais duplicados ou conflitantes.

## Chave do envio no Laravel

O navegador envia uma chave UUID junto com o lote. O Laravel calcula uma assinatura a partir dos nomes, da ordem e dos hashes SHA-256 dos conteúdos.

| Requisição | Comportamento |
| --- | --- |
| Mesma chave e mesmo lote | Retorna o mesmo lote e pode retomar a publicação de arquivos que faltam. |
| Mesma chave com nomes, ordem ou conteúdo diferente | Responde `409 Conflict`. |
| Outra chave, mesmo conteúdo | Cria um novo lote intencionalmente. |

A chave identifica a tentativa lógica do lote; a assinatura verifica se a repetição realmente representa os mesmos arquivos. A chave fica registrada em `upload_requests`, e a transação cria os registros dos arquivos antes de publicá-los na pasta observada pela engine.

## Resultado por arquivo entre Go e Laravel

O identificador `stored_name` identifica um arquivo físico. A engine primeiro envia o estado `processing`. Depois de ler o TXT, envia `completed` ou `failed` com o resultado.

- Se o Laravel já tem um estado final, responde `204`; o Go interpreta isso como “pule a leitura”.
- Se a resposta final se perder depois de gravada, a próxima varredura consulta o Laravel e recebe `204`, evitando outra leitura.
- Se a comunicação falhar antes de o resultado ser gravado, o arquivo continua pendente e pode ser lido novamente.
- A repetição do mesmo resultado final é aceita; um resultado incompatível para o mesmo arquivo recebe `409`.

Assim, a leitura pode ser repetida, mas o histórico mantém um resultado final por arquivo. O contador local da engine, baseado em caminho, tamanho e horário de modificação, evita reler a mesma versão durante aquela execução. Depois de um reinício, a proteção durável vem do estado salvo pelo Laravel.

## O que a garantia cobre e o que não cobre

O fluxo atual protege a criação e a publicação de um lote repetido com a mesma chave e protege o registro final por `stored_name`. Ele não garante que o trabalho físico nunca será executado duas vezes. Isso é seguro para a operação atual porque ler e contar o TXT não altera o arquivo.

Há também um limite importante para escala horizontal: duas instâncias Go podem observar o mesmo arquivo enquanto ele está em `processing` e começar a leitura ao mesmo tempo. O protocolo atual não funciona como uma reserva exclusiva distribuída. Resolver isso exigiria uma decisão adicional de coordenação, como uma reivindicação atômica do trabalho e uma política para reivindicações abandonadas.

Se no futuro o processamento escrever arquivos ou executar efeitos externos, esses efeitos também precisarão aceitar repetição com segurança. A proteção do registro no SQLite, por si só, não desfaz uma escrita duplicada em outro sistema.

## Experimentos para entender o comportamento

1. Envie um lote e repita a mesma solicitação com a mesma chave e os mesmos arquivos: deve voltar o mesmo `batch_id`.
2. Reuse a chave com um conteúdo diferente: deve receber `409`.
3. Envie o mesmo conteúdo com uma chave nova: deve aparecer como um novo lote.
4. Repita um relatório final idêntico para o mesmo `stored_name`: o resultado existente deve permanecer.
5. Envie contagens diferentes para um registro já finalizado: a API deve rejeitar o conflito.

Os testes automatizados existentes em `dashboard/tests/Feature/IdempotencyTest.php` cobrem a repetição e o conflito no envio e no relatório. A explicação detalhada do fluxo está também no [guia de integração](integracao.md).
