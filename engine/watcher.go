package main

import (
	"log"
	"os"
	"path/filepath"
	"strings"
	"time"
)

const pollInterval = time.Second

// fileVersion ajuda a perceber quando um arquivo já conhecido mudou.
type fileVersion struct {
	size    int64
	modTime time.Time
}

type fileJob struct {
	path      string
	version   fileVersion
	confirmed bool
}

// processReadyFiles encontra arquivos TXT novos ou alterados e processa o lote.
func processReadyFiles(inputDir string, processed map[string]fileVersion, workers int) error {
	entries, err := os.ReadDir(inputDir)
	if err != nil {
		return err
	}

	pending := make([]fileJob, 0, len(entries))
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
		pending = append(pending, fileJob{path: path, version: version})
	}

	// Cada worker altera um índice diferente. O mapa só é alterado depois de
	// runBatch esperar por todos, então ele não precisa de um mutex.
	runBatch(len(pending), workers, func(i int) {
		pending[i].confirmed = processFile(inputDir, pending[i].path)
	})

	for _, job := range pending {
		if job.confirmed {
			processed[job.path] = job.version
		}
	}
	return nil
}

// displayName tira o identificador aleatório que o Laravel põe antes de "--".
func displayName(storedName string) string {
	_, name, found := strings.Cut(storedName, "--")
	if found {
		return name
	}
	return storedName
}
