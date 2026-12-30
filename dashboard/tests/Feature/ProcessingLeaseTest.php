<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProcessingLeaseTest extends TestCase
{
    use RefreshDatabase;

    private const RESULT = ['status' => 'completed', 'total_lines' => 1, 'total_bytes' => 3, 'processing_time_ms' => 0.8];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('incoming')->put('.engine-token', 'test');
        $this->withToken('test');
    }

    private function upload(int $count = 1): array
    {
        $files = [];
        for ($i = 1; $i <= $count; $i++) {
            $files[] = UploadedFile::fake()->createWithContent("arquivo-$i.txt", 'abc');
        }
        $this->post('/uploads', ['files' => $files], ['Accept' => 'application/json'])->assertCreated();

        return DB::table('file_processings')->orderBy('id')->pluck('stored_name')->all();
    }

    private function worker(string $name, string $instance = 'a'): array
    {
        return ['stored_name' => $name, 'worker_id' => str_repeat($instance, 32), 'workers' => 4];
    }

    public function test_o_relatorio_exige_uma_instancia_e_valida_os_campos_por_etapa(): void
    {
        $name = $this->upload()[0];
        $worker = $this->worker($name);
        $this->postJson('/api/processing', ['stored_name' => $name, 'status' => 'processing'])
            ->assertUnprocessable()->assertJsonValidationErrors(['worker_id', 'workers']);
        $this->postJson('/api/processing', [
            'status' => 'processing', 'stored_name' => $name, 'worker_id' => 'x', 'workers' => 65, 'retry_reason' => 'outro',
        ])->assertUnprocessable()->assertJsonValidationErrors(['worker_id', 'workers', 'retry_reason']);
        $this->postJson('/api/processing', $worker + ['status' => 'progress'])->assertUnprocessable();
        $this->postJson('/api/processing', $worker + ['status' => 'failed'])->assertUnprocessable();
        foreach (['../fora.txt', '..\\fora.txt', "a\nb.txt"] as $invalid) {
            $this->postJson('/api/processing', $this->worker($invalid) + ['status' => 'processing'])
                ->assertUnprocessable()->assertJsonValidationErrors('stored_name');
        }
        $this->postJson('/api/processing', $this->worker('ausente.txt') + ['status' => 'processing'])->assertNotFound();
        $this->postJson('/api/processing', $worker + self::RESULT)->assertConflict();
        $this->assertDatabaseHas('file_processings', ['status' => 'queued', 'attempts' => 0, 'expected_bytes' => 3]);
    }

    public function test_outra_instancia_so_pode_assumir_a_leitura_apos_a_reserva_expirar(): void
    {
        $name = $this->upload()[0];
        $a = $this->worker($name);
        $b = $this->worker($name, 'b');
        $start = ['status' => 'processing'];
        $progress = ['status' => 'progress', 'bytes_read' => 2];
        $this->postJson('/api/processing', $a + $start)->assertOk();
        $this->postJson('/api/processing', $b + $start)->assertStatus(423);
        $this->travel(10)->seconds();
        $this->postJson('/api/processing', $a + $progress)->assertOk();
        $this->postJson('/api/processing', $a + ['status' => 'progress', 'bytes_read' => 1])->assertOk();
        $this->postJson('/api/processing', $a + ['status' => 'progress', 'bytes_read' => 4])->assertUnprocessable();
        $this->travel(6)->seconds();
        $this->postJson('/api/processing', $b + $start)->assertStatus(423);
        $this->postJson('/api/processing', $b + $progress)->assertStatus(423);
        $this->postJson('/api/processing', $a + $start)->assertOk();
        $this->assertDatabaseHas('file_processings', $a + ['attempts' => 1, 'bytes_read' => 2]);

        $this->travel(10)->seconds();
        $this->postJson('/api/processing', $b + $start)->assertStatus(423);
        $this->travel(5)->seconds();
        $this->postJson('/api/processing', $a + self::RESULT)->assertStatus(423);
        $this->postJson('/api/processing', $b + $start)->assertOk();
        $this->assertDatabaseHas('file_processings', $b + ['attempts' => 2, 'bytes_read' => 0]);
        $this->postJson('/api/processing', $a + $progress)->assertStatus(423);
        $this->postJson('/api/processing', $a + self::RESULT)->assertStatus(423);
        $this->postJson('/api/processing', $b + self::RESULT)->assertOk();
        $this->postJson('/api/processing', $a + $start)->assertNoContent();
        $this->postJson('/api/processing', $a + $progress)->assertNoContent();
        $this->assertDatabaseHas('file_processings', $b + self::RESULT + ['lease_until' => null, 'bytes_read' => 3]);
        $this->assertSame(['queued', 'started', 'retried', 'completed'], DB::table('processing_events')->orderBy('id')->pluck('event')->all());
    }

    public function test_resposta_perdida_antes_e_depois_da_confirmacao(): void
    {
        $worker = $this->worker($this->upload()[0]);
        $start = $worker + ['status' => 'processing'];
        $this->postJson('/api/processing', $start)->assertOk();
        $this->postJson('/api/processing', $start)->assertOk();
        $this->assertDatabaseHas('file_processings', ['attempts' => 1]);
        $this->postJson('/api/processing', $start + ['retry_reason' => 'network'])->assertOk();
        $this->postJson('/api/processing', $worker + self::RESULT)->assertOk();
        $this->postJson('/api/processing', $start + ['retry_reason' => 'timeout'])->assertNoContent();
        $this->postJson('/api/processing', $start)->assertNoContent();
        $this->assertDatabaseHas('file_processings', ['attempts' => 2, 'status' => 'completed']);
        $events = DB::table('processing_events')->orderBy('id')->pluck('message', 'event');
        $this->assertStringContainsString('falha de rede', $events['retried']);
        $this->assertStringContainsString('tempo de espera', $events['recovered']);
        $this->assertDatabaseCount('processing_events', 5);
    }

    public function test_cancelamento_nao_reabre_arquivos_nem_sobrescreve_resultados(): void
    {
        [$completed, $failed, $reading, $queued] = $this->upload(4);
        $url = '/batches/'.DB::table('file_processings')->value('batch_id').'/cancel';
        $start = ['status' => 'processing'];
        foreach ([$completed, $failed, $reading] as $name) {
            $this->postJson('/api/processing', $this->worker($name) + $start)->assertOk();
        }
        $this->postJson('/api/processing', $this->worker($completed) + self::RESULT)->assertOk();
        $this->postJson('/api/processing', $this->worker($failed) + ['status' => 'failed', 'processing_time_ms' => 1])->assertOk();

        $this->postJson($url)->assertOk()->assertExactJson(['cancelled' => 2]);
        $this->postJson($url)->assertOk()->assertExactJson(['cancelled' => 0]);
        $this->postJson('/api/processing', $this->worker($queued) + $start)->assertNoContent();
        $this->postJson('/api/processing', $this->worker($reading) + ['status' => 'progress', 'bytes_read' => 2])->assertNoContent();
        $this->postJson('/api/processing', $this->worker($reading) + self::RESULT)->assertNoContent();
        $this->assertDatabaseHas('file_processings', ['stored_name' => $completed, 'status' => 'completed']);
        $this->assertDatabaseHas('file_processings', ['stored_name' => $failed, 'status' => 'failed']);
        $this->assertSame(2, DB::table('processing_events')->where('event', 'cancelled')->count());
        $this->assertSame(2, DB::table('file_processings')->where('status', 'cancelled')
            ->whereNull('lease_until')->whereNotNull('reported_ms')->count());
    }

    public function test_conhecer_a_chave_e_repetir_o_upload_nao_transfere_a_posse_do_lote(): void
    {
        $key = (string) Str::uuid();
        $send = fn () => $this->post('/uploads', ['key' => $key, 'files' => [
            UploadedFile::fake()->createWithContent('teste.txt', 'abc'),
        ]], ['Accept' => 'application/json']);
        $send()->assertCreated();
        $this->flushSession();
        $send()->assertOk();
        $this->postJson('/batches/'.$key.'/cancel')->assertForbidden();
        $this->assertDatabaseHas('file_processings', ['batch_id' => $key, 'status' => 'queued']);
    }
}
