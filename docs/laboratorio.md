# Laboratório de idempotência

## Pelo painel

No topo do painel, abra **Laboratório**. Clique, na ordem, em **Enviar A e B**, **Repetir A e B** e **Inverter para B e A**. Observe a chave, os retornos HTTP e o histórico. O painel cria um lote real com dois TXT gerados no navegador. **Novo experimento** usa outra chave e permite criar outro lote.

![Experimento com dois arquivos e três respostas do Laravel](imagens/laboratorio.png)

## Pelo terminal, em um ambiente isolado

O que acontece se o Laravel gravar o resultado e o Go receber um erro? O [teste de integração](../scripts/laboratorio.php) executa os dois serviços e reproduz essa falha de propósito.

Na raiz do projeto, com PHP 8.2 ou superior, SQLite para PHP, as dependências do dashboard instaladas e o Go indicado em [go.mod](../engine/go.mod), execute no Linux

```bash
php scripts/laboratorio.php
```

Cada execução compila a engine e inicia um servidor PHP em uma porta temporária de `127.0.0.1`. O laboratório usa sua própria chave de aplicação, token da engine, pasta de entrada e base SQLite. O Compose pode continuar em execução. Ao terminar, o script encerra os processos de teste e remove o diretório temporário.

## O que observar durante a aula

| Etapa | Experimento | Resultado esperado |
| --- | --- | --- |
| 1 | Enviar os três TXT de exemplo, repetir o envio e inverter a ordem mantendo a chave. | HTTP 201, 200 e 409. Continua existindo um só lote. |
| 2 | Deixar o Laravel salvar a primeira conclusão e trocar a resposta por HTTP 503. | O Go espera, consulta o estado e recebe HTTP 204. O lote soma 9 linhas e 237 bytes. |
| 3 | Encerrar a engine e iniciá-la de novo, mantendo os arquivos. | Com o mapa em memória vazio, o Go recebe três respostas 204 e preserva os resultados. |
| 4 | Repetir o primeiro relatório com outra duração e depois com uma linha a mais. | A duração diferente é aceita com HTTP 200. A alteração da contagem recebe HTTP 409. O primeiro resultado permanece intacto. |

A troca do código HTTP ocorre somente no servidor temporário, depois de o Laravel processar a requisição. Esse cenário simula uma confirmação malsucedida. Uma falha **antes** da gravação poderia exigir uma nova leitura. O [guia de idempotência](idempotencia.md) explica a diferença.
