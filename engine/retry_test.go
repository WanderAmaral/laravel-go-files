package main

import (
	"context"
	"errors"
	"os"
	"path/filepath"
	"testing"
	"time"
)

func TestEsperaProgressivaTemLimite(t *testing.T) {
	now := time.Unix(0, 0)
	var retry retryState
	for _, seconds := range []time.Duration{1, 2, 4, 8, 16, 30, 30} {
		retry = retry.schedule(now, "network")
		if retry.next.Sub(now) != seconds*time.Second {
			t.Fatalf("esperava aguardar %d segundos, recebi %v", seconds, retry.delay)
		}
		now = retry.next
	}
}

func TestMotivoDaNovaTentativa(t *testing.T) {
	for _, tc := range []struct {
		err    error
		reason string
		retry  bool
	}{
		{context.DeadlineExceeded, "timeout", true},
		{errors.New("conexão interrompida"), "network", true},
		{statusError(401), "auth", true},
		{statusError(404), "unavailable", true},
		{statusError(408), "timeout", true},
		{statusError(409), "", false},
		{statusError(422), "", false},
		{statusError(423), "", true},
		{statusError(429), "unavailable", true},
		{statusError(503), "unavailable", true},
	} {
		if reason, retry := retryReason(tc.err); reason != tc.reason || retry != tc.retry {
			t.Errorf("%v: motivo=%q repetir=%v", tc.err, reason, retry)
		}
	}
}

func TestEsperaNaoBloqueiaOutrosArquivosECacheDescartaRemovidos(t *testing.T) {
	cfg, calls := testEngine(t, map[string]string{"a.txt": "A"}, func(r report) int {
		if r.Name == "a.txt" {
			return 423
		}
		return 200
	})
	cache := map[string]fileState{}
	scan(t, cfg, cache)
	path := filepath.Join(cfg.inputDir, "a.txt")
	waiting := cache[path]
	if waiting.retry.next.IsZero() || waiting.retry.reason != "" {
		t.Fatalf("uma reserva ocupada pede espera sem erro de rede: %+v", waiting)
	}
	waiting.retry.next = time.Now().Add(time.Hour)
	cache[path] = waiting
	if err := os.WriteFile(filepath.Join(cfg.inputDir, "b.txt"), []byte("B"), 0600); err != nil {
		t.Fatal(err)
	}
	scan(t, cfg, cache)
	if got := calls(); len(got) != 3 || got[2].Name != "b.txt" || got[2].Status != "completed" {
		t.Fatalf("apenas b.txt deveria concluir: %+v", got)
	}
	if err := os.Remove(path); err != nil {
		t.Fatal(err)
	}
	scan(t, cfg, cache)
	if _, found := cache[path]; found || len(cache) != 1 {
		t.Fatal("arquivo removido permaneceu no cache")
	}
}

func TestConflitoInterrompeTentativasAteMudarAVersao(t *testing.T) {
	cfg, calls := testEngine(t, map[string]string{"a.txt": "A"}, func(report) int { return 409 })
	cache := map[string]fileState{}
	scan(t, cfg, cache)
	scan(t, cfg, cache)
	path := filepath.Join(cfg.inputDir, "a.txt")
	if !cache[path].retry.next.IsZero() || len(calls()) != 1 {
		t.Fatal("um conflito não deve gerar nova tentativa")
	}
	if err := os.WriteFile(path, []byte("outro conteúdo"), 0600); err != nil {
		t.Fatal(err)
	}
	scan(t, cfg, cache)
	if len(calls()) != 2 {
		t.Fatal("a nova versão deveria ser consultada")
	}
}

func TestTokenDisponivelNaProximaTentativa(t *testing.T) {
	cfg, calls := testEngine(t, map[string]string{"a.txt": "A"}, func(report) int { return 200 })
	token := filepath.Join(cfg.inputDir, "..", ".engine-token")
	if err := os.Remove(token); err != nil {
		t.Fatal(err)
	}
	cache := map[string]fileState{}
	scan(t, cfg, cache)
	if err := os.WriteFile(token, []byte("test"), 0600); err != nil {
		t.Fatal(err)
	}
	retryNow(t, cache, filepath.Join(cfg.inputDir, "a.txt"))
	scan(t, cfg, cache)
	if got := calls(); len(got) != 2 || got[0].RetryReason != "auth" || got[1].Status != "completed" {
		t.Fatalf("esperava retomada após a leitura do token: %+v", got)
	}
}
