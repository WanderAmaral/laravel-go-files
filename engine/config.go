package main

import (
	"fmt"
	"os"
	"strconv"
)

const (
	defaultInputDir = "./incoming/ready"
	minWorkers      = 1
	maxWorkers      = 64
)

// engineConfig reúne as opções que controlam a execução da engine.
type engineConfig struct {
	inputDir string
	workers  int
}

// loadConfig usa a primeira posição da linha de comando como pasta de entrada.
// ENGINE_WORKERS define quantos arquivos podem ser processados ao mesmo tempo.
func loadConfig(args []string) (engineConfig, error) {
	cfg := engineConfig{inputDir: defaultInputDir, workers: minWorkers}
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
