package main

import (
	"bytes"
	"context"
	"errors"
	"io"
	"os"
)

const readBufferSize = 64 * 1024

// countFile conta bytes e linhas sem carregar o arquivo todo na memória.
// LF encerra uma linha; um trecho final sem LF também conta como uma linha.
func countFile(ctx context.Context, path string, progress func(int64) error) (int64, int64, error) {
	file, err := os.Open(path)
	if err != nil {
		return 0, 0, err
	}
	defer file.Close()

	buffer := make([]byte, readBufferSize)
	var lines, bytesRead int64
	var lastByte byte

	for {
		if err := ctx.Err(); err != nil {
			return 0, 0, err
		}
		count, readErr := file.Read(buffer)
		if count > 0 {
			bytesRead += int64(count)
			lines += int64(bytes.Count(buffer[:count], []byte{'\n'}))
			lastByte = buffer[count-1]
			if progress != nil {
				if err := progress(bytesRead); err != nil {
					return 0, 0, err
				}
			}
		}

		if readErr != nil {
			if errors.Is(readErr, io.EOF) {
				break
			}
			return 0, 0, readErr
		}
	}

	if bytesRead > 0 && lastByte != '\n' {
		lines++
	}
	return lines, bytesRead, nil
}
