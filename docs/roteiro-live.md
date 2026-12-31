# Roteiro da live · Do primeiro TXT ao resultado em Go

**Comece pela tela.** Mostre um único botão e faça o Laravel responder “Recebi 3 bytes”. Quando a mensagem desaparecer ao atualizar a página, você tem um motivo concreto para abrir a migration. Quando o pedido ficar na fila, você tem um motivo para abrir o Go.

**Meta da primeira live** — enviar um TXT, ver o pedido esperar com a engine desligada, contar no Go, atualizar a mesma linha no Laravel e provar que repetir a resposta não altera o resultado.

[Antes de entrar ao vivo](live/preparacao.md) · [1. Laravel](live/laravel.md) · [2. Go](live/go.md) · [3. Retorno e idempotência](live/retorno.md) · [Próximas lives](live/evolucao.md)

## Qual janela abrir

| Janela | Pasta | Uso durante a live |
| --- | --- | --- |
| Editor principal | `~/projetos/prod-laravel-go-files/laravel-file-processing` | Escreva o projeto nessa pasta. Ela já tem Laravel 12, Go e Docker. |
| Material de apoio | `~/projetos/laravel-go-files` | Deixe este roteiro aberto na prévia do Markdown e consulte o projeto pronto quando precisar. |
| Navegador | [127.0.0.1:8001](http://127.0.0.1:8001) | Veja a aplicação da aula. A referência usa a porta 8000. |

Faça o [ensaio com os dois contêineres](live/preparacao.md) antes de transmitir. Ele prepara o `.env` privado, as dependências, o SQLite, o atalho `live` e o TXT de teste. Todos os exemplos da primeira live usam **um arquivo por envio**, até 1 MiB. Os capítulos trazem o código para digitar em cada etapa.

## Cole esta sequência ao lado do editor

As durações são sugestões para uma live de aproximadamente duas horas. Se tiver uma hora, encerre após o passo 5 ou 8, conforme o ritmo da turma.

| Feito | Minuto | Arquivo que você abre | O que fazer e como saber que funcionou |
| --- | --- | --- | --- |
| ☐ | 00–05 | `/tmp/aula.txt` | Mostre as duas linhas e peça um palpite de quantos bytes existem. |
| ☐ | 05–12 | [1 · web.php e dashboard.blade.php](live/laravel.md#1-desenhe-a-menor-tela-que-permite-enviar-um-txt) | Troque a página inicial por um formulário. O seletor aparece. |
| ☐ | 12–20 | [2 · UploadController.php](live/laravel.md#2-faça-o-laravel-confirmar-que-recebeu-três-bytes) | Crie `POST /uploads`, valide e devolva o tamanho. Teste um TXT e um CSV. |
| ☐ | 20–28 | [3 · Migration](live/laravel.md#3-crie-a-memória-do-pedido) | Crie `file_processings`. Explique o nome original, o UUID e o estado `queued`. |
| ☐ | 28–38 | [4 · UploadController.php](live/laravel.md#4-publique-o-arquivo-só-depois-de-registrar-o-pedido) | Grave em `staging`, insira a linha e mova para `ready`. Compare o UUID nos dois contêineres. |
| ☐ | 38–45 | [5 · web.php e Blade](live/laravel.md#5-mostre-a-fila-mesmo-com-o-go-parado) | Liste os últimos envios. Recarregue e veja **Na fila**. |
| ☐ | 45–55 | [6 · file_counter.go](live/go.md#6-resolva-a-contagem-sem-depender-de-http) | Conte bytes e quebras em blocos. Explique o último trecho sem quebra. |
| ☐ | 55–65 | [7 · file_counter_test.go](live/go.md#7-prove-a-regra-com-um-teste-curto) | Rode o teste, provoque uma falha e faça o teste passar de novo. |
| ☐ | 65–75 | [8 · main.go](live/go.md#8-troque-a-verificação-da-pasta-por-uma-leitura-de-verdade) | Leia `ready`. O terminal mostra **2 linhas, 3 bytes**. A página continua na fila. |
| ☐ | 75–82 | [9 · api.php e bootstrap/app.php](live/retorno.md#9-combine-o-formato-da-mensagem) | Mostre o JSON e registre `POST /api/processing`. |
| ☐ | 82–97 | [10 · ReportRequest.php e ProcessingController.php](live/retorno.md#10-separe-permissão-validação-e-gravação) | Autorize, valide e atualize só o registro pendente. Uma chamada sem token recebe `401`. |
| ☐ | 97–110 | [11 · report.go e main.go](live/retorno.md#11-faça-o-go-entregar-o-resultado) | Envie o JSON. Atualize a tela e confira **Concluído · 2 linhas · 3 bytes**. |
| ☐ | 110–120 | [12 · Experimento final](live/retorno.md#12-faça-a-demonstração-de-idempotência) | Repita o resultado, simule outra contagem e restaure o código. Observe `200`, `409` e a mesma linha. |

## Desenho para explicar ao público

```text
1. Navegador    ── POST /uploads ──────────────► Laravel
2. Laravel      ── registra "queued" ──────────► SQLite
3. Laravel      ── publica o TXT ──────────────► ready/
4. Go           ◄── lê o TXT em blocos ──────── ready/
5. Go           ── POST /api/processing ───────► Laravel
6. Laravel      ── atualiza a mesma linha ────► SQLite
7. Navegador    ── GET / ─────────────────────► Laravel mostra o resultado
```

O TXT passa pela pasta compartilhada. Pela rede o Go manda apenas o identificador e o resultado. O Laravel é o único responsável pelo banco.

## Se você perder o fio da explicação

- **O que já consigo ver?** Mostre a última coisa que funcionou no navegador ou terminal.
- **O que ainda falta?** Se o terminal mostra 2 linhas e o painel diz “Na fila”, falta comunicar o resultado.
- **Onde está a regra?** O controller recebe o pedido, o `ReportRequest` confere a mensagem, o Go conta e o banco preserva o resultado.
- **Como provo?** Repita a ação com o mesmo TXT e observe a quantidade de registros, o estado e os totais.

Encerre perguntando “Se eu clicar em enviar duas vezes, vou criar um ou dois pedidos?” Nesta primeira versão são dois. A proteção que você demonstrou vale para a **resposta do Go**. A [próxima aula](live/evolucao.md) leva o mesmo conceito ao **pedido do navegador**.
