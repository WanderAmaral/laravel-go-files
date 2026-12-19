package main

import (
	"bytes"
	"encoding/json"
	"fmt"
	"net/http"
	"os"
	"path/filepath"
	"time"
)

// Os nomes JSON correspondem às regras de ReportRequest no Laravel.
type report struct {
	Name     string  `json:"stored_name"`
	Status   string  `json:"status"`
	Lines    int64   `json:"total_lines"`
	Bytes    int64   `json:"total_bytes"`
	Duration float64 `json:"processing_time_ms"`
}

var client = http.Client{Timeout: 5 * time.Second}

// Sem PROCESSING_URL, a execução local só registra as contagens nos logs.
func sendReport(dir string, data report) (bool, error) {
	url := os.Getenv("PROCESSING_URL")
	if url == "" {
		return false, nil
	}
	// Releitura por requisição permite que o dashboard troque o token ao reiniciar.
	token, err := os.ReadFile(filepath.Join(dir, "..", ".engine-token"))
	if err != nil {
		return false, err
	}
	body, err := json.Marshal(data)
	if err != nil {
		return false, err
	}
	req, err := http.NewRequest(http.MethodPost, url, bytes.NewReader(body))
	if err != nil {
		return false, err
	}
	req.Header.Set("Authorization", "Bearer "+string(token))
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Accept", "application/json")
	res, err := client.Do(req)
	if err != nil {
		return false, err
	}
	defer res.Body.Close()
	if res.StatusCode != 200 && res.StatusCode != 204 {
		return false, fmt.Errorf("dashboard: %s", res.Status)
	}
	// ProcessingController devolve 204 se o arquivo já atingiu um estado final.
	return res.StatusCode == 204, nil
}
