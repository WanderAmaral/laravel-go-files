<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadRequest;
use App\Services\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    public function __invoke(UploadRequest $request, UploadService $service): JsonResponse|RedirectResponse
    {
        $files = array_values($request->validated('files'));
        $id = strtolower($request->validated('key') ?? (string) Str::uuid());
        $created = $service->receive($id, $files);

        // Uma chave repetida não dá a outra sessão o direito de cancelar o lote.
        if ($created) {
            $request->session()->put('uploads.'.$id, true);
        }

        if ($request->expectsJson()) {
            return response()->json(['batch_id' => $id, 'replayed' => ! $created], $created ? 201 : 200);
        }

        return redirect()->route('dashboard')->with('upload_success', count($files));
    }
}
