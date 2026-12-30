package main

import (
	"context"
	"errors"
	"net"
	"net/http"
	"os"
	"time"
)

// A espera fica no cache do arquivo, sem ocupar um worker.
// O Laravel recebe o motivo no próximo POST processing.
type retryState struct {
	next   time.Time
	delay  time.Duration
	reason string
}

func (previous retryState) schedule(now time.Time, reason string) retryState {
	delay := min(30*time.Second, max(time.Second, 2*previous.delay))
	return retryState{next: now.Add(delay), delay: delay, reason: reason}
}

// Uma reserva de outro processo exige espera, mas não é falha de comunicação.
func retryReason(err error) (string, bool) {
	var status statusError
	var network net.Error
	var token *os.PathError
	switch {
	case errors.As(err, &status):
		switch {
		case status == http.StatusLocked:
			return "", true
		case status == http.StatusUnauthorized:
			return "auth", true
		case status == http.StatusRequestTimeout:
			return "timeout", true
		case status == http.StatusNotFound, status == http.StatusTooManyRequests, status >= 500:
			// Se o arquivo desapareceu (404), a próxima varredura elimina a pendência.
			return "unavailable", true
		default:
			// Inclui conflito (409) e dados incompatíveis com o contrato (422).
			return "", false
		}
	case errors.As(err, &token):
		return "auth", true
	case errors.As(err, &network) && network.Timeout():
		return "timeout", true
	case err == nil, errors.Is(err, errFinished), errors.Is(err, context.Canceled):
		return "", false
	default:
		return "network", true
	}
}
