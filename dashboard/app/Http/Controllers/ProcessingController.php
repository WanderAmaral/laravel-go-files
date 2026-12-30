<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Services\ActivityService;
use App\Services\ProcessingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProcessingController extends Controller
{
    public function activity(Request $request, ActivityService $service): Response
    {
        $selected = $request->validate(['batch' => ['nullable', 'uuid']])['batch'] ?? null;

        return response()->view('activity', $service->snapshot($selected))->header('Cache-Control', 'no-store');
    }

    public function report(ReportRequest $request, ProcessingService $service): Response
    {
        // sendReport em engine/report.go interpreta 204 como ordem para pular a leitura.
        return response('', $service->record($request->validated()) ? 200 : 204);
    }

    public function cancel(Request $request, string $batch, ProcessingService $service): JsonResponse
    {
        abort_unless($request->session()->get('uploads.'.$batch), 403);

        return response()->json(['cancelled' => $service->cancel($batch)]);
    }
}
