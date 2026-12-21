package main

import (
	"log"
	"path/filepath"
	"sync/atomic"
	"time"
)

// active permite que a rotina de métricas conte os trabalhos em andamento.
var active atomic.Int64

// processFile retorna true quando o resultado foi confirmado pelo Laravel
// (ou registrado nos logs locais sem endpoint). False permite tentar de novo.
func processFile(inputDir, path string) bool {
	active.Add(1)
	defer active.Add(-1)

	name := filepath.Base(path)
	result := report{Name: name, Status: "processing"}

	// O primeiro POST pergunta se o Laravel já tem um estado final para o arquivo.
	alreadyFinished, err := sendReport(inputDir, result)
	if err != nil {
		log.Printf("arquivo=%q início: %v", name, err)
		return false
	}
	if alreadyFinished {
		return true
	}

	// Medimos só a leitura; as chamadas HTTP ficam fora desse tempo.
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

	// O arquivo só sai da lista pendente depois da confirmação do resultado.
	if _, err := sendReport(inputDir, result); err != nil {
		log.Printf("arquivo=%q resultado: %v", name, err)
		return false
	}
	return true
}
