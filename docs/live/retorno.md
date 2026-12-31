# Parte 3 · Do Go de volta ao painel

[Cola da live](../roteiro-live.md) · [Parte 2 · Go](go.md) · [Próximas aulas →](evolucao.md)

**Ponto de partida** — o terminal mostra 2 linhas e 3 bytes. O banco ainda diz `queued`. Vamos fazer o Go enviar um recibo e o Laravel atualizar a linha que já existe.

## 9. Combine o formato da mensagem

Mostre este JSON antes de escrever o controller. O `stored_name` será o UUID real do arquivo com a extensão. O Go nunca recebe credenciais do SQLite.

```json
{
  "stored_name": "c6000c13-94bd-4e7c-945c-a09e384a185d.txt",
  "status": "completed",
  "total_lines": 2,
  "total_bytes": 3
}
```

O destino é `POST /api/processing`. O formulário do navegador usa a sessão e o CSRF em `web.php`. A engine se identifica com um segredo no cabeçalho `Authorization: Bearer …` em `api.php`.

Gere primeiro as duas classes no terminal.

```bash
php dashboard/artisan make:controller ProcessingController --invokable
php dashboard/artisan make:request ReportRequest
```

Crie `dashboard/routes/api.php`. O Laravel já acrescenta o prefixo `/api`.

```php
<?php

use App\Http\Controllers\ProcessingController;
use Illuminate\Support\Facades\Route;

Route::post('/processing', ProcessingController::class);
```

No `dashboard/bootstrap/app.php` adicione a linha `api` ao `withRouting`, ao lado da configuração `web`.

```php
->withRouting(
    web: __DIR__.'/../routes/web.php',
    api: __DIR__.'/../routes/api.php',
    commands: __DIR__.'/../routes/console.php',
    health: '/up',
)
```

Confira se o Laravel lista uma rota `POST api/processing`.

```bash
php dashboard/artisan route:list --path=api/processing
```

Em `dashboard/config/services.php`, acrescente uma entrada logo dentro de `return [`. Esse é o ponto de leitura da variável privada do Laravel.

```php
'engine' => ['token' => env('ENGINE_REPORT_TOKEN')],
```

## 10. Separe permissão, validação e gravação

Abra `dashboard/app/Http/Requests/ReportRequest.php`. Substitua o conteúdo pelo seguinte.

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $token = (string) config('services.engine.token');
        return $token !== '' && $token !== 'change-me'
            && hash_equals($token, $this->bearerToken() ?? '');
    }

    protected function failedAuthorization(): void
    {
        abort(401);
    }

    public function rules(): array
    {
        return [
            'stored_name' => ['required', 'string', 'max:255'],
            'status' => ['required', 'in:completed'],
            'total_lines' => ['required', 'integer', 'min:0'],
            'total_bytes' => ['required', 'integer', 'min:0'],
        ];
    }
}
```

Explique as duas perguntas. `authorize()` verifica quem enviou a mensagem. `rules()` verifica se os dados servem para registrar uma contagem. Aqui o nome recebido é usado exclusivamente como valor de busca no banco. Nunca abra um caminho informado pela API.

Em `dashboard/app/Http/Controllers/ProcessingController.php`, substitua o arquivo. Escreva primeiro a atualização. Depois, faça a pergunta “E se o Laravel salvar, mas o Go perder a resposta?” e complete o trecho abaixo do `if`.

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use Illuminate\Support\Facades\DB;

class ProcessingController extends Controller
{
    public function __invoke(ReportRequest $request)
    {
        $data = $request->validated();
        $lines = (int) $data['total_lines'];
        $bytes = (int) $data['total_bytes'];
        $query = DB::table('file_processings')->where('stored_name', $data['stored_name']);

        $changed = (clone $query)->where('status', 'queued')
            ->where('expected_bytes', $bytes)
            ->update([
                'status' => 'completed',
                'total_lines' => $lines,
                'total_bytes' => $bytes,
                'updated_at' => now(),
            ]);

        if ($changed === 1) {
            return response()->json(['replayed' => false]);
        }

        $file = $query->first();
        abort_unless($file, 404);
        abort_unless($file->status === 'completed'
            && $file->total_lines === $lines && $file->total_bytes === $bytes, 409);

        return response()->json(['replayed' => true]);
    }
}
```

**Por que `clone`?** Queremos tentar a escrita com as condições `queued` e tamanho esperado. Se nenhuma linha mudar, consultamos só pelo nome para distinguir registro desconhecido, repetição e conflito. Colocar a condição na própria escrita evita duas decisões independentes de sobrescrever a linha. O caso repetido conserva o `updated_at` da primeira conclusão.

**Confira a proteção** antes de alterar o Go. O segredo não precisa aparecer na transmissão.

```bash
curl -s -o /dev/null -w '%{http_code}\n' \
    -X POST -H 'Accept: application/json' http://127.0.0.1:8001/api/processing
```

Espere **401**. Se vier 419, confira se registrou a rota em `api.php`. Para 404, confira o `withRouting` e o prefixo `/api`. O teste autorizado será feito pelo Go.

## 11. Faça o Go entregar o resultado

Crie `engine/report.go`. Mostre a correspondência entre os nomes das propriedades do JSON e os campos definidos no `ReportRequest`.

```go
package main

import (
	"bytes"
	"encoding/json"
	"fmt"
	"log"
	"net/http"
	"os"
	"time"
)

type report struct {
	Name   string `json:"stored_name"`
	Status string `json:"status"`
	Lines  int64  `json:"total_lines"`
	Bytes  int64  `json:"total_bytes"`
}

var client = &http.Client{Timeout: 5 * time.Second}

func sendReport(name string, lines, size int64) error {
	result := report{Name: name, Status: "completed", Lines: lines, Bytes: size}
	body, err := json.Marshal(result)
	if err != nil {
		return err
	}

	url := os.Getenv("LARAVEL_URL") + "/api/processing"
	req, err := http.NewRequest(http.MethodPost, url, bytes.NewReader(body))
	if err != nil {
		return err
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Accept", "application/json")
	req.Header.Set("Authorization", "Bearer "+os.Getenv("REPORT_TOKEN"))

	resp, err := client.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		return fmt.Errorf("Laravel respondeu %s", resp.Status)
	}
	var reply struct {
		Replayed bool `json:"replayed"`
	}
	if err := json.NewDecoder(resp.Body).Decode(&reply); err != nil {
		return err
	}
	log.Printf("HTTP %d, repetido=%t", resp.StatusCode, reply.Replayed)
	return nil
}
```

No `engine/main.go`, em `process`, troque o último `return nil`, logo depois do log com as contagens.

```go
return sendReport(name, lines, size)
```

O Compose envia o mesmo segredo ao Go como `REPORT_TOKEN`. O Laravel lê `ENGINE_REPORT_TOKEN` do seu `.env`. O cliente limita o tempo de espera e verifica o status, porque o Go pode receber uma resposta HTTP 409 sem erro de rede.

```bash
live run --rm --no-deps engine go test ./...
live run --rm --no-deps engine
```

**Confira** `HTTP 200, repetido=false`. Atualize o navegador. Deve aparecer **aula.txt · Concluído · 2 linhas · 3 bytes**. Se vier `401`, confira em privado se o Laravel e o Compose leem o mesmo `dashboard/.env` e se o segredo foi gerado.

## 12. Faça a demonstração de idempotência

Mantenha **o mesmo arquivo em `ready`**. Clicar em “Enviar arquivo” criaria um segundo pedido nesta versão. Faça o experimento apenas com o TXT da aula já concluído, sem nenhum pedido pendente e sem novos envios durante a alteração.

| Ação ao vivo | O que esperar | O que o público aprende |
| --- | --- | --- |
| Execute `live run --rm --no-deps engine` de novo | `HTTP 200, repetido=true` | O mesmo resultado pode chegar outra vez. |
| Em `main.go` mude temporariamente para `return sendReport(name, lines+1, size)` e execute novamente | `409 Conflict` | Uma contagem diferente não substitui a original. |
| Restaure `return sendReport(name, lines, size)` e repita | `HTTP 200, repetido=true` | O estado final continua válido. |
| Recarregue a página | Um registro de `aula.txt` com 2 linhas e 3 bytes, se começou com um envio | Nenhuma tentativa duplicou o registro ou somou os totais. |

O erro de cada arquivo aparece no log. O `main` desta aula continua para os demais arquivos, então observe o status impresso pelo programa.

> “O Go leu o TXT mais de uma vez. O efeito no banco aconteceu uma vez. Essa é a garantia que acabamos de testar.”

**Onde parar** — O upload de um arquivo, a contagem e o retorno autenticado já funcionam. A engine ainda é manual, o painel precisa de atualização e um novo envio pelo formulário sempre cria outro registro. Não há reserva de trabalho entre instâncias. Esses pontos rendem as próximas aulas.

Antes do commit, confira `git diff` e `git status --short`. Se tiver Go instalado, formate com `(cd engine && gofmt -w main.go report.go)`. Sugestão de commit — `Registra a conclusão pelo Go e protege o resultado contra repetições conflitantes`.

[Continuar com a idempotência do envio, o watcher e os workers →](evolucao.md)
