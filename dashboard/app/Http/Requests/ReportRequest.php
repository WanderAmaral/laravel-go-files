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
            'stored_name' => ['required', 'string', 'max:255', 'regex:/^[^\/\\\\]+\.txt$/iu'],
            'status' => ['required', 'in:processing,completed,failed'],
            'total_lines' => ['required_if:status,completed', 'integer', 'min:0'],
            'total_bytes' => ['required_if:status,completed', 'integer', 'min:0'],
            'processing_time_ms' => ['required_unless:status,processing', 'numeric', 'min:0'],
        ];
    }
}
