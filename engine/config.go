package main

import (
	"crypto/rand"
	"encoding/hex"
	"fmt"
	"os"
	"strconv"
	"time"
)

const (
	defaultInputDir = "./incoming/ready"
	minWorkers      = 1
	maxWorkers      = 64
)

// engineConfig reúne as opções que controlam a execução da engine.
type engineConfig struct {
	inputDir         string
	workers          int
	url              string
	workerID         string
	progressInterval time.Duration
}

// loadConfig usa a primeira posição da linha de comando como pasta de entrada.
// ENGINE_WORKERS define quantos arquivos podem ser processados ao mesmo tempo.
func loadConfig(args []string) (engineConfig, error) {
	// O mesmo identificador acompanha todas as goroutines desta execução.
	var id [16]byte
	rand.Read(id[:])
	cfg := engineConfig{
		inputDir:         defaultInputDir,
		workers:          minWorkers,
		url:              os.Getenv("PROCESSING_URL"),
		workerID:         hex.EncodeToString(id[:]),
		progressInterval: 500 * time.Millisecond,
	}
	if len(args) > 0 {
		cfg.inputDir = args[0]
	}

	if raw := os.Getenv("ENGINE_WORKERS"); raw != "" {
		workers, err := strconv.Atoi(raw)
		if err != nil || workers < minWorkers || workers > maxWorkers {
			return engineConfig{}, fmt.Errorf("ENGINE_WORKERS deve ser um inteiro entre %d e %d", minWorkers, maxWorkers)
		}
		cfg.workers = workers
	}

	return cfg, nil
}
