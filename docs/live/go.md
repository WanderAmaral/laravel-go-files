# Parte 2 · O primeiro resultado em Go

[Cola da live](../roteiro-live.md) · [Parte 1 · Laravel](laravel.md) · [Parte 3 · Retorno HTTP →](retorno.md)

O navegador já mostra `aula.txt · Na fila`. Nesta parte termine com **2 linhas e 3 bytes no terminal**. Mantenha a página aberta para mostrar que ela ainda não sabe o resultado.

## 6. Resolva a contagem sem depender de HTTP

Abra `engine/main.go` e leia o esqueleto com o público. Ele usa `os.Stat` para perguntar se a pasta existe. Deixe esse arquivo quieto por alguns minutos e crie `engine/file_counter.go`.

Pergunte “Quantas linhas há em `a\nb`? E em `a\nb\n`?” Desenhe os bytes antes de escrever o laço. Cada `\n` termina uma linha. Se houver conteúdo depois da última quebra, conte mais uma. O arquivo vazio tem zero linhas.

```go
package main

import (
	"bytes"
	"io"
)

func count(r io.Reader) (int64, int64, error) {
	buffer := make([]byte, 64*1024)
	var lines, total int64
	var last byte

	for {
		n, err := r.Read(buffer)
		if n > 0 {
			total += int64(n)
			lines += int64(bytes.Count(buffer[:n], []byte{'\n'}))
			last = buffer[n-1]
		}
		if err == io.EOF {
			break
		}
		if err != nil {
			return 0, 0, err
		}
	}

	if total > 0 && last != '\n' {
		lines++
	}
	return lines, total, nil
}
```

**O que explicar enquanto digita**

1. `io.Reader` permite ler tanto um arquivo aberto quanto um texto de teste em memória.
2. O Go reutiliza o mesmo bloco de 64 KiB. `buffer[:n]` descarta a parte que sobrou da leitura anterior.
3. Uma chamada pode trazer dados e sinalizar o fim juntos. Por isso tratamos os `n` bytes antes de olhar `err`.
4. Uma linha pode atravessar vários blocos. Só decidimos se falta uma linha **depois** do laço.

## 7. Prove a regra com um teste curto

Crie `engine/file_counter_test.go`. Comece com os três primeiros casos. Acrescente os demais conforme surgirem dúvidas.

```go
package main

import (
	"strings"
	"testing"
)

func TestCount(t *testing.T) {
	cases := []struct {
		text  string
		lines int64
	}{
		{"", 0},
		{"a\nb", 2},
		{"a\nb\n", 2},
		{"a\r\nb", 2},
		{"\n\n", 2},
		{"ação", 1},
		{strings.Repeat("x", 70_000) + "\ny", 2},
	}

	for i, tc := range cases {
		lines, size, err := count(strings.NewReader(tc.text))
		if err != nil || lines != tc.lines || size != int64(len(tc.text)) {
			t.Errorf("caso %d: linhas=%d bytes=%d erro=%v", i, lines, size, err)
		}
	}
}
```

```bash
live run --rm --no-deps engine go test -v ./...
```

**Confira** se aparece `PASS`. Para uma demonstração rápida, comente só a linha `lines++` dentro do último `if`, rode o teste, explique o erro de `a\nb` e restaure a linha. `len("ação")` vale 6 bytes em UTF-8, embora a palavra tenha quatro letras.

## 8. Troque a verificação da pasta por uma leitura de verdade

Agora substitua **todo** o `engine/main.go`. Comece pelo `ReadDir` e mostre o UUID com `log.Println(entry.Name())` se quiser fazer uma pausa antes de chamar a função.

```go
package main

import (
	"log"
	"os"
	"path/filepath"
)

func main() {
	dir := os.Getenv("WATCH_PATH")
	entries, err := os.ReadDir(dir)
	if err != nil {
		log.Fatal(err)
	}

	for _, entry := range entries {
		if !entry.Type().IsRegular() || filepath.Ext(entry.Name()) != ".txt" {
			continue
		}
		if err := process(dir, entry.Name()); err != nil {
			log.Printf("%s: %v", entry.Name(), err)
		}
	}
}

func process(dir, name string) error {
	file, err := os.Open(filepath.Join(dir, name))
	if err != nil {
		return err
	}
	defer file.Close()

	lines, size, err := count(file)
	if err != nil {
		return err
	}
	log.Printf("%s: %d linhas, %d bytes", name, lines, size)
	return nil
}
```

Separar `process` faz o `defer file.Close()` rodar ao terminar **cada arquivo**. Um erro em um TXT aparece no log e o laço continua com o próximo.

```bash
live run --rm --no-deps engine go test ./...
live run --rm --no-deps engine
```

**Confira** o UUID do passo 4 seguido de `2 linhas, 3 bytes`. Atualize a página. Ela continua **Na fila**. Mesmo com a contagem correta, o Go ainda precisa avisar o Laravel. Esta versão percorre a pasta uma vez por execução e mantém os arquivos intactos.

Para formatar pelo computador, se houver Go instalado, rode `(cd engine && gofmt -w main.go file_counter.go file_counter_test.go)`. A montagem no contêiner da aula é somente de leitura.

**Boa pausa para um commit** — `Conta linhas e bytes em blocos e testa a última linha sem quebra`.

> “O Go sabe ler o TXT. Preciso dar a ele acesso ao banco para avisar o site? Vamos mostrar que basta uma chamada HTTP.”

[Parte 3 · Ensine o Laravel a receber a resposta →](retorno.md)
