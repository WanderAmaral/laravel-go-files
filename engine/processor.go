package main

import (
	"context"
	"log"
	"path/filepath"
	"sync/atomic"
	"time"
)

// active permite que a rotina de métricas conte os trabalhos em andamento.
var active atomic.Int64

func (cfg engineConfig) processFile(ctx context.Context, path, retryReason string) error {
	active.Add(1)
	defer active.Add(-1)

	// Toda tentativa começa aqui. Se o POST final anterior foi salvo, recebemos 204.
	name := filepath.Base(path)
	start := report{Name: name, Status: "processing", RetryReason: retryReason}
	if err := cfg.sendReport(ctx, start); err != nil {
		return err
	}

	// O progresso renova a reserva e permite interromper uma leitura cancelada.
	// Descontamos o tempo de comunicação para medir só a leitura.
	started := time.Now()
	last := started
	var reporting time.Duration
	var progressErr error
	progress := func(n int64) error {
		if cfg.url == "" || time.Since(last) < cfg.progressInterval {
			return nil
		}
		before := time.Now()
		progressErr = cfg.sendReport(ctx, report{Name: name, Status: "progress", BytesRead: n})
		last = time.Now()
		reporting += last.Sub(before)
		return progressErr
	}
	lines, size, err := countFile(ctx, path, progress)
	elapsed := time.Since(started) - reporting

	// Parada da engine e falha na entrega do progresso não são erros de leitura.
	if ctx.Err() != nil {
		return ctx.Err()
	}
	if progressErr != nil {
		return progressErr
	}

	result := report{Name: name, Duration: float64(elapsed) / float64(time.Millisecond)}
	if err != nil {
		result.Status = "failed"
		log.Printf("arquivo=%q erro=leitura mensagem=%q", displayName(name), err)
	} else {
		result.Status, result.Lines, result.Bytes = "completed", lines, size
		log.Printf("arquivo=%q linhas=%d bytes=%d", displayName(name), lines, size)
	}
	return cfg.sendReport(ctx, result)
}
