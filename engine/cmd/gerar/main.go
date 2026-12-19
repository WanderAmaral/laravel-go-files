package main

import (
	"flag"
	"fmt"
	"log"
	"path/filepath"

	"engine/internal/samples"
)

func main() {
	count := flag.Int("arquivos", 8, "quantidade de arquivos")
	size := flag.Int("mib", 10, "tamanho de cada arquivo em MiB")
	parent := flag.String("destino", ".", "pasta existente para o novo lote")
	flag.Parse()
	paths, err := samples.Generate(*parent, *count, *size)
	if err != nil {
		log.Fatal(err)
	}
	fmt.Printf("%d arquivos de %d MiB, %d linhas por arquivo em %s\n", len(paths), *size, *size*(samples.MiB/samples.LineSize), filepath.Dir(paths[0]))
}
