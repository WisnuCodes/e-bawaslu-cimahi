<?php

namespace App\Http\Requests\SuratKeluar;

use Illuminate\Foundation\Http\FormRequest;

class StoreKodeKlasifikasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Aturan validasi penambahan master kode klasifikasi surat Perbawaslu 11/2020.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'min:2', 'max:30', 'unique:kode_klasifikasi_surat,kode'],
            'nama_klasifikasi' => ['required', 'string', 'min:3', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'kode.required' => 'Kode klasifikasi wajib diisi (contoh: PM.00.02).',
            'kode.unique' => 'Kode klasifikasi tersebut sudah terdaftar dalam sistem.',
            'nama_klasifikasi.required' => 'Nama klasifikasi surat wajib diisi.',
        ];
    }
}
