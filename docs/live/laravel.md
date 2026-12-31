# Parte 1 · Do formulário à fila

[Cola da live](../roteiro-live.md) · [Preparação do ambiente](preparacao.md) · [Parte 2 · Go →](go.md)

**Pergunta para abrir a aula** — “Se eu enviar um arquivo agora e o Go estiver desligado, como o site vai saber que ainda existe trabalho para fazer?”

Deixe a engine parada. A ideia é conseguir ver o pedido aguardando na tela. Todos os comandos partem da raiz de `laravel-file-processing` com [o atalho `live` definido](preparacao.md#3-suba-o-laravel).

## 1. Desenhe a menor tela que permite enviar um TXT

Em `dashboard/routes/web.php`, mantenha o `use` do `Route` e substitua a rota de boas-vindas por esta linha.

```php
Route::view('/', 'dashboard')->name('dashboard');
```

Crie `dashboard/resources/views/dashboard.blade.php`. Comece pelo que o aluno vai enxergar.

```blade
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contador de TXT</title>
</head>
<body>
    <main>
        <h1>Quantas linhas tem o arquivo?</h1>
        <form method="post" action="/uploads" enctype="multipart/form-data">
            @csrf
            <label for="file">Escolha um TXT de até 1 MiB</label>
            <input id="file" type="file" name="file" accept=".txt" required>
            <button>Enviar arquivo</button>
        </form>
        @error('file') <p role="alert">{{ $message }}</p> @enderror
        @if (session('aviso')) <p role="status">{{ session('aviso') }}</p> @endif
        <h2>Últimos envios</h2>
        <p>Ainda não há envios.</p>
    </main>
</body>
</html>
```

**Confira** em [127.0.0.1:8001](http://127.0.0.1:8001) se o título e o seletor aparecem. Selecione `/tmp/aula.txt`. Explique que `multipart/form-data` transporta o arquivo e `@csrf` protege a ação da sessão. Ainda falta criar o destino do botão.

## 2. Faça o Laravel confirmar que recebeu três bytes

```bash
php dashboard/artisan make:controller UploadController --invokable
```

Em `dashboard/routes/web.php`, adicione `use App\Http\Controllers\UploadController;` junto aos imports e, abaixo do `GET`, crie o `POST`.

```php
Route::post('/uploads', UploadController::class)->name('uploads');
```

Abra `dashboard/app/Http/Controllers/UploadController.php`. O Artisan já criou a classe e importou `Request`. Substitua o método `__invoke`.

```php
public function __invoke(Request $request)
{
    $request->validate([
        'file' => ['required', 'file', 'extensions:txt', 'max:1024'],
    ], [
        'file.extensions' => 'Escolha um arquivo com extensão .txt.',
        'file.max' => 'O limite é de 1 MiB.',
    ]);

    $file = $request->file('file');
    return back()->with('aviso', 'Recebi '.$file->getSize().' bytes.');
}
```

**Confira** enviando `aula.txt`. A página deve mostrar **Recebi 3 bytes**. O dado só existiu durante a requisição. Use isso para introduzir a próxima etapa.

Teste também `printf 'teste' > /tmp/erro.csv`. Se o seletor esconder o CSV, escolha “Todos os arquivos”. A validação do Laravel deve recusar a extensão. `accept` ajuda na escolha pelo navegador. A extensão sozinha não garante que o conteúdo é texto. Aqui vamos contar bytes e quebras de linha em arquivos privados, sem executar o conteúdo.

## 3. Crie a memória do pedido

Pergunte “Se eu atualizar o navegador agora, onde está o envio?” Mostre a perda do aviso e apresente a migration.

```bash
php dashboard/artisan make:migration create_file_processings_table
```

Em `dashboard/database/migrations/*_create_file_processings_table.php`, substitua o `Schema::create(...)` dentro de `up()`. Mantenha o `down()` gerado.

```php
Schema::create('file_processings', function (Blueprint $table) {
    $table->id();
    $table->string('original_name');
    $table->string('stored_name')->unique();
    $table->string('status')->default('queued');
    $table->unsignedBigInteger('expected_bytes');
    $table->unsignedBigInteger('total_lines')->nullable();
    $table->unsignedBigInteger('total_bytes')->nullable();
    $table->timestamps();
});
```

- `original_name` é o nome mostrado ao usuário. Duas pessoas podem enviar `aula.txt`.
- `stored_name` é o identificador gerado pelo Laravel. O Go vai devolvê-lo no resultado.
- `expected_bytes` vem do upload. Depois vamos comparar com o tamanho lido pelo Go.
- `null` significa “ainda não sei”. Zero já é uma contagem válida.

```bash
live exec dashboard php artisan migrate
live exec dashboard php artisan migrate:status
```

**Confira** se a nova migration aparece como `Ran`. Use uma nova migration para mudanças futuras em tabelas já criadas.

## 4. Publique o arquivo só depois de registrar o pedido

No topo de `UploadController.php` adicione os três imports.

```php
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
```

Mantenha a validação e a linha `$file = $request->file('file');`. Troque **apenas o último `return`** pelo trecho a seguir.

```php
$name = Str::uuid().'.txt';
$disk = Storage::disk('local');
$staged = $file->storeAs('incoming/staging', $name, 'local');
abort_if($staged === false, 500, 'Falha ao guardar o arquivo.');

DB::table('file_processings')->insert([
    'original_name' => $file->getClientOriginalName(),
    'stored_name' => $name,
    'expected_bytes' => $file->getSize(),
    'created_at' => now(),
    'updated_at' => now(),
]);

if (! $disk->move($staged, 'incoming/ready/'.$name)) {
    DB::table('file_processings')->where('stored_name', $name)
        ->update(['status' => 'failed', 'updated_at' => now()]);
    return back()->withErrors(['file' => 'Não foi possível publicar o TXT.']);
}

return back()->with('aviso', 'Arquivo na fila.');
```

O disco `local` do esqueleto começa em `storage/app/private`. A cópia vai para `staging` e a linha nasce como `queued`, por padrão. Ao mover o arquivo dentro do mesmo sistema de arquivos, o Go passa a ver o TXT inteiro em `ready`. O caminho físico usa só o UUID e a extensão fixa.

**Confira** enviando `aula.txt` de novo. Execute na raiz.

```bash
ls -l dashboard/storage/app/private/incoming/{staging,ready}
live run --rm --no-deps engine ls -l /workspace/incoming/ready
```

Compare o UUID e os 3 bytes nas duas listagens. O segundo comando executa `ls` no lugar do programa Go. Um único arquivo aparece nos dois ambientes.

**Limite deste passo** — SQL e disco são operações separadas. Uma interrupção pode deixar um arquivo em `staging` ou uma linha sem publicação. Na evolução vamos permitir reenvio com a mesma chave e recuperação do que falta publicar.

## 5. Mostre a fila mesmo com o Go parado

Em `dashboard/routes/web.php` adicione `use Illuminate\Support\Facades\DB;`. Substitua a linha `Route::view(...)` pela rota abaixo. Mantenha o `POST`.

```php
Route::get('/', function () {
    $files = DB::table('file_processings')->orderByDesc('id')->limit(20)->get();
    return view('dashboard', ['files' => $files]);
})->name('dashboard');
```

No Blade, substitua o parágrafo `<p>Ainda não há envios.</p>` pela lista.

```blade
<ul>
    @forelse ($files as $file)
        <li>
            {{ $file->original_name }} ·
            @if ($file->status === 'completed')
                Concluído · {{ $file->total_lines }} linhas · {{ $file->total_bytes }} bytes
            @elseif ($file->status === 'failed')
                Falha na publicação
            @else
                Na fila
            @endif
        </li>
    @empty
        <li>Ainda não há envios.</li>
    @endforelse
</ul>
```

**Confira** atualizando a página duas vezes. `aula.txt · Na fila` precisa continuar visível. O Blade escapa o nome original com `{{ }}`. O SQL fica na rota por enquanto para mostrar a consulta. Quando a tela crescer, mova a consulta para um controller.

**Boa pausa para um commit** — `Recebe um TXT, registra na fila e publica no diretório compartilhado`.

> “O Laravel terminou seu trabalho. Agora fecho o navegador. Será que o Go ainda consegue descobrir o que tem para fazer?”

[Parte 2 · Conte os bytes e as linhas em Go →](go.md)
