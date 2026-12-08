package main

import (
	"errors"
	"io"
	"log"
	"os"
	"path/filepath"
	"sort"
	"strings"
	"time"
)

const pollInterval = time.Second

type fileVersion struct {
	size    int64
	modTime time.Time
}

func main() {
	inputDir := "./incoming/ready"
	if len(os.Args) > 1 {
		inputDir = os.Args[1]
	}

	if err := os.MkdirAll(inputDir, 0o755); err != nil {
		log.Fatalf("não foi possível preparar a pasta de entrada: %v", err)
	}

	log.Printf("engine observando arquivos .txt em %s", inputDir)
	processed := make(map[string]fileVersion)

	for {
		if err := processReadyFiles(inputDir, processed); err != nil {
			log.Printf("erro ao verificar a pasta de entrada: %v", err)
		}
		time.Sleep(pollInterval)
	}
}

func processReadyFiles(inputDir string, processed map[string]fileVersion) error {
	entries, err := os.ReadDir(inputDir)
	if err != nil {
		return err
	}

	sort.Slice(entries, func(i, j int) bool {
		return entries[i].Name() < entries[j].Name()
	})

	for _, entry := range entries {
		if entry.IsDir() || !strings.HasSuffix(strings.ToLower(entry.Name()), ".txt") {
			continue
		}

		path := filepath.Join(inputDir, entry.Name())
		info, err := entry.Info()
		if err != nil {
			log.Printf("arquivo=%q erro=stat mensagem=%q", displayName(entry.Name()), err)
			continue
		}

		version := fileVersion{size: info.Size(), modTime: info.ModTime()}
		if previous, exists := processed[path]; exists && previous == version {
			continue
		}

		lines, bytesRead, err := countFile(path)
		if err != nil {
			log.Printf("arquivo=%q erro=leitura mensagem=%q", displayName(entry.Name()), err)
			continue
		}

		log.Printf("arquivo=%q linhas=%d bytes=%d", displayName(entry.Name()), lines, bytesRead)
		processed[path] = version
	}

	return nil
}

func countFile(path string) (int64, int64, error) {
	file, err := os.Open(path)
	if err != nil {
		return 0, 0, err
	}
	defer file.Close()

	buffer := make([]byte, 64*1024)
	var lines int64
	var bytesRead int64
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

func displayName(storedName string) string {
	_, name, found := strings.Cut(storedName, "--")
	if found {
		return name
	}
	return storedName
}
