package main

import (
	"strconv"
	"testing"

	"engine/internal/samples"
)

func TestGeneratedBatch(t *testing.T) {
	paths, err := samples.Generate(t.TempDir(), 2, 1)
	if err != nil {
		t.Fatal(err)
	}
	if len(paths) != 2 || paths[0] == paths[1] {
		t.Fatal(paths)
	}
	for _, path := range paths {
		lines, size, err := countFile(t.Context(), path, nil)
		if err != nil || lines != 8192 || size != 1048576 {
			t.Fatalf("%s: lines=%d bytes=%d err=%v", path, lines, size, err)
		}
	}
}

func BenchmarkSequential(b *testing.B) { benchmarkBatch(b, 1) }

func BenchmarkWorkers(b *testing.B) {
	for _, workers := range []int{2, 4, 8} {
		b.Run(strconv.Itoa(workers), func(b *testing.B) { benchmarkBatch(b, workers) })
	}
}

func benchmarkBatch(b *testing.B, workers int) {
	const count, sizeMiB = 8, 10
	const fileBytes = sizeMiB * samples.MiB
	paths, err := samples.Generate(b.TempDir(), count, sizeMiB)
	if err != nil {
		b.Fatal(err)
	}
	b.SetBytes(count * fileBytes)
	b.ReportAllocs()
	for b.Loop() {
		runBatch(b.Context(), len(paths), workers, func(i int) {
			path := paths[i]
			lines, size, err := countFile(b.Context(), path, nil)
			if err != nil || size != fileBytes || lines != fileBytes/samples.LineSize {
				b.Errorf("%s: lines=%d bytes=%d err=%v", path, lines, size, err)
			}
		})
	}
}
