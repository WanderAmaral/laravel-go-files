package main

import (
	"errors"
	"io"
	"log"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"sync/atomic"
	"time"
)

const pollInterval = time.Second

// Os workers alteram o contador enquanto a goroutine de métricas o consulta.
var active atomic.Int64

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

	workers := 1
	if raw := os.Getenv("ENGINE_WORKERS"); raw != "" {
		n, err := strconv.Atoi(raw)
		if err != nil || n < 1 || n > 64 {
			log.Fatal("ENGINE_WORKERS deve ser um inteiro entre 1 e 64")
		}
		workers = n
	}
	log.Printf("engine observando arquivos .txt em %s com %d worker(s)", inputDir, workers)
	if os.Getenv("PROCESSING_URL") != "" {
		go publishMetrics(inputDir, workers)
	}
	// Cache local. Após reinício, o Laravel decide quais arquivos já terminaram.
	processed := make(map[string]fileVersion)

	for {
		if err := processReadyFiles(inputDir, processed, workers); err != nil {
			log.Printf("erro ao verificar a pasta de entrada: %v", err)
		}
		time.Sleep(pollInterval)
	}
}

// Uma varredura forma uma fila com arquivos de todos os envios presentes em ready.
func processReadyFiles(inputDir string, processed map[string]fileVersion, workers int) error {
	entries, err := os.ReadDir(inputDir)
	if err != nil {
		return err
	}

	type job struct {
		path    string
		version fileVersion
		done    bool
	}
	var pending []job
	for _, entry := range entries {
		if !entry.Type().IsRegular() || !strings.HasSuffix(strings.ToLower(entry.Name()), ".txt") {
			continue
		}

		path := filepath.Join(inputDir, entry.Name())
		info, err := entry.Info()
		if err != nil {
			log.Printf("arquivo=%q erro=stat mensagem=%q", displayName(entry.Name()), err)
			continue
		}

		if !info.Mode().IsRegular() {
			continue
		}
		version := fileVersion{size: info.Size(), modTime: info.ModTime()}
		if previous, exists := processed[path]; exists && previous == version {
			continue
		}

		pending = append(pending, job{path: path, version: version})
	}
	// Cada worker escreve apenas no seu índice. Depois de Wait, só esta goroutine altera o mapa.
	runBatch(len(pending), workers, func(i int) {
		pending[i].done = processFile(inputDir, pending[i].path)
	})
	for _, item := range pending {
		if item.done {
			processed[item.path] = item.version
		}
	}
	return nil
}

// false mantém o arquivo elegível para a próxima varredura se o Laravel não confirmou o POST.
func processFile(inputDir, path string) bool {
	active.Add(1)
	defer active.Add(-1)
	name := filepath.Base(path)
	result := report{Name: name, Status: "processing"}
	// Primeiro POST. Um resultado final no SQLite gera HTTP 204 e evita reler o TXT.
	skip, err := sendReport(inputDir, result)
	if err != nil {
		log.Printf("arquivo=%q início: %v", name, err)
		return false
	}
	if skip {
		return true
	}

	// O cronômetro individual exclui as duas requisições HTTP.
	start := time.Now()
	result.Lines, result.Bytes, err = countFile(path)
	result.Duration = float64(time.Since(start)) / float64(time.Millisecond)
	if err != nil {
		result.Status = "failed"
		log.Printf("arquivo=%q erro=leitura mensagem=%q", displayName(name), err)
	} else {
		result.Status = "completed"
		log.Printf("arquivo=%q linhas=%d bytes=%d", displayName(name), result.Lines, result.Bytes)
	}
	// Segundo POST. Só o Laravel grava os resultados no banco.
	if _, err := sendReport(inputDir, result); err != nil {
		log.Printf("arquivo=%q resultado: %v", name, err)
		return false
	}
	return true
}

func countFile(path string) (int64, int64, error) {
	file, err := os.Open(path)
	if err != nil {
		return 0, 0, err
	}
	defer file.Close()

	// Cada leitura usa um buffer fixo, inclusive para linhas maiores que 64 KiB.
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

	// LF encerra uma linha (também em CRLF). Um trecho final sem LF conta uma vez.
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
