package main

import (
	"context"
	"errors"
	"log"
	"maps"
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

type fileState struct {
	version fileVersion
	retry   retryState
}

type fileJob struct {
	path  string
	state fileState
}

// processReadyFiles encontra arquivos TXT novos ou alterados e processa o lote.
func processReadyFiles(ctx context.Context, cfg engineConfig, cache map[string]fileState) error {
	entries, err := os.ReadDir(cfg.inputDir)
	if err != nil {
		return err
	}

	seen := make(map[string]bool, len(entries))
	var pending []fileJob
	for _, entry := range entries {
		if err := ctx.Err(); err != nil {
			return err
		}
		if !entry.Type().IsRegular() || !strings.HasSuffix(strings.ToLower(entry.Name()), ".txt") {
			continue
		}

		path := filepath.Join(cfg.inputDir, entry.Name())
		info, err := entry.Info()
		if err != nil {
			log.Printf("arquivo=%q erro=stat mensagem=%q", displayName(entry.Name()), err)
			continue
		}
		if !info.Mode().IsRegular() {
			continue
		}

		seen[path] = true
		state := fileState{version: fileVersion{size: info.Size(), modTime: info.ModTime()}}
		if previous, exists := cache[path]; exists && previous.version == state.version {
			// Sem nova tentativa agendada, esta versão já foi tratada.
			if previous.retry.next.IsZero() || time.Now().Before(previous.retry.next) {
				continue
			}
			state.retry = previous.retry
		}
		pending = append(pending, fileJob{path: path, state: state})
	}
	maps.DeleteFunc(cache, func(path string, _ fileState) bool { return !seen[path] })

	// Cada worker altera um índice diferente. O mapa só é alterado depois de
	// runBatch esperar por todos, então ele não precisa de um mutex.
	runBatch(ctx, len(pending), cfg.workers, func(i int) {
		job := &pending[i]
		job.state.retry = cfg.tryFile(ctx, job.path, job.state.retry)
	})

	if err := ctx.Err(); err != nil {
		return err
	}
	for _, job := range pending {
		cache[job.path] = job.state
	}
	return nil
}

func (cfg engineConfig) tryFile(ctx context.Context, path string, previous retryState) retryState {
	err := cfg.processFile(ctx, path, previous.reason)
	if err == nil || errors.Is(err, errFinished) || ctx.Err() != nil {
		return retryState{}
	}
	reason, retry := retryReason(err)
	name := displayName(filepath.Base(path))
	if !retry {
		log.Printf("arquivo=%q erro=%q sem nova tentativa para esta versão", name, err)
		return retryState{}
	}
	next := previous.schedule(time.Now(), reason)
	log.Printf("arquivo=%q erro=%q nova_tentativa_em=%s", name, err, next.delay)
	return next
}

// displayName tira o identificador aleatório que o Laravel põe antes de "--".
func displayName(storedName string) string {
	_, name, found := strings.Cut(storedName, "--")
	if found {
		return name
	}
	return storedName
}
