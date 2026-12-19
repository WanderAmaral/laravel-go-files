# Requisitos do MVP — entrada e leitura de arquivos TXT

> Registro histórico da primeira versão sequencial. Para o fluxo atual, consulte o [guia de integração](integracao.md).

## Objetivo

Demonstrar o percurso de um arquivo `.txt` desde a seleção no dashboard até a leitura sequencial pela engine Go. A engine conta linhas e bytes em fluxo, sem carregar o arquivo inteiro na memória, e mostra os resultados nos logs do contêiner.

## Fluxo

1. O usuário seleciona um ou mais arquivos `.txt` no dashboard Laravel.
2. O Laravel valida os arquivos e os grava em uma pasta temporária no volume compartilhado do Docker.
3. Após a gravação, o Laravel move cada arquivo para a pasta `ready`, que é observada pela engine.
4. A engine lê os arquivos `.txt` em sequência e imprime o nome, a quantidade de linhas e os bytes nos logs.
5. Os arquivos enviados permanecem na pasta de entrada; a engine apenas os lê.

## Requisitos funcionais

- **RF-01:** aceitar arquivos `.txt` enviados pelo dashboard, com limite total de 100 MB por envio.
- **RF-02:** expor a mesma pasta de entrada aos contêineres Laravel e Go por um volume Docker.
- **RF-03:** processar arquivos um por vez nesta primeira versão.
- **RF-04:** contar bytes brutos do arquivo, sem depender da codificação do texto.
- **RF-05:** contar linhas em fluxo, sem manter o arquivo inteiro em memória.
- **RF-06:** mostrar nos logs o nome do arquivo, as linhas e os bytes.
- **RF-07:** preservar os arquivos enviados; a engine não os altera nem remove.

## Regra para contagem de linhas

- Cada caractere LF (`\n`) encerra uma linha; arquivos com CRLF (`\r\n`) contam uma linha por separador.
- Se o arquivo não estiver vazio e terminar sem LF, o conteúdo final conta como uma linha.
- Um arquivo vazio tem zero linhas.
- Um LF final não cria uma linha vazia adicional.

Os bytes são contados como bytes brutos do arquivo. A quantidade não representa necessariamente caracteres visíveis.

## Requisitos não funcionais

- **RNF-01:** a leitura usa buffer fixo de 64 KiB, então o uso de memória não cresce com o tamanho do arquivo.
- **RNF-02:** o processamento é sequencial para fornecer uma referência antes de introduzir concorrência.
- **RNF-03:** a engine verifica a pasta de entrada a cada segundo e processa cada arquivo uma vez por execução do contêiner.

## Fora do escopo desta versão

- Worker pool, goroutines e comparação concorrente.
- Comunicação HTTP direta entre Laravel e Go, SSE ou atualização de métricas no dashboard.
- Banco de dados para resultados, mensageria, retry e armazenamento externo.
- Conversão, alteração ou remoção dos arquivos enviados.

## Critérios de aceite

- Enviar pelo dashboard arquivos vazios, com LF, com CRLF e sem quebra de linha final produz as contagens definidas acima nos logs da engine.
- A engine identifica os arquivos novos sem interromper o serviço.
- Arquivos maiores que a memória disponível podem ser lidos com o buffer fixo.
- Os arquivos originais permanecem disponíveis no volume de entrada após a leitura.

## Limites conhecidos e decisões futuras

- O limite inicial é 100 MB por envio; limites maiores exigem rever a configuração de upload do PHP e do servidor.
- A engine guarda em memória quais arquivos já processou; reiniciá-la faz com que leia novamente os arquivos que continuam na pasta.
- Os resultados ainda não são salvos nem exibidos no dashboard; nesta versão são consultados com `docker compose logs -f engine`.
- Permanecem para etapas futuras: deduplicação entre reinícios, política de retenção, como sinalizar falhas de leitura no dashboard e como persistir resultados.
