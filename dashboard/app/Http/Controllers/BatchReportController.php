<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BatchReportController extends Controller
{
    public function __invoke(Request $request, string $batch): JsonResponse
    {
        abort_unless($request->session()->get('uploads.'.$batch), 403);
        $files = DB::table('file_processings')->where('batch_id', $batch)->orderBy('id')
            ->get(['original_name', 'status', 'total_lines', 'total_bytes', 'processing_time_ms', 'error_message']);
        abort_if($files->isEmpty(), 404);
        abort_if($files->contains(fn ($file) => in_array($file->status, ['queued', 'processing'])),
            409, 'O lote ainda está em andamento.');

        // Gerar na resposta evita criar cópias no volume a cada download.
        return response()->json(['batch_id' => $batch, 'files' => $files], 200, [
            'Content-Disposition' => 'attachment; filename="lote-'.$batch.'.json"',
            'Cache-Control' => 'private, no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
