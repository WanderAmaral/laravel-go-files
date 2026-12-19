package main

import "sync"

// O caminho sequencial também é a referência do benchmark.
func runBatch(n, workers int, process func(int)) {
	if workers <= 1 || n <= 1 {
		for i := range n {
			process(i)
		}
		return
	}
	// O canal sem buffer entrega cada índice ao próximo worker disponível.
	jobs := make(chan int)
	var wg sync.WaitGroup
	for range min(n, workers) {
		wg.Go(func() {
			for i := range jobs {
				process(i)
			}
		})
	}
	for i := range n {
		jobs <- i
	}
	// Fechar o canal encerra os loops dos workers. Wait aguarda as tarefas em curso.
	close(jobs)
	wg.Wait()
}
