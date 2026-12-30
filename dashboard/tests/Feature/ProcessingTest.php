<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProcessingTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_and_idempotent_result(): void
    {
        $disk = Storage::fake('incoming');
        $disk->put('.engine-token', 'test');
        $this->post('/uploads', ['files' => [UploadedFile::fake()->createWithContent('meu exemplo.txt', "a\nb")]])
            ->assertRedirect('/');
        $name = basename($disk->files('ready')[0]);
        $this->assertDatabaseHas('file_processings', ['stored_name' => $name, 'status' => 'queued']);
        $file = ['stored_name' => $name, 'worker_id' => str_repeat('a', 32), 'workers' => 4];
        $start = $file + ['status' => 'processing'];
        $this->postJson('/api/processing', $start)->assertUnauthorized();
        $this->withToken('test')->postJson('/api/processing', $start)->assertOk();
        $this->postJson('/api/processing', $file + [
            'status' => 'completed',
            'total_lines' => 2, 'total_bytes' => 3, 'processing_time_ms' => 0.025,
        ])->assertOk();
        $this->postJson('/api/processing', $start)->assertNoContent();
        $this->assertDatabaseCount('file_processings', 1);
        $this->get('/api/activity')->assertOk()->assertSeeInOrder(['meu exemplo.txt', 'Concluído', '2', '3', '0,025']);
    }

    public function test_existing_file_and_failure(): void
    {
        $disk = Storage::fake('incoming');
        $disk->put('.engine-token', 'test');
        $disk->put('ready/old.txt', '');
        $file = ['stored_name' => 'old.txt', 'worker_id' => str_repeat('a', 32), 'workers' => 4];
        $this->withToken('test')->postJson('/api/processing', $file + ['status' => 'processing'])->assertOk();
        $this->postJson('/api/processing', $file + ['status' => 'failed', 'processing_time_ms' => 1])->assertOk();
        $this->postJson('/api/processing', $file + ['status' => 'failed', 'processing_time_ms' => 2])->assertOk();
        $this->assertDatabaseHas('file_processings', ['stored_name' => 'old.txt', 'processing_time_ms' => 1]);
        $this->get('/api/activity')->assertSee('Erro ao ler o arquivo.');
    }

    public function test_batch_elapsed_time_includes_queue_and_overlapping_reads(): void
    {
        $disk = Storage::fake('incoming');
        $disk->put('.engine.json', json_encode([
            'updated' => time(), 'workers' => 4, 'active' => 2, 'cpu' => 120, 'rss' => 1048576,
        ]));
        $this->post('/uploads', ['files' => [
            UploadedFile::fake()->createWithContent('a.txt', 'a'),
            UploadedFile::fake()->createWithContent('b.txt', 'b'),
        ]])->assertRedirect('/');
        $files = DB::table('file_processings')->get();
        $this->assertNotNull($files[0]->batch_id);
        $this->assertSame($files[0]->batch_id, $files[1]->batch_id);
        foreach ($files as $i => $file) {
            DB::table('file_processings')->where('id', $file->id)->update([
                'status' => 'completed', 'reported_ms' => $file->batch_start_ms + 250 * ($i + 1),
                'total_bytes' => 1000000, 'total_lines' => 3,
            ]);
            if ($i === 0) {
                $this->get('/api/activity')->assertSee('Em curso');
            }
        }
        $this->get('/api/activity')->assertSee('2 / 4')->assertSee('120,0%')
            ->assertSee('500 ms')->assertSee('4,00 MB/s')->assertSee('6 linhas');
        $disk->put('.engine.json', json_encode(['updated' => time() - 10]));
        $this->get('/api/activity')->assertSee('Sem sinal da engine');
    }
}
