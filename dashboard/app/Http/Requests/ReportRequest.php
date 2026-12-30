<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Storage;

class ReportRequest extends FormRequest
{
    // O Compose gera o segredo no volume privado que os dois serviços montam.
    public function authorize(): bool
    {
        $disk = Storage::disk('incoming');
        $token = $disk->exists('.engine-token') ? trim($disk->get('.engine-token')) : '';

        return $token !== '' && hash_equals($token, $this->bearerToken() ?? '');
    }

    protected function failedAuthorization(): void
    {
        abort(401);
    }

    public function rules(): array
    {
        return [
            'stored_name' => ['required', 'string', 'max:255', 'regex:/\A[^\/\\\\[:cntrl:]]+\.txt\z/iu'],
            'worker_id' => ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/'],
            'workers' => ['required', 'integer', 'between:1,64'],
            'status' => ['required', 'in:processing,progress,completed,failed'],
            'retry_reason' => ['prohibited_unless:status,processing', 'in:timeout,network,unavailable,auth'],
            'bytes_read' => ['required_if:status,progress', 'integer', 'min:0'],
            'total_lines' => ['required_if:status,completed', 'integer', 'min:0'],
            'total_bytes' => ['required_if:status,completed', 'integer', 'min:0'],
            'processing_time_ms' => ['required_if:status,completed,failed', 'numeric', 'min:0'],
        ];
    }
}
