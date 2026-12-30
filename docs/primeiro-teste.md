# Primeiro teste com Laravel e Go

O Laravel agrupa os arquivos de cada envio em um **lote**. O Go lê os textos em pequenos blocos, pode trabalhar em vários arquivos ao mesmo tempo e devolve a contagem de linhas e bytes ao Laravel. O Laravel guarda o resultado e atualiza o painel.

## 1. Envie três arquivos

Com o Docker em execução, abra um terminal na pasta que contém `docker-compose.yml`. Execute todos os comandos deste guia nessa pasta.

```bash
docker compose -f docker-compose.yml up -d --build --wait
```

Abra [o painel](http://localhost:8000), clique em **Enviar arquivos** e depois em **Usar os 3 exemplos**. O painel prepara os três TXT da pasta [arquivos-exemplo](../arquivos-exemplo/). Clique em **Enviar arquivos** para confirmar. Quando a transferência chega a 100%, o navegador terminou de enviar os arquivos. O Go ainda pode estar lendo os textos.

Ao final, confira os números do lote enviado.

| Arquivo | Linhas | Bytes |
| --- | ---: | ---: |
| exemplo-01.txt | 2 | 61 |
| exemplo-02.txt | 3 | 57 |
| exemplo-03.txt | 4 | 119 |
| **Total** | **9** | **237** |

## 2. Repita um envio sem duplicar o resultado

Clique em **Laboratório** no topo do painel. Ele cria dois TXT de exemplo e usa a mesma chave nas três etapas. Antes de cada clique, tente prever quantos arquivos ficarão no lote.

| Ação | Resposta do Laravel | O que acontece |
| --- | --- | --- |
| Enviar A e B | 201 | Cria um lote com dois arquivos. |
| Repetir A e B | 200 | Reconhece a chave e devolve o mesmo lote. |
| Inverter para B e A | 409 | Recusa a mudança de ordem e preserva o lote original. |

Confira o **Histórico do lote** abaixo dos arquivos. Mesmo depois de três tentativas de envio, esse lote tem **dois arquivos**. Repetir o mesmo pedido com a mesma chave mantém o resultado. Isso é idempotência. Se você fizer um novo envio pelo formulário comum, ele terá outra chave e criará outro lote.

## 3. Veja a fila em ação (opcional)

Pare apenas o Go com `docker compose -f docker-compose.yml stop engine`. Envie um TXT pelo painel. O Laravel recebe o arquivo e ele fica na fila.

Execute `docker compose -f docker-compose.yml start engine`. Aguarde o resultado aparecer sem reenviar o arquivo. Assim você consegue mostrar em aula onde termina o trabalho de receber o TXT e onde começa a leitura.

## 4. Simule uma falha de comunicação (opcional)

No Linux, com PHP, SQLite, Go e as dependências do Laravel instalados na máquina, execute o [laboratório isolado](laboratorio.md).

```bash
php scripts/laboratorio.php
```

O Laravel salva a contagem, mas o teste faz o Go receber um erro 503. Quando o Go pergunta se precisa ler de novo, o Laravel responde 204 porque o resultado já existe. O teste confirma as mesmas 9 linhas e 237 bytes, até depois de reiniciar o Go. Tudo acontece em uma pasta temporária, sem mexer nos lotes do painel.
