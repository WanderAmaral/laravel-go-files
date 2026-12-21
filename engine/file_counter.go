package main

import (
	"errors"
	"io"
	"os"
)

const readBufferSize = 64 * 1024

// countFile conta bytes e linhas sem carregar o arquivo todo na memória.
// LF encerra uma linha; um trecho final sem LF também conta como uma linha.
func countFile(path string) (int64, int64, error) {
	file, err := os.Open(path)
	if err != nil {
		return 0, 0, err
	}
	defer file.Close()

	buffer := make([]byte, readBufferSize)
	var lines, bytesRead int64
	var lastByte byte

	for {
		count, readErr := file.Read(buffer)
		if count > 0 {
			bytesRead += int64(count)
			for _, value := range buffer[:count] {
				if value == '\n' {
					lines++
				}
			}
			lastByte = buffer[count-1]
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
