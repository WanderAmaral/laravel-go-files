package main

import (
	"encoding/json"
	"maps"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"slices"
	"strings"
	"sync"
	"testing"
)

func TestProcessingAndRestart(t *testing.T) {
	root := t.TempDir()
	dir := filepath.Join(root, "ready")
	if err := os.Mkdir(dir, 0755); err != nil {
		t.Fatal(err)
	}
	for name, content := range map[string]string{".engine-token": "test", "ready/example.txt": "a\r\nb\nc"} {
		if err := os.WriteFile(filepath.Join(root, name), []byte(content), 0600); err != nil {
			t.Fatal(err)
		}
	}
	calls := 0
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		calls++
		var data report
		if err := json.NewDecoder(r.Body).Decode(&data); err != nil {
			t.Error(err)
		}
		if r.Header.Get("Authorization") != "Bearer test" || data.Name != "example.txt" {
			t.Error("invalid request")
		}
		switch calls {
		case 1:
			w.WriteHeader(503)
		case 2:
			if data.Status != "processing" {
				t.Error(data)
			}
		case 3:
			if data.Status != "completed" || data.Lines != 3 || data.Bytes != 6 {
				t.Error(data)
			}
		case 4:
			w.WriteHeader(204)
		default:
			t.Error("unexpected duplicate")
		}
	}))
	defer server.Close()
	t.Setenv("PROCESSING_URL", server.URL)
	processed := map[string]fileVersion{}
	for _, cache := range []map[string]fileVersion{processed, processed, processed, {}} {
		if err := processReadyFiles(dir, cache, 2); err != nil {
			t.Fatal(err)
		}
	}
	if calls != 4 {
		t.Fatalf("calls=%d", calls)
	}
}

func TestConcurrentReportsRetryOnlyFailedDelivery(t *testing.T) {
	root := t.TempDir()
	dir := filepath.Join(root, "ready")
	if err := os.Mkdir(dir, 0755); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(root, ".engine-token"), []byte("test"), 0600); err != nil {
		t.Fatal(err)
	}
	names := []string{"a.txt", "b.txt", "c.txt", "d.txt"}
	for i, name := range names {
		if err := os.WriteFile(filepath.Join(dir, name), make([]byte, i), 0600); err != nil {
			t.Fatal(err)
		}
	}
	var mu sync.Mutex
	attempts := map[string]int{}
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		var data report
		if err := json.NewDecoder(r.Body).Decode(&data); err != nil {
			t.Error(err)
			return
		}
		if data.Status == "processing" {
			return
		}
		mu.Lock()
		defer mu.Unlock()
		if data.Status != "completed" || data.Bytes != int64(slices.Index(names, data.Name)) {
			t.Error(data)
		}
		attempts[data.Name]++
		if data.Name == "b.txt" && attempts[data.Name] == 1 {
			w.WriteHeader(503)
		}
	}))
	defer server.Close()
	t.Setenv("PROCESSING_URL", server.URL)
	cache := map[string]fileVersion{}
	for _, want := range []int{3, 4, 4} {
		if err := processReadyFiles(dir, cache, 4); err != nil {
			t.Fatal(err)
		}
		if len(cache) != want {
			t.Fatalf("cached=%d want=%d", len(cache), want)
		}
	}
	mu.Lock()
	defer mu.Unlock()
	if !maps.Equal(attempts, map[string]int{"a.txt": 1, "b.txt": 2, "c.txt": 1, "d.txt": 1}) {
		t.Error(attempts)
	}
}

func TestLineBoundaries(t *testing.T) {
	path := filepath.Join(t.TempDir(), "linhas.txt")
	for _, tc := range []struct {
		content string
		want    int64
	}{
		{"", 0}, {"\n", 1}, {"a\r\nb\r\n", 2}, {"fim", 1}, {"\n\n", 2},
		{strings.Repeat("x", 65535) + "\r\núltima", 2},
	} {
		if err := os.WriteFile(path, []byte(tc.content), 0600); err != nil {
			t.Fatal(err)
		}
		lines, size, err := countFile(path)
		if err != nil || lines != tc.want || size != int64(len(tc.content)) {
			t.Fatalf("lines=%d want=%d bytes=%d err=%v", lines, tc.want, size, err)
		}
	}
}
