//go:build !linux

package main

// As métricas de processo dependem do Linux usado no contêiner.
func publishMetrics(string, int) {}
