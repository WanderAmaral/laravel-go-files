package main

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"os"
	"path/filepath"
	"time"
)

// Os nomes JSON correspondem às regras de ReportRequest no Laravel.
type report struct {
	Name        string  `json:"stored_name"`
	Status      string  `json:"status"`
	WorkerID    string  `json:"worker_id"`
	Workers     int     `json:"workers"`
	RetryReason string  `json:"retry_reason,omitempty"`
	BytesRead   int64   `json:"bytes_read,omitempty"`
	Lines       int64   `json:"total_lines"`
	Bytes       int64   `json:"total_bytes"`
	Duration    float64 `json:"processing_time_ms"`
}

var client = http.Client{Timeout: 5 * time.Second}

// Um 204 interrompe a leitura sem registrar falha, inclusive no cancelamento.
var errFinished = errors.New("arquivo já finalizado ou cancelado")

type statusError int

func (s statusError) Error() string {
	return fmt.Sprintf("dashboard: %d %s", s, http.StatusText(int(s)))
}

// Sem PROCESSING_URL, a execução local só registra as contagens nos logs.
func (cfg engineConfig) sendReport(ctx context.Context, data report) error {
	if cfg.url == "" {
		return nil
	}
	// Releitura por requisição permite que o dashboard troque o token ao reiniciar.
	token, err := os.ReadFile(filepath.Join(cfg.inputDir, "..", ".engine-token"))
	if err != nil {
		return err
	}
	data.WorkerID = cfg.workerID
	data.Workers = cfg.workers
	body, err := json.Marshal(data)
	if err != nil {
		return err
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, cfg.url, bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Authorization", "Bearer "+string(bytes.TrimSpace(token)))
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Accept", "application/json")
	res, err := client.Do(req)
	if err != nil {
		return err
	}
	defer res.Body.Close()
	switch res.StatusCode {
	case http.StatusOK:
		return nil
	case http.StatusNoContent:
		return errFinished
	default:
		return statusError(res.StatusCode)
	}
}
