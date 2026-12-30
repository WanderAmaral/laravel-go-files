package main

import (
	"context"
	"fmt"
	"log"
	"os"
	"sync"
	"time"
)

// run prepara a engine e repete a verificação da pasta de entrada.
func run(ctx context.Context, args []string) error {
	cfg, err := loadConfig(args)
	if err != nil {
		return err
	}
	if err := os.MkdirAll(cfg.inputDir, 0o755); err != nil {
		return fmt.Errorf("não foi possível preparar a pasta de entrada: %w", err)
	}

	log.Printf("engine observando arquivos .txt em %s com %d worker(s)", cfg.inputDir, cfg.workers)
	if cfg.url != "" {
		var metrics sync.WaitGroup
		metrics.Go(func() { publishMetrics(ctx, cfg) })
		defer metrics.Wait()
	}

	// O mapa dura apenas uma execução. Após reiniciar, o Laravel consulta o SQLite.
	cache := make(map[string]fileState)
	for ctx.Err() == nil {
		if err := processReadyFiles(ctx, cfg, cache); err != nil && ctx.Err() == nil {
			log.Printf("erro ao verificar a pasta de entrada: %v", err)
		}
		select {
		case <-ctx.Done():
		case <-time.After(pollInterval):
		}
	}
	log.Print("engine encerrada")
	return nil
}
