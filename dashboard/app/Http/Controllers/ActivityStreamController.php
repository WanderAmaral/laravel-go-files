<?php

namespace App\Http\Controllers;

use App\Services\ActivityService;
use Illuminate\Http\Request;
use Illuminate\Http\StreamedEvent;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityStreamController extends Controller
{
    public function __invoke(Request $request, ActivityService $service): StreamedResponse
    {
        abort_unless(config('processing.stream'), 404);
        $id = $request->validate(['batch' => ['required', 'uuid']])['batch'];
        $first = $service->snapshot($id);

        // Uma janela curta libera o processo PHP mesmo se o navegador perder a conexão.
        return response()->eventStream(function () use ($service, $id, $first) {
            $previous = null;
            for ($i = 0; $i < 8; $i++) {
                $data = $i === 0 ? $first : $service->snapshot($id);
                $html = view('activity', $data)->render();
                if ($html !== $previous) {
                    yield ['html' => $html];
                    $previous = $html;
                }
                if ($data['batch']->done === $data['batch']->files || connection_aborted()) {
                    break;
                }
                usleep(500_000);
            }
        }, endStreamWith: new StreamedEvent('end', 'ok'));
    }
}
