<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadService
{
    // Nome, ordem e conteúdo distinguem uma repetição de um uso conflitante da chave.
    public function receive(string $id, array $files): bool
    {
        $manifest = array_map(fn ($file) => [
            $file->getClientOriginalName(), hash_file('sha256', $file->getRealPath()),
        ], $files);
        $fingerprint = hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR));

        // A chave única reserva todos os registros antes de expor o primeiro TXT ao Go.
        $created = DB::transaction(function () use ($id, $fingerprint, $files) {
            $created = DB::table('upload_requests')->insertOrIgnore([
                'id' => $id, 'fingerprint' => $fingerprint,
            ]);
            if (! $created) {
                abort_if(DB::table('upload_requests')->where('id', $id)->value('fingerprint') !== $fingerprint,
                    409, 'Esta chave já foi usada com outros arquivos.');

                foreach (DB::table('file_processings')->where('batch_id', $id)->pluck('id') as $fileId) {
                    ProcessingService::event($fileId, 'replayed', 'Reenvio reconhecido. O arquivo foi mantido no mesmo lote.');
                }

                return false;
            }

            $now = now();
            foreach ($files as $file) {
                $name = preg_replace('/[^\pL\pN._-]+/u', '-', $file->getClientOriginalName());
                $name = mb_strcut($name ?: 'arquivo.txt', 0, 210, 'UTF-8');
                if (! str_ends_with(strtolower($name), '.txt')) {
                    $name .= '.txt';
                }
                $fileId = DB::table('file_processings')->insertGetId([
                    'batch_id' => $id,
                    'batch_start_ms' => $now->getTimestampMs(),
                    'original_name' => $file->getClientOriginalName(),
                    'expected_bytes' => $file->getSize(),
                    'stored_name' => Str::uuid().'--'.$name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                ProcessingService::event($fileId, 'queued', 'Arquivo recebido e colocado na fila.');
            }

            return true;
        });

        $this->publish($id, $files);

        return $created;
    }

    private function publish(string $id, array $files): void
    {
        $disk = Storage::disk('incoming');
        $disk->makeDirectory('ready');
        $rows = DB::table('file_processings')->where('batch_id', $id)->orderBy('id')->get();
        foreach ($rows as $i => $row) {
            $ready = 'ready/'.$row->stored_name;
            if ($row->status !== 'queued' || $disk->exists($ready)) {
                continue;
            }

            // O Go só observa ready. A mudança de nome ocorre no mesmo volume após a gravação.
            $temp = $files[$i]->storeAs('staging', (string) Str::uuid(), 'incoming');
            abort_if($temp === false, 500);
            try {
                DB::transaction(function () use ($row, $disk, $ready, $temp) {
                    // No SQLite, esta escrita serializa duas tentativas antes de consultar o disco.
                    $queued = DB::table('file_processings')->where('id', $row->id)
                        ->where('status', 'queued')->update(['status' => 'queued']);
                    if ($queued && ! $disk->exists($ready)) {
                        abort_unless($disk->move($temp, $ready), 500);
                    }
                });
            } finally {
                if ($disk->exists($temp)) {
                    $disk->delete($temp);
                }
            }
        }

    }
}
