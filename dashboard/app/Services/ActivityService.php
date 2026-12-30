<?php

namespace App\Services;

use Illuminate\Support\Collection;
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

        $id = $selected ?? (clone $files)->whereNotNull('batch_id')->latest('id')->value('batch_id');
        $items = $id ? (clone $files)->where('batch_id', $id)->orderBy('id')->get() : collect();
        abort_if($selected && $items->isEmpty(), 404);

        return [
            'selected' => $selected,
            'engine' => $engine,
            'batch' => $items->isEmpty() ? null : $this->summary($items),
            'counts' => (clone $files)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status'),
            'recent' => $selected ? $items : $files->latest('id')->limit(20)->get(),
            'runs' => $id ? $this->comparableRuns($id) : collect(),
            'events' => $selected ? DB::table('processing_events as e')
                ->join('file_processings as f', 'f.id', '=', 'e.file_processing_id')
                ->where('f.batch_id', $selected)->latest('e.id')->limit(50)
                ->get(['e.created_at', 'e.event', 'e.message', 'f.original_name']) : collect(),
        ];
    }

    private function summary(Collection $items): object
    {
        // Os workers se sobrepõem. Somar o tempo de cada arquivo distorceria a duração do lote.
        $done = $items->whereNotNull('reported_ms')->count();

        return (object) [
            'id' => $items->first()->batch_id,
            'files' => $items->count(),
            'done' => $done,
            'failures' => $items->where('status', 'failed')->count(),
            'cancelled' => $items->where('status', 'cancelled')->count(),
            'attempts' => $items->sum('attempts'),
            'bytes' => $items->sum('total_bytes'),
            'read' => $items->sum(fn ($item) => $item->total_bytes ?? $item->bytes_read),
            'expected' => $items->sum('expected_bytes'),
            'lines' => $items->sum('total_lines'),
            'elapsed' => $done === $items->count() ? $items->max('reported_ms') - $items->min('batch_start_ms') : null,
        ];
    }

    private function comparableRuns(string $id): Collection
    {
        // A assinatura reúne nomes, ordem e conteúdo. Uma repetição com a mesma chave
        // continua sendo uma única execução, mesmo que o navegador envie vários POSTs.
        $fingerprint = DB::table('upload_requests')->where('id', $id)->value('fingerprint');

        return DB::table('file_processings as f')
            ->join('upload_requests as u', 'u.id', '=', 'f.batch_id')
            ->where('u.fingerprint', $fingerprint)
            ->groupBy('f.batch_id')
            ->havingRaw('count(*) = sum(case when f.status = ? then 1 else 0 end)', ['completed'])
            ->havingRaw('count(f.workers) = count(*) and count(distinct f.workers) = 1')
            ->havingRaw('count(distinct f.worker_id) = 1')
            ->selectRaw('f.batch_id, min(f.workers) as workers, max(f.reported_ms) - min(f.batch_start_ms) as elapsed')
            ->orderByRaw('max(f.id) desc')->limit(5)->get();
    }
}
