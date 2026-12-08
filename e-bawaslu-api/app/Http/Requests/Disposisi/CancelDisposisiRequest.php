<?php

namespace App\Http\Requests\Disposisi;

use Illuminate\Foundation\Http\FormRequest;

class CancelDisposisiRequest extends FormRequest
{
    /**
     * Validasi otorisasi pembatalan dilakukan pada lapisan service.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Aturan validasi alasan pembatalan disposisi.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'alasan' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * Pesan validasi Bahasa Indonesia.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'alasan.required' => 'Alasan pembatalan disposisi wajib diisi untuk jejak audit.',
            'alasan.min' => 'Alasan pembatalan minimal 5 karakter.',
        ];
    }
}
