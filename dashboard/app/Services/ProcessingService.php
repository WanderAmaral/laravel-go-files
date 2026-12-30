<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProcessingService
{
    private const LEASE_SECONDS = 15;

    private const RETRY_REASONS = [
        'timeout' => 'tempo de espera esgotado',
        'network' => 'falha de rede',
        'unavailable' => 'serviço indisponível',
        'auth' => 'falha de autenticação',
    ];

    // Retorna false quando a engine deve parar de ler este arquivo (HTTP 204).
    public function record(array $data): bool
    {
        $starting = $data['status'] === 'processing';
        $ready = $starting && Storage::disk('incoming')->fileExists('ready/'.$data['stored_name']);

        return DB::transaction(function () use ($data, $starting, $ready) {
            $file = $this->fileForUpdate($data, $ready);
            if (in_array($file->status, ['completed', 'failed', 'cancelled'])) {
                return $this->alreadyFinished($file, $data);
            }

            $reserved = $file->status === 'processing' && $file->lease_until > now()->toDateTimeString();
            if ($starting) {
                abort_unless($ready, 404);
                abort_if($reserved && $file->worker_id !== $data['worker_id'], 423);
                $this->start($file, $data, $reserved);

                return true;
            }

            abort_unless($file->status === 'processing', 409);
            abort_unless($reserved && $file->worker_id === $data['worker_id'], 423);
            if ($data['status'] === 'progress') {
                abort_if($file->expected_bytes !== null && $data['bytes_read'] > $file->expected_bytes, 422);
                DB::table('file_processings')->where('id', $file->id)->update([
                    'bytes_read' => max($file->bytes_read, $data['bytes_read']),
                    'lease_until' => now()->addSeconds(self::LEASE_SECONDS),
                ]);

                return true;
            }

            $this->finish($file, $data);

            return true;
        });
    }

    private function fileForUpdate(array $data, bool $ready): object
    {
        $name = $data['stored_name'];
        $query = DB::table('file_processings')->where('stored_name', $name);

        // A primeira escrita serializa os concorrentes no SQLite, antes de ler o estado.
        if ($ready) {
            // Um TXT antigo no volume pode ainda não ter registro de upload.
            DB::table('file_processings')->insertOrIgnore([
                'stored_name' => $name,
                'original_name' => Str::after($name, '--'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            (clone $query)->where('status', 'processing')->where('worker_id', $data['worker_id'])
                ->update(['updated_at' => now()]);
        }

        $file = $query->first();
        abort_unless($file, 404);

        return $file;
    }

    private function start(object $file, array $data, bool $reserved): void
    {
        // Renovar uma reserva válida sem erro não conta como nova leitura.
        $newAttempt = ! $reserved || isset($data['retry_reason']);
        $now = now();
        DB::table('file_processings')->where('id', $file->id)->update([
            'status' => 'processing',
            'worker_id' => $data['worker_id'],
            'workers' => $data['workers'],
            'lease_until' => $now->copy()->addSeconds(self::LEASE_SECONDS),
            'started_at' => $file->started_at ?? $now,
            'updated_at' => $now,
            'attempts' => $file->attempts + (int) $newAttempt,
            'bytes_read' => $newAttempt ? 0 : $file->bytes_read,
        ]);

        if ($newAttempt) {
            $first = $file->status === 'queued';
            $reason = self::RETRY_REASONS[$data['retry_reason'] ?? ''] ?? null;
            $message = $first ? 'Leitura iniciada' : 'Leitura retomada';
            self::event($file->id, $first ? 'started' : 'retried', $message.($reason ? ' após '.$reason : '').'.');
        }
    }

    private function finish(object $file, array $data): void
    {
        $failed = $data['status'] === 'failed';
        $now = now();
        DB::table('file_processings')->where('id', $file->id)->update([
            'status' => $data['status'],
            'total_lines' => $failed ? null : $data['total_lines'],
            'total_bytes' => $failed ? null : $data['total_bytes'],
            'bytes_read' => $failed ? $file->bytes_read : $data['total_bytes'],
            'processing_time_ms' => $data['processing_time_ms'],
            'error_message' => $failed ? 'Erro ao ler o arquivo.' : null,
            'lease_until' => null,
            'finished_at' => $now,
            'reported_ms' => $now->getTimestampMs(),
        ]);
        self::event($file->id, $data['status'], $failed ? 'Erro ao ler o arquivo.' : 'Leitura concluída e resultado salvo.');
    }

    private function alreadyFinished(object $file, array $data): bool
    {
        if ($file->status === 'cancelled' || $data['status'] === 'progress') {
            return false;
        }
        if ($data['status'] === 'processing') {
            // Uma reinicialização comum recebe 204 sem gerar eventos para todo o histórico.
            if (isset($data['retry_reason']) && $file->worker_id === $data['worker_id']) {
                $reason = self::RETRY_REASONS[$data['retry_reason']];
                self::event($file->id, 'recovered', 'Resultado já salvo. Confirmação recuperada após '.$reason.'.');
            }

            return false;
        }

        // A duração é uma medição da primeira leitura. Só o resultado define igualdade.
        abort_unless($file->worker_id === $data['worker_id'], 423);
        abort_unless($file->status === $data['status'], 409);
        if ($file->status === 'completed') {
            abort_unless($file->total_lines === (int) $data['total_lines']
                && $file->total_bytes === (int) $data['total_bytes'], 409);
        }

        return true;
    }

    public function cancel(string $batch): int
    {
        return DB::transaction(function () use ($batch) {
            $files = DB::table('file_processings')->where('batch_id', $batch);
            $now = now();
            $cancelled = (clone $files)->whereIn('status', ['queued', 'processing'])->update([
                'status' => 'cancelled',
                'lease_until' => null,
                'finished_at' => $now,
                'reported_ms' => $now->getTimestampMs(),
                'updated_at' => $now,
            ]);

            if ($cancelled) {
                foreach ($files->where('status', 'cancelled')->pluck('id') as $id) {
                    self::event($id, 'cancelled', 'Processamento cancelado pelo usuário.');
                }
            }

            return $cancelled;
        });
    }

    public static function event(int $fileId, string $event, string $message): void
    {
        DB::table('processing_events')->insert([
            'file_processing_id' => $fileId,
            'event' => $event,
            'message' => $message,
            'created_at' => now(),
        ]);
    }
}
