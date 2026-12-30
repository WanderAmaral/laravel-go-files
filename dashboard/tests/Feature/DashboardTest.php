<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('incoming')->put('.engine-token', 'test');
    }

    private function upload(string $content = 'abc', ?string $key = null): string
    {
        $id = $key ?? (string) Str::uuid();
        $this->post('/uploads', ['key' => $id, 'files' => [
            UploadedFile::fake()->createWithContent('arquivo.txt', $content),
        ]], ['Accept' => 'application/json'])->assertStatus($key ? 200 : 201);

        return $id;
    }

    private function complete(string $id, int $workers = 1): void
    {
        $file = DB::table('file_processings')->where('batch_id', $id)->first();
        $data = ['stored_name' => $file->stored_name, 'worker_id' => str_repeat('a', 32), 'workers' => $workers];
        $this->withToken('test')->postJson('/api/processing', $data + ['status' => 'processing'])->assertOk();
        $this->postJson('/api/processing', $data + ['status' => 'completed', 'total_lines' => 1,
            'total_bytes' => $file->expected_bytes, 'processing_time_ms' => 0.3])->assertOk();
    }

    public function test_exemplos_oferecidos_no_painel_conferem_com_o_guia(): void
    {
        $this->get('/')->assertOk()->assertSee('Usar os 3 exemplos')
            ->assertSee('Como funciona')->assertSee('Laboratório de idempotência');

        $files = [];
        foreach ([1, 2, 3] as $index) {
            $files[] = file_get_contents(public_path("assets/examples/exemplo-0$index.txt"));
        }
        $this->assertSame([61, 57, 119], array_map('strlen', $files));
        $this->assertSame([2, 3, 4], array_map(fn ($text) => substr_count($text, "\n"), $files));
    }

    public function test_velocidade_de_lote_pequeno_e_exibida_em_bytes_por_segundo(): void
    {
        $id = $this->upload();
        $this->complete($id);
        $files = DB::table('file_processings')->where('batch_id', $id);
        $files->update(['reported_ms' => $files->value('batch_start_ms') + 1000]);
        $this->get('/api/activity?batch='.$id)->assertSee('3 B/s')->assertDontSee('0,00 MB/s');
    }

    public function test_relatorio_da_sessao_so_fica_disponivel_ao_final_e_nao_muda_com_reenvio(): void
    {
        $id = $this->upload();
        $url = "/batches/$id/report";
        $this->getJson($url)->assertConflict();
        $this->complete($id);
        $report = $this->getJson($url)->assertDownload("lote-$id.json")->assertJsonPath('files.0.total_bytes', 3)
            ->assertJsonMissingPath('files.0.worker_id')->getContent();
        $this->upload(key: $id);
        $this->assertSame($report, $this->getJson($url)->getContent());
        $this->flushSession();
        $this->getJson($url)->assertForbidden();
    }

    public function test_grafico_compara_apenas_envios_concluidos_com_a_mesma_assinatura(): void
    {
        $a = $this->upload();
        $this->complete($a);
        $b = $this->upload();
        $this->complete($b, 4);
        $this->complete($this->upload('xyz'), 8);
        $this->upload();
        $this->upload(key: $a);
        $this->get('/api/activity?batch='.$a)->assertOk()->assertSee('Histórico do lote')
            ->assertSee('Reenvio reconhecido')->assertSee('4 workers')->assertSee('1 worker')
            ->assertViewHas('runs', fn ($runs) => $runs->pluck('batch_id')->all() === [$b, $a]);
    }

    public function test_stream_entrega_html_e_encerra_ao_cancelar(): void
    {
        $id = $this->upload();
        $this->postJson("/batches/$id/cancel")->assertOk();
        $url = '/api/activity/stream?batch='.$id;
        config(['processing.stream' => false]);
        $this->get($url)->assertNotFound();
        config(['processing.stream' => true]);
        $events = $this->get($url)->assertOk()->assertStreamed()->streamedContent();
        $this->assertStringContainsString("event: update\n", $events);
        $this->assertStringContainsString('Cancelado', $events);
        $this->assertStringContainsString("event: end\n", $events);
    }

    public function test_retencao_exige_prazo_e_preserva_pendentes_chaves_e_relatorios(): void
    {
        $id = $this->upload();
        $this->complete($id);
        $disk = Storage::disk('incoming');
        $old = $disk->files('ready')[0];
        $disk->put('ready/antigo.txt', 'externo');
        $this->upload('pendente');
        $this->travel(5)->days();
        $this->complete($this->upload('recente'));
        config(['processing.retention_days' => 0]);
        $this->artisan('files:prune')->assertFailed();
        $this->artisan('files:prune --days=2 --dry-run')->assertSuccessful();
        $disk->assertExists($old);
        $this->artisan('files:prune --days=2')->assertSuccessful();
        $this->upload(key: $id);
        $disk->assertMissing($old);
        $disk->assertExists(['.engine-token', 'ready/antigo.txt']);
        $this->assertCount(3, $disk->files('ready'));
        $this->getJson("/batches/$id/report")->assertOk()->assertJsonPath('files.0.total_bytes', 3);
    }
}
