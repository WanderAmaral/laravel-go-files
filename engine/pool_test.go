package main

import (
	"context"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

func TestPoolRespeitaLimiteEEntregaCadaIndiceUmaVez(t *testing.T) {
	const workers = 4
	var visits [17]int
	var mu sync.Mutex
	active, peak := 0, 0
	ready := make(chan struct{})
	release := make(chan struct{})
	done := make(chan struct{})
	go func() {
		defer close(done)
		runBatch(t.Context(), len(visits), workers, func(i int) {
			mu.Lock()
			visits[i]++
			active++
			peak = max(peak, active)
			if active == workers {
				select {
				case <-ready:
				default:
					close(ready)
				}
			}
			mu.Unlock()
			<-release
			mu.Lock()
			active--
			mu.Unlock()
		})
	}()
	select {
	case <-ready:
	case <-time.After(5 * time.Second):
		t.Error("os workers não trabalharam simultaneamente")
	}
	close(release)
	<-done
	if peak != workers || active != 0 {
		t.Fatalf("pico=%d ativos=%d", peak, active)
	}
	for i, n := range visits {
		if n != 1 {
			t.Fatalf("tarefa %d executada %d vezes", i, n)
		}
	}
}

func TestParadaDoPoolInterrompeDistribuicaoEAguardaWorkers(t *testing.T) {
	for _, workers := range []int{1, 4} {
		ctx, cancel := context.WithCancel(t.Context())
		var started, finished atomic.Int64
		runBatch(ctx, 100, workers, func(i int) {
			started.Add(1)
			cancel()
			finished.Add(1)
		})
		cancel()
		if started.Load() == 0 || started.Load() > int64(workers) || started.Load() != finished.Load() {
			t.Fatalf("workers=%d iniciadas=%d concluídas=%d", workers, started.Load(), finished.Load())
		}
	}
}
