package main

import (
	"context"
	"encoding/json"
	"errors"
	"maps"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"strings"
	"sync"
	"testing"
	"time"
)

// O servidor guarda a sequência dos POSTs. A função de cada teste escolhe
// quando o Laravel confirma, recusa ou perde uma resposta.
func testEngine(t *testing.T, files map[string]string, respond func(report) int) (engineConfig, func() []report) {
	t.Helper()
	root := t.TempDir()
	dir := filepath.Join(root, "ready")
	if err := os.Mkdir(dir, 0755); err != nil {
		t.Fatal(err)
	}
	if err := os.WriteFile(filepath.Join(root, ".engine-token"), []byte("test\n"), 0600); err != nil {
		t.Fatal(err)
	}
	for name, content := range files {
		if err := os.WriteFile(filepath.Join(dir, name), []byte(content), 0600); err != nil {
			t.Fatal(err)
		}
	}

	var mu sync.Mutex
	var calls []report
	validID := regexp.MustCompile("^[0-9a-f]{32}$")
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		var data report
		if err := json.NewDecoder(r.Body).Decode(&data); err != nil {
			t.Error(err)
			return
		}
		if r.Method != "POST" || r.Header.Get("Authorization") != "Bearer test" ||
			!validID.MatchString(data.WorkerID) || data.Workers != 4 {
			t.Errorf("requisição inválida: %+v", data)
		}
		mu.Lock()
		defer mu.Unlock()
		calls = append(calls, data)
		w.WriteHeader(respond(data))
	}))
	t.Cleanup(server.Close)
	t.Setenv("PROCESSING_URL", server.URL)
	t.Setenv("ENGINE_WORKERS", "4")
	cfg, err := loadConfig([]string{dir})
	if err != nil {
		t.Fatal(err)
	}
	return cfg, func() []report {
		mu.Lock()
		defer mu.Unlock()
		return slices.Clone(calls)
	}
}

func scan(t *testing.T, cfg engineConfig, cache map[string]fileState) {
	t.Helper()
	if err := processReadyFiles(t.Context(), cfg, cache); err != nil {
		t.Fatal(err)
	}
}

// Antecipamos a próxima tentativa para os testes não precisarem dormir.
func retryNow(t *testing.T, cache map[string]fileState, path string) {
	t.Helper()
	state := cache[path]
	if state.retry.next.IsZero() {
		t.Fatal("não havia nova tentativa agendada")
	}
	state.retry.next = time.Unix(1, 0)
	cache[path] = state
}

func TestFalhaAntesDeGravarRepeteApenasOArquivoPendente(t *testing.T) {
	refused := false
	files := map[string]string{"a.txt": "A", "b.txt": "BB", "c.txt": "CCC", "d.txt": "DDDD"}
	cfg, calls := testEngine(t, files, func(r report) int {
		if r.Name == "b.txt" && r.Status == "completed" && !refused {
			refused = true
			return 503
		}
		return 200
	})
	cache := map[string]fileState{}
	scan(t, cfg, cache)
	path := filepath.Join(cfg.inputDir, "b.txt")
	if retry := cache[path].retry; retry.delay != time.Second || retry.reason != "unavailable" {
		t.Fatalf("esperava nova tentativa após 503, obtive %+v", retry)
	}
	retryNow(t, cache, path)
	scan(t, cfg, cache)
	scan(t, cfg, cache)

	conclusions := map[string]int{}
	for _, r := range calls() {
		if r.Status == "completed" {
			if r.Bytes != int64(len(files[r.Name])) {
				t.Errorf("contagem inválida: %+v", r)
			}
			conclusions[r.Name]++
		}
	}
	if !maps.Equal(conclusions, map[string]int{"a.txt": 1, "b.txt": 2, "c.txt": 1, "d.txt": 1}) {
		t.Fatalf("envios de resultados: %v", conclusions)
	}
	if got := calls(); len(got) != 10 || got[8].RetryReason != "unavailable" || got[9].RetryReason != "" {
		t.Fatalf("o motivo deve aparecer só na retomada: %+v", got)
	}
}

func TestRespostaPerdidaAposGravarEReinicioPreservamOResultado(t *testing.T) {
	saved := false
	cfg, calls := testEngine(t, map[string]string{"a.txt": "a\r\nb\nc"}, func(r report) int {
		if saved {
			return 204
		}
		if r.Status == "completed" {
			saved = true
			// O servidor gravou o resultado, mas a conexão caiu antes da resposta.
			panic(http.ErrAbortHandler)
		}
		return 200
	})
	cache := map[string]fileState{}
	scan(t, cfg, cache)
	retryNow(t, cache, filepath.Join(cfg.inputDir, "a.txt"))
	scan(t, cfg, cache)
	scan(t, cfg, cache)

	restarted, err := loadConfig([]string{cfg.inputDir})
	if err != nil {
		t.Fatal(err)
	}
	scan(t, restarted, map[string]fileState{})
	got := calls()
	if len(got) != 4 || got[0].Status != "processing" || got[1].Status != "completed" ||
		got[1].Lines != 3 || got[1].Bytes != 6 || got[2].Status != "processing" ||
		got[2].RetryReason != "network" || got[3].Status != "processing" {
		t.Fatalf("esperava um único resultado e duas consultas posteriores: %+v", got)
	}
	if got[0].WorkerID != got[1].WorkerID || got[1].WorkerID != got[2].WorkerID ||
		got[2].WorkerID == got[3].WorkerID {
		t.Fatal("o identificador da instância deve mudar somente ao reiniciar")
	}
}

func TestProgressoEmBytesEInterrupcaoEntreBlocos(t *testing.T) {
	for _, tc := range []struct {
		name      string
		code      int
		wantRetry bool
	}{
		{"concluir", 200, false},
		{"cancelar", 204, false},
		{"reserva perdida", 423, true},
		{"dashboard indisponível", 503, true},
	} {
		t.Run(tc.name, func(t *testing.T) {
			content := strings.Repeat("x", 2*readBufferSize) + "\n"
			cfg, calls := testEngine(t, map[string]string{"a.txt": content}, func(r report) int {
				if r.Status == "progress" {
					return tc.code
				}
				return 200
			})
			cfg.progressInterval = 0 // um relatório por bloco, sem depender do relógio
			cache := map[string]fileState{}
			scan(t, cfg, cache)
			got := calls()
			if len(got) < 2 || got[1].Status != "progress" || got[1].BytesRead != readBufferSize {
				t.Fatalf("primeiro bloco incorreto: %+v", got)
			}
			if tc.code == 200 {
				if len(got) != 5 || got[2].BytesRead != 2*readBufferSize ||
					got[3].BytesRead != int64(len(content)) || got[4].Status != "completed" {
					t.Fatalf("progresso incompleto: %+v", got)
				}
			} else if len(got) != 2 {
				t.Fatalf("a leitura deveria parar sem enviar resultado: %+v", got)
			}
			state := cache[filepath.Join(cfg.inputDir, "a.txt")]
			if !state.retry.next.IsZero() != tc.wantRetry {
				t.Fatalf("agendamento incorreto: %+v", state.retry)
			}
		})
	}
}

func TestParadaInterrompeHTTPESaiSemRegistrarFalha(t *testing.T) {
	ctx, cancel := context.WithCancel(t.Context())
	defer cancel()
	cfg, calls := testEngine(t, map[string]string{"a.txt": "exemplo"}, func(r report) int {
		cancel()
		return 200
	})
	if err := run(ctx, []string{cfg.inputDir}); err != nil {
		t.Fatal(err)
	}
	if got := calls(); len(got) != 1 || got[0].Status != "processing" || active.Load() != 0 {
		t.Fatalf("a parada deveria encerrar os workers sem outros envios: %+v", got)
	}
}

func TestArquivoAusenteAposReservaInformaFalhaDeLeitura(t *testing.T) {
	cfg, calls := testEngine(t, nil, func(report) int { return 200 })
	path := filepath.Join(cfg.inputDir, "ausente.txt")
	if err := cfg.processFile(t.Context(), path, ""); err != nil {
		t.Fatal(err)
	}
	if got := calls(); len(got) != 2 || got[0].Status != "processing" || got[1].Status != "failed" {
		t.Fatalf("esperava confirmação da falha de leitura: %+v", got)
	}
}

func TestModoLocalProcessaSomenteTXTESemToken(t *testing.T) {
	t.Setenv("PROCESSING_URL", "")
	t.Setenv("ENGINE_WORKERS", "1")
	cfg, err := loadConfig([]string{t.TempDir()})
	if err != nil {
		t.Fatal(err)
	}
	for _, name := range []string{"ok.TXT", "ignorar.csv"} {
		if err := os.WriteFile(filepath.Join(cfg.inputDir, name), []byte("abc"), 0600); err != nil {
			t.Fatal(err)
		}
	}
	cache := map[string]fileState{}
	scan(t, cfg, cache)
	state, found := cache[filepath.Join(cfg.inputDir, "ok.TXT")]
	if !found || len(cache) != 1 || !state.retry.next.IsZero() {
		t.Fatalf("esperava um TXT processado localmente: %+v", cache)
	}
}

func TestCancelamentoDaEngineInterrompeLeitura(t *testing.T) {
	path := filepath.Join(t.TempDir(), "grande.txt")
	if err := os.WriteFile(path, make([]byte, 2*readBufferSize), 0600); err != nil {
		t.Fatal(err)
	}
	ctx, cancel := context.WithCancel(t.Context())
	defer cancel()
	blocks := 0
	_, _, err := countFile(ctx, path, func(int64) error {
		blocks++
		cancel()
		return nil
	})
	if !errors.Is(err, context.Canceled) || blocks != 1 {
		t.Fatalf("esperava cancelar após o primeiro bloco, recebi %d e %v", blocks, err)
	}
}

func TestLimitesDeLinhas(t *testing.T) {
	path := filepath.Join(t.TempDir(), "linhas.txt")
	for _, tc := range []struct {
		content string
		want    int64
	}{
		{"", 0}, {"\n", 1}, {"a\r\nb\r\n", 2}, {"fim", 1}, {"\n\n", 2},
		{strings.Repeat("x", readBufferSize-1) + "\r\núltima", 2},
	} {
		if err := os.WriteFile(path, []byte(tc.content), 0600); err != nil {
			t.Fatal(err)
		}
		lines, size, err := countFile(t.Context(), path, nil)
		if err != nil || lines != tc.want || size != int64(len(tc.content)) {
			t.Fatalf("linhas=%d esperado=%d bytes=%d erro=%v", lines, tc.want, size, err)
		}
	}
}
