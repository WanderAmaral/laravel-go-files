# Requisitos do MVP — leitura de arquivos TXT

## Objetivo

Estabelecer uma primeira versão mensurável da engine Go: ler arquivos `.txt` grandes, contar linhas e bytes, e apresentar os resultados no terminal. Esta versão será a linha de base sequencial para comparações futuras de desempenho.

## Fluxo esperado

1. O usuário disponibiliza um ou mais arquivos `.txt` em uma pasta de entrada.
2. A engine lê cada arquivo em fluxo, sem carregar o conteúdo completo na memória.
3. A engine conta linhas e bytes por arquivo.
4. A engine apresenta os resultados no terminal.

## Requisitos funcionais

- **RF-01:** aceitar arquivos com extensão `.txt` a partir de uma pasta de entrada.
- **RF-02:** processar os arquivos um por vez nesta primeira versão.
- **RF-03:** contar os bytes lidos do conteúdo original, sem depender da codificação do texto.
- **RF-04:** contar as linhas sem manter o arquivo inteiro em memória.
- **RF-05:** mostrar no terminal o nome do arquivo, a quantidade de linhas e a quantidade de bytes.
- **RF-06:** preservar os arquivos de entrada; esta versão apenas os lê.

## Regra inicial para contagem de linhas

- Cada caractere `LF` (`\n`) encerra uma linha; arquivos com `CRLF` (`\r\n`) também contam uma linha por separador.
- Se o arquivo não estiver vazio e terminar sem `LF`, o conteúdo final conta como uma linha.
- Um arquivo vazio tem zero linhas.
- Um `LF` final não cria uma linha vazia adicional.

Os bytes são contados como bytes brutos do arquivo. Por isso, a quantidade não representa necessariamente caracteres visíveis.

## Requisitos não funcionais

- **RNF-01:** o uso de memória não deve crescer proporcionalmente ao tamanho total do arquivo; a leitura deve usar memória limitada por buffers.
- **RNF-02:** a primeira execução deve ser sequencial para fornecer uma referência antes de introduzir concorrência.
- **RNF-03:** a execução deve ser reproduzível com os mesmos arquivos e condições registradas.

## Fora do escopo desta versão

- Worker pool, goroutines e comparação concorrente.
- API HTTP, dashboard conectado e SSE.
- Alteração, cópia, conversão ou persistência dos arquivos.
- Banco de dados, mensageria, retry ou armazenamento externo.

## Critérios de aceite

- Um arquivo vazio, um arquivo com `LF`, um arquivo com `CRLF` e um arquivo sem quebra de linha final produzem as contagens conforme as regras acima.
- Arquivos maiores que a memória disponível podem ser lidos sem carregar todo o conteúdo de uma vez.
- O terminal mostra as contagens de linhas e bytes para cada arquivo processado.
- A mesma entrada pode ser usada posteriormente para comparar a versão sequencial com uma versão concorrente.

## Decisões ainda pendentes

- Como a pasta de entrada será informada: argumento da CLI, configuração ou caminho padrão.
- Se a descoberta de arquivos será somente no nível superior da pasta ou também recursiva.
- Como tratar erros de abertura/leitura: parar no primeiro erro ou continuar com os próximos arquivos.
- Formato exato da saída no terminal e se haverá totais agregados.
- Tamanhos e conjunto de arquivos usados na medição inicial de desempenho.
- Quais métricas de desempenho serão registradas além de tempo e bytes por segundo.

Esses pontos devem ser resolvidos no desenho do fluxo antes da implementação. Não são necessários para estabelecer o objetivo e as regras de contagem deste requisito.
