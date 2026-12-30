<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('files:prune {--days=} {--dry-run}', function () {
    $days = filter_var($this->option('days') ?? config('processing.retention_days'),
        FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36500]]);
    if (! $days) {
        $this->error('Defina uma retenção entre 1 e 36500 dias.');

        return 1;
    }

    // Preservar o histórico e as chaves impede que uma repetição recrie um TXT expirado.
    $files = DB::table('file_processings')->whereNotNull('batch_id')
        ->whereIn('status', ['completed', 'failed', 'cancelled'])
        ->where('finished_at', '<', now()->subDays($days))->lazyById();
    $disk = Storage::disk('incoming');
    $count = 0;
    foreach ($files as $file) {
        if (! preg_match('/^[a-f0-9-]{36}--[^\/\\\\]+\.txt$/iuD', $file->stored_name)) {
            continue;
        }
        $path = 'ready/'.$file->stored_name;
        if ($disk->fileExists($path)) {
            if (! $this->option('dry-run')) {
                $disk->delete($path);
            }
            $count++;
        }
    }
    $this->info(($this->option('dry-run') ? 'TXT elegíveis' : 'TXT removidos').' = '.$count);
})->purpose('Remover apenas TXT de envios já finalizados, preservando resultados e chaves');

if (config('processing.retention_days')) {
    Schedule::command('files:prune')->hourly();
}
