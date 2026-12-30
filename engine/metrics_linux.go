package main

import (
	"context"
	"encoding/json"
	"fmt"
	"log"
	"os"
	"path/filepath"
	"syscall"
	"time"
)

type snapshot struct {
	Updated int64   `json:"updated"`
	Workers int     `json:"workers"`
	Active  int64   `json:"active"`
	CPU     float64 `json:"cpu"`
	RSS     int64   `json:"rss"`
}

func sample() (time.Duration, int64, error) {
	var usage syscall.Rusage
	if err := syscall.Getrusage(syscall.RUSAGE_SELF, &usage); err != nil {
		return 0, 0, err
	}
	data, err := os.ReadFile("/proc/self/statm")
	if err != nil {
		return 0, 0, err
	}
	var total, resident int64
	if _, err := fmt.Sscan(string(data), &total, &resident); err != nil {
		return 0, 0, err
	}
	return time.Duration(usage.Utime.Nano() + usage.Stime.Nano()), resident * int64(os.Getpagesize()), nil
}

func publishMetrics(ctx context.Context, cfg engineConfig) {
	path := filepath.Join(cfg.inputDir, "..", ".engine.json")
	// Cada instância prepara seu próprio arquivo antes de substituir a amostra.
	temp := path + "." + cfg.workerID + ".tmp"
	defer os.Remove(temp)
	previous, _, err := sample()
	if err != nil {
		log.Print(err)
		return
	}
	last := time.Now()
	ticker := time.NewTicker(time.Second)
	defer ticker.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
		}
		cpu, rss, err := sample()
		if err != nil {
			log.Print(err)
			continue
		}
		now := time.Now()
		// Tempo de CPU dividido pelo tempo real. 100% equivale a um núcleo ocupado.
		percent := 100 * float64(cpu-previous) / float64(now.Sub(last))
		data, err := json.Marshal(snapshot{now.Unix(), cfg.workers, active.Load(), percent, rss})
		last, previous = now, cpu
		if err == nil {
			err = os.WriteFile(temp, data, 0600)
		}
		if err == nil {
			// ActivityService sempre enxerga uma amostra completa, inclusive durante a troca.
			err = os.Rename(temp, path)
		}
		if err != nil {
			log.Print(err)
		}
	}
}
