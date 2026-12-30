//go:build !linux

package main

import "context"

// As métricas de processo dependem do Linux usado no contêiner.
func publishMetrics(context.Context, engineConfig) {}
