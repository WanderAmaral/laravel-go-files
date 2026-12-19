<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ActivityService
{
    public function snapshot(?string $selected): array
    {
        $files = DB::table('file_processings');

        $disk = Storage::disk('incoming');
        $engine = $disk->exists('.engine.json') ? json_decode($disk->get('.engine.json'), true) : null;
        if (($engine['updated'] ?? 0) < time() - 5) {
            $engine = null;
        }

        // O intervalo entre início e último retorno inclui a fila e evita somar leituras simultâneas.
        $last = $selected ?? (clone $files)->whereNotNull('batch_id')->latest('id')->value('batch_id');
        $batch = null;
        if ($last) {
            $batch = (clone $files)->where('batch_id', $last)->selectRaw(
                'count(*) as files, sum(case when status = ? then 1 else 0 end) as failures, count(reported_ms) as done, sum(total_bytes) as bytes,
                 sum(total_lines) as lines, max(reported_ms) - min(batch_start_ms) as elapsed', ['failed']
            )->first();
            abort_if(! $batch->files, 404);
            if ($batch->done < $batch->files) {
                $batch->elapsed = null;
            }
        }

        return [
            'selected' => $selected,
            'engine' => $engine,
            'batch' => $batch,
            'counts' => (clone $files)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status'),
            'recent' => $selected ? $files->where('batch_id', $selected)->orderBy('id')->get()
                : $files->latest('id')->limit(20)->get(),
        ];
    }
}
