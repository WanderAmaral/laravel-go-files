package main

import (
	"fmt"
	"log"
	"os"
	"time"
)

// run prepara a engine e repete a verificação da pasta de entrada.
func run(args []string) error {
	cfg, err := loadConfig(args)
	if err != nil {
		return err
	}
	if err := os.MkdirAll(cfg.inputDir, 0o755); err != nil {
		return fmt.Errorf("não foi possível preparar a pasta de entrada: %w", err)
	}

	log.Printf("engine observando arquivos .txt em %s com %d worker(s)", cfg.inputDir, cfg.workers)
	if os.Getenv("PROCESSING_URL") != "" {
		go publishMetrics(cfg.inputDir, cfg.workers)
	}

	// O mapa evita reler a mesma versão do arquivo em cada varredura.
	// Após reinício, o Laravel consulta o resultado persistido no SQLite.
	processed := make(map[string]fileVersion)
	for {
		if err := processReadyFiles(cfg.inputDir, processed, cfg.workers); err != nil {
			log.Printf("erro ao verificar a pasta de entrada: %v", err)
		}
		time.Sleep(pollInterval)
	}
}
