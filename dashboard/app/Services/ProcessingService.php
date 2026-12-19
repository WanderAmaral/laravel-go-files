<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProcessingService
{
    // Retorna false quando o Go deve ignorar um arquivo já finalizado.
    public function record(array $data): bool
    {
        $name = $data['stored_name'];
        $file = DB::table('file_processings')->where('stored_name', $name);
        $now = now();
        if ($data['status'] === 'processing') {
            // Arquivos antigos podem existir no volume sem um registro de upload.
            abort_unless(Storage::disk('incoming')->exists('ready/'.$name), 404);
            DB::table('file_processings')->insertOrIgnore([
                'stored_name' => $name,
                'original_name' => Str::after($name, '--'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $started = (clone $file)->where('status', 'queued')->update([
                'status' => 'processing', 'started_at' => $now, 'updated_at' => $now,
            ]);

            return $started || $file->value('status') === 'processing';
        }

        $failed = $data['status'] === 'failed';
        $updated = (clone $file)->where('status', 'processing')->update([
            'status' => $data['status'],
            'total_lines' => $failed ? null : $data['total_lines'],
            'total_bytes' => $failed ? null : $data['total_bytes'],
            'processing_time_ms' => $data['processing_time_ms'],
            'error_message' => $failed ? 'Erro ao ler o arquivo.' : null,
            'finished_at' => $now,
            'reported_ms' => $now->getTimestampMs(),
            'updated_at' => $now,
        ]);

        // Uma confirmação perdida pode repetir o POST. Aceitamos só o mesmo resultado.
        if (! $updated) {
            $file->where('status', $data['status'])->where('processing_time_ms', $data['processing_time_ms']);
            if (! $failed) {
                $file->where('total_lines', $data['total_lines'])->where('total_bytes', $data['total_bytes']);
            }
            abort_unless($file->exists(), 409);
        }

        return true;
    }
}
