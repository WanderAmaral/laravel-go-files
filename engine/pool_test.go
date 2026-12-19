package main

import (
	"sync"
	"testing"
	"time"
)

func TestWorkerLimit(t *testing.T) {
	const workers = 4
	var visits [17]int
	var mu sync.Mutex
	active, peak := 0, 0
	ready := make(chan struct{})
	release := make(chan struct{})
	done := make(chan struct{})
	go func() {
		defer close(done)
		runBatch(len(visits), workers, func(i int) {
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
		t.Error("workers did not overlap")
	}
	close(release)
	<-done
	if peak != workers || active != 0 {
		t.Fatalf("peak=%d active=%d", peak, active)
	}
	for i, n := range visits {
		if n != 1 {
			t.Fatalf("job %d visited %d times", i, n)
		}
	}
}
