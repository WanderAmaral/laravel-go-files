# Idempotência neste projeto

Imagine que o Laravel gravou o resultado, mas a conexão caiu antes de o Go receber a resposta. Podemos repetir a solicitação? A garantia desejada é manter um único lote por chave e um único resultado final por arquivo. As tentativas podem aparecer no histórico e a engine pode precisar ler o mesmo TXT outra vez.

## 1. O navegador identifica o lote

O navegador envia uma chave UUID junto com os arquivos. O [UploadService](../dashboard/app/Services/UploadService.php) calcula uma assinatura a partir dos nomes, da ordem e dos hashes SHA-256 dos conteúdos.

| Envio com resposta JSON | O que acontece |
| --- | --- |
| Chave nova | O Laravel cria o lote e responde `201`. |
| Mesma chave e mesmo lote | Responde `200` com o mesmo `batch_id` e `replayed=true`. Pode publicar arquivos que ainda estejam em fila e ausentes do disco. |
| Mesma chave com nomes, ordem ou conteúdo diferentes | Responde `409 Conflict` e preserva o envio original. |
| Outra chave com o mesmo conteúdo | Cria um novo lote intencionalmente. |

Uma transação registra a chave em `upload_requests` e cria as linhas em `file_processings` antes da publicação em `ready`. Em caso de falha na transferência, tente novamente sem alterar a seleção. A chave por si só não dá permissão para cancelar o lote ou baixar o relatório.

## 2. O Laravel reserva cada arquivo

Cada execução da engine gera um `worker_id`, compartilhado pelas suas goroutines. O campo `workers` informa o limite de concorrência. O Go envia esses campos, o nome físico `stored_name` e o estado para `POST /api/processing`.

1. A engine pede para iniciar com `processing`. O [ProcessingService](../dashboard/app/Services/ProcessingService.php) usa uma transação de escrita no SQLite para decidir quem pode ler. A resposta `200` concede uma reserva de 15 segundos.
2. Durante leituras longas, a engine envia `progress` com os bytes lidos em intervalos de cerca de 500 ms. Cada atualização aceita renova a reserva. Outra instância recebe `423` enquanto a reserva estiver válida.
3. Se a engine parar, a reserva expira. Uma nova tentativa pode assumir o trabalho e ler desde o início. Um progresso ou resultado enviado pela instância anterior com a reserva vencida recebe `423` enquanto o arquivo estiver em processamento.
4. A engine responsável envia `completed` ou `failed`. Repetir a confirmação pela mesma instância com o mesmo estado e, em caso de sucesso, as mesmas contagens, retorna `200`. A primeira duração e o horário final permanecem. Alterar as contagens ou o estado gera `409`.

A reserva protege a gravação do resultado. Uma leitura física pode se sobrepor a outra se a primeira instância ficar tempo demais sem renovar e só depois perceber que perdeu a reserva.

## 3. O Go recupera uma confirmação

O [agendamento de novas tentativas](../engine/retry.go) mantém uma espera por arquivo de 1, 2, 4, 8, 16 e até 30 segundos. A próxima varredura elegível volta a perguntar se deve ler. Outros arquivos podem avançar durante a espera.

| Situação | Efeito |
| --- | --- |
| Falha antes da gravação | O arquivo pode ser lido novamente. |
| Falha após a gravação | O próximo `processing` recebe `204` e o Go pula a leitura. |
| Reinício da engine | O mapa em memória começa vazio. Os estados finais continuam no SQLite e geram `204` ao consultar. |
| Conflito ou dados inválidos no relatório | Com `409` ou `422`, o Go registra o erro e para de repetir essa versão durante a execução. |

O histórico de eventos distingue um reenvio do formulário, uma nova tentativa de leitura e uma confirmação recuperada. Falhas de comunicação só podem aparecer no Laravel quando a engine consegue voltar a se comunicar.

## 4. Cancelamento e relatório

A sessão que criou o lote pode cancelar os arquivos em `queued` ou `processing`. O Laravel marca esses arquivos como `cancelled` e preserva os resultados anteriores. Repetir o cancelamento retorna zero novos cancelamentos. A próxima mensagem da engine para um arquivo cancelado recebe `204`, inclusive se a leitura acabou de terminar.

Quando todos os arquivos atingem um estado final, o Laravel gera o relatório JSON na resposta do download. Baixar de novo usa os mesmos dados salvos, mesmo depois da [limpeza opcional dos TXT](operacao.md#retenção-opcional-dos-txt).

## Experimentos para a aula

Siga o [laboratório de idempotência](laboratorio.md) para observar os códigos HTTP no painel e simular uma confirmação perdida no terminal. Veja também os testes de [envio e repetição](../dashboard/tests/Feature/IdempotencyTest.php), [reserva e cancelamento](../dashboard/tests/Feature/ProcessingLeaseTest.php) e [falhas de comunicação em Go](../engine/main_test.go).
