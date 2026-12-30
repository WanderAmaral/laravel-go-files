<?php

use GuzzleHttp\Client;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__);
require $root.'/dashboard/vendor/autoload.php';

function conferir(bool $ok, string $passo): void
{
    if (! $ok) {
        throw new RuntimeException("Falhou em $passo");
    }
    echo "✓ $passo\n";
}

// Usamos a resposta recebida pelo Go como sinal, sem presumir o tempo de cada leitura.
function aguardar(Process $go, string $arquivo, int $quantidade): void
{
    $limite = microtime(true) + 20;
    do {
        $eventos = file($arquivo, FILE_IGNORE_NEW_LINES);
        if (count(array_keys($eventos, 'processing 204')) >= $quantidade) {
            return;
        }
        usleep(100_000);
    } while ($go->isRunning() && microtime(true) < $limite);
    throw new RuntimeException("Faltou a confirmação HTTP 204.\n".$go->getErrorOutput());
}

$fs = new Filesystem;
$tmp = sys_get_temp_dir().'/laravel-go-lab-'.bin2hex(random_bytes(8));
$fs->makeDirectory($tmp, 0700);
$php = $go = null;

try {
    echo "Preparando o ambiente temporário e compilando a engine…\n";
    (new Process(['go', 'build', '-o', $tmp.'/engine', '.'], $root.'/engine'))->setTimeout(180)->mustRun();
    $disco = $tmp.'/app/private/incoming';
    $fs->ensureDirectoryExists($disco);
    $fs->ensureDirectoryExists($tmp.'/framework/views');
    $token = bin2hex(random_bytes(32));
    file_put_contents($disco.'/.engine-token', $token);
    touch($tmp.'/database.sqlite');
    touch($tmp.'/eventos');
    $env = [
        'DASHBOARD' => $root.'/dashboard', 'APP_ENV' => 'testing', 'APP_DEBUG' => 'false',
        'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'LARAVEL_STORAGE_PATH' => $tmp,
        'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $tmp.'/database.sqlite', 'DB_URL' => '',
        'SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'array', 'PHP_CLI_SERVER_WORKERS' => false,
    ];
    foreach (['CONFIG', 'EVENTS', 'PACKAGES', 'ROUTES', 'SERVICES'] as $cache) {
        $env["APP_{$cache}_CACHE"] = "$tmp/$cache.php";
    }

    // Só o servidor temporário troca o primeiro 200 por 503, depois do commit no SQLite.
    file_put_contents($tmp.'/servidor.php', <<<'PHP'
    <?php
    require getenv('DASHBOARD').'/vendor/autoload.php';
    $app = require getenv('DASHBOARD').'/bootstrap/app.php';
    $app->useEnvironmentPath(__DIR__)->useStoragePath(__DIR__);
    if (PHP_SAPI === 'cli') {
        exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput));
    }
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    $request = Illuminate\Http\Request::capture();
    $response = $kernel->handle($request);
    if ($request->is('api/processing')) {
        $status = $request->input('status');
        if ($status === 'completed' && $response->isOk() && !file_exists(__DIR__.'/resultado.json')) {
            file_put_contents(__DIR__.'/resultado.json', $request->getContent());
            $response->setStatusCode(503);
        }
        file_put_contents(__DIR__.'/eventos', "$status ".$response->getStatusCode()."\n", FILE_APPEND);
    }
    $response->send();
    $kernel->terminate($request, $response);
    PHP);
    (new Process([PHP_BINARY, 'servidor.php', 'migrate', '--force'], $tmp, $env))->mustRun();
    $php = new Process([PHP_BINARY, '-d', 'variables_order=EGPCS', '-S', '127.0.0.1:0', '-t', $root.'/dashboard/public', $tmp.'/servidor.php'], $tmp, $env);
    $php->start();
    $php->waitUntil(fn ($type, $line) => str_contains($line, 'started'));
    if (! preg_match('~http://127\.0\.0\.1:\d+~', $php->getErrorOutput(), $url)) {
        throw new RuntimeException($php->getErrorOutput());
    }
    $http = new Client(['base_uri' => $url[0], 'cookies' => true, 'http_errors' => false, 'timeout' => 8, 'proxy' => '']);
    $html = (string) $http->get('/')->getBody();
    if (! preg_match('/name="_token" value="([^"]+)"/', $html, $csrf)) {
        throw new RuntimeException('O formulário de upload não foi carregado.');
    }

    echo "\n1. Uma chave para a seleção de três arquivos\n";
    $id = (string) Str::uuid();
    $enviar = function (array $ordem, int $esperado) use ($root, $http, $csrf, $id) {
        $partes = [['name' => '_token', 'contents' => $csrf[1]]];
        foreach ($ordem as $i) {
            $nome = "exemplo-0$i.txt";
            $partes[] = ['name' => 'files[]', 'filename' => $nome, 'contents' => file_get_contents("$root/arquivos-exemplo/$nome")];
        }
        $resposta = $http->post('/uploads', [
            'headers' => ['Accept' => 'application/json', 'Idempotency-Key' => $id], 'multipart' => $partes,
        ]);
        $dados = json_decode($resposta->getBody(), true);
        $mesmoLote = ($dados['batch_id'] ?? null) === $id && $dados['replayed'] === ($esperado === 200);
        conferir($resposta->getStatusCode() === $esperado && ($esperado === 409 || $mesmoLote),
            'Ordem '.implode(', ', $ordem).' → HTTP '.$resposta->getStatusCode());
    };
    $enviar([1, 2, 3], 201);
    $enviar([1, 2, 3], 200);
    $enviar([3, 2, 1], 409);

    echo "\n2. O Laravel salva, mas a engine recebe HTTP 503\n";
    $go = new Process([$tmp.'/engine', $disco.'/ready'], $tmp, [
        'PROCESSING_URL' => $url[0].'/api/processing', 'ENGINE_WORKERS' => '1',
    ]);
    $go->start();
    aguardar($go, $tmp.'/eventos', 1);
    $go->stop();
    $db = new PDO('sqlite:'.$env['DB_DATABASE']);
    $ler = fn () => $db->query('SELECT status, total_lines, total_bytes, processing_time_ms, reported_ms FROM file_processings ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $primeiro = $ler();
    conferir(count($primeiro) === 3 && array_column($primeiro, 'status') === array_fill(0, 3, 'completed')
        && array_sum(array_column($primeiro, 'total_lines')) === 9 && array_sum(array_column($primeiro, 'total_bytes')) === 237,
        'Nova consulta → HTTP 204. O lote permanece com 3 arquivos, 9 linhas e 237 bytes.');

    echo "\n3. Reinício do Go sem o mapa em memória\n";
    $go->start();
    aguardar($go, $tmp.'/eventos', 4);
    $go->stop();
    $eventos = file($tmp.'/eventos', FILE_IGNORE_NEW_LINES);
    conferir(count(array_keys($eventos, 'completed 503')) === 1 && count(array_keys($eventos, 'completed 200')) === 2
        && $ler() === $primeiro, 'Três novas respostas 204. Nenhum resultado regravado.');

    echo "\n4. O que define o mesmo resultado?\n";
    $resultado = json_decode(file_get_contents($tmp.'/resultado.json'), true);
    $relatar = fn ($dados) => $http->post('/api/processing', [
        'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'], 'json' => $dados,
    ])->getStatusCode();
    $resultado['processing_time_ms'] += 10;
    conferir($relatar($resultado) === 200 && $ler() === $primeiro, 'Outra duração → HTTP 200. O tempo original foi preservado.');
    $resultado['total_lines']++;
    conferir($relatar($resultado) === 409 && $ler() === $primeiro, 'Outra contagem → HTTP 409. O resultado original foi preservado.');
} catch (Throwable $error) {
    if (file_exists($tmp.'/logs/laravel.log')) {
        fwrite(STDERR, fgets(fopen($tmp.'/logs/laravel.log', 'r')));
    } elseif ($php) {
        fwrite(STDERR, $php->getErrorOutput());
    }
    throw $error;
} finally {
    $go?->stop();
    $php?->stop();
    $fs->deleteDirectory($tmp);
}
