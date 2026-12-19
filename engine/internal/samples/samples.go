// Package samples creates repeatable batches for file processing tests.
package samples

import (
	"bytes"
	"fmt"
	"os"
	"path/filepath"
)

const MiB = 1 << 20
const LineSize = 128

// Generate creates a new directory so existing files are never overwritten.
func Generate(parent string, count, sizeMiB int) ([]string, error) {
	if count < 1 || sizeMiB < 1 {
		return nil, fmt.Errorf("quantidade e tamanho devem ser positivos")
	}
	dir, err := os.MkdirTemp(parent, "lote-")
	if err != nil {
		return nil, err
	}
	line := append(bytes.Repeat([]byte("0123456789abcdef"), 8)[:LineSize-1], '\n')
	block := bytes.Repeat(line, MiB/LineSize)
	var paths []string
	for i := 1; i <= count; i++ {
		path := filepath.Join(dir, fmt.Sprintf("arquivo-%03d.txt", i))
		if err := writeFile(path, block, sizeMiB); err != nil {
			os.RemoveAll(dir)
			return nil, err
		}
		paths = append(paths, path)
	}
	return paths, nil
}

func writeFile(path string, block []byte, sizeMiB int) error {
	f, err := os.Create(path)
	if err != nil {
		return err
	}
	for range sizeMiB {
		if _, err := f.Write(block); err != nil {
			f.Close()
			return err
		}
	}
	return f.Close()
}
