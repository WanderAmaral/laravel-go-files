<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UploadRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['key' => $this->header('Idempotency-Key', $this->input('key'))]);
    }

    public function rules(): array
    {
        return [
            'key' => ['nullable', 'uuid'],
            'files' => ['required', 'array', 'min:1', 'max:100'],
            'files.*' => ['required', 'file', 'extensions:txt', 'max:102400'],
        ];
    }

    // O limite do PHP vale por arquivo. O formulário também limita a soma do lote.
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $bytes = array_sum(array_map(fn ($file) => $file->getSize(), $this->file('files')));
            if ($bytes > 100 * 1024 * 1024) {
                $validator->errors()->add('files', 'O limite total é de 100 MB por envio.');
            }
        }];
    }
}
