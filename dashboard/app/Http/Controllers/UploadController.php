<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:100'],
            'files.*' => ['required', 'file', 'extensions:txt', 'max:102400'],
        ]);

        $totalBytes = array_sum(array_map(
            static fn ($file) => $file->getSize(),
            $validated['files'],
        ));

        if ($totalBytes > 100 * 1024 * 1024) {
            return back()->withErrors([
                'files' => 'O tamanho total dos arquivos não pode passar de 100 MB por envio.',
            ]);
        }

        $disk = Storage::disk('incoming');
        $disk->makeDirectory('staging');
        $disk->makeDirectory('ready');

        $receivedFiles = [];

        foreach ($validated['files'] as $file) {
            $originalName = $file->getClientOriginalName();
            $baseName = basename(str_replace('\\', '/', $originalName));
            $safeName = preg_replace('/[^\pL\pN._-]+/u', '-', $baseName) ?: 'arquivo.txt';
            $safeName = trim($safeName, '-');

            if ($safeName === '' || ! str_ends_with(strtolower($safeName), '.txt')) {
                $safeName = 'arquivo.txt';
            }

            $storedName = Str::uuid().'--'.$safeName;
            $stagedPath = $file->storeAs('staging', $storedName, 'incoming');
            $readyPath = 'ready/'.$storedName;

            if ($stagedPath === false) {
                abort(500, 'Não foi possível preparar o arquivo para a engine.');
            }

            $disk->move($stagedPath, $readyPath);

            if ($disk->exists($stagedPath) || ! $disk->exists($readyPath)) {
                abort(500, 'Não foi possível preparar o arquivo para a engine.');
            }

            $receivedFiles[] = $originalName;
        }

        return redirect()
            ->route('dashboard')
            ->with('upload_success', count($receivedFiles))
            ->with('upload_files', $receivedFiles);
    }
}
