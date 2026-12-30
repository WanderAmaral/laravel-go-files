<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_replay_and_conflicting_content_and_independent_submissions(): void
    {
        $disk = Storage::fake('incoming');
        $id = (string) Str::uuid();
        $send = fn ($key, $content) => $this->post('/uploads', ['files' => [
            UploadedFile::fake()->createWithContent('original.txt', $content),
        ]], ['Accept' => 'application/json', 'Idempotency-Key' => $key]);

        $send($id, 'abc')->assertCreated()->assertJson(['batch_id' => $id, 'replayed' => false]);
        $first = $disk->files('ready');
        $send($id, 'abc')->assertOk()->assertJson(['batch_id' => $id, 'replayed' => true]);
        $send($id, 'xyz')->assertConflict();
        $this->assertSame($first, $disk->files('ready'));
        $this->assertSame('abc', $disk->get($first[0]));
        $this->assertDatabaseCount('file_processings', 1);
        $this->assertSame(['queued', 'replayed'], DB::table('processing_events')->orderBy('id')->pluck('event')->all());

        $send((string) Str::uuid(), 'abc')->assertCreated();
        $this->assertCount(2, $disk->files('ready'));
        $this->get('/api/activity?batch='.$id)->assertOk()->assertSee('0 de 1 finalizados');
    }

    public function test_a_ordem_e_os_nomes_fazem_parte_da_assinatura_do_lote(): void
    {
        Storage::fake('incoming');
        $key = (string) Str::uuid();
        $send = fn ($a, $b) => $this->post('/uploads', ['key' => $key, 'files' => [
            UploadedFile::fake()->createWithContent($a, 'igual'),
            UploadedFile::fake()->createWithContent($b, 'igual'),
        ]], ['Accept' => 'application/json']);

        $send('a.txt', 'b.txt')->assertCreated();
        $send('b.txt', 'a.txt')->assertConflict();
        $send('a.txt', 'c.txt')->assertConflict();
        $this->assertDatabaseCount('file_processings', 2);
        $this->assertDatabaseCount('processing_events', 2);
    }

    public function test_retry_resumes_missing_file_and_repeated_reports_preserve_results(): void
    {
        $disk = Storage::fake('incoming');
        $disk->put('.engine-token', 'test');
        $key = (string) Str::uuid();
        $send = fn () => $this->post('/uploads', ['key' => $key, 'files' => [
            UploadedFile::fake()->createWithContent('first.txt', '1'),
            UploadedFile::fake()->createWithContent('second.txt', '2'),
        ]], ['Accept' => 'application/json']);
        $send()->assertCreated();
        [$first, $second] = DB::table('file_processings')->orderBy('id')->pluck('stored_name')->all();
        $disk->delete('ready/'.$second);
        $send()->assertOk();
        $this->assertSame('2', $disk->get('ready/'.$second));
        $this->assertDatabaseCount('file_processings', 2);
        $this->assertEmpty($disk->files('staging'));

        $file = ['stored_name' => $first, 'worker_id' => str_repeat('a', 32), 'workers' => 4];
        $start = $file + ['status' => 'processing'];
        $this->withToken('test')->postJson('/api/processing', $start)->assertOk();
        $row = DB::table('file_processings')->where('stored_name', $first);
        $started = $row->value('started_at');
        $this->travel(2)->seconds();
        $this->postJson('/api/processing', $start)->assertOk();
        $this->assertSame($started, $row->value('started_at'));
        $result = $file + ['status' => 'completed', 'total_lines' => 1,
            'total_bytes' => 1, 'processing_time_ms' => 0.05];
        $this->postJson('/api/processing', $result)->assertOk();
        $finished = $row->value('reported_ms');
        $this->travel(2)->seconds();
        $this->postJson('/api/processing', $result)->assertOk();
        $result['processing_time_ms'] = 0.18;
        $this->postJson('/api/processing', $result)->assertOk();
        $this->assertSame($finished, $row->value('reported_ms'));
        $this->assertSame(0.05, $row->value('processing_time_ms'));
        $result['total_lines'] = 5;
        $this->postJson('/api/processing', $result)->assertConflict();
        $this->assertSame(1, $row->value('total_lines'));
        $this->assertSame(1, DB::table('processing_events')->where('event', 'completed')->count());
    }
}
