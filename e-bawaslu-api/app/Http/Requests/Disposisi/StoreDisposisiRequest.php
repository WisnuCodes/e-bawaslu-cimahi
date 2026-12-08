<?php

namespace App\Http\Requests\Disposisi;

use App\Models\DisposisiSurat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDisposisiRequest extends FormRequest
{
    /**
     * Validasi otorisasi dilakukan secara rinci pada lapisan service sesuai hierarki RBAC.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Aturan validasi pembuatan instruksi disposisi baru atau penerusan sub-disposisi.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'arsip_id' => ['required', 'uuid', 'exists:arsip_dokumen,id'],
            'parent_id' => ['nullable', 'uuid', 'exists:disposisi_surat,id'],
            'penerima_id' => ['required', 'uuid', 'exists:users,user_id'],
            'instruksi' => ['required', 'string', 'min:5', 'max:3000'],
            'catatan_pimpinan' => ['nullable', 'string', 'max:3000'],
            'sifat' => ['required', 'string', Rule::in(DisposisiSurat::SIFAT_LIST)],
            'batas_waktu' => ['nullable', 'date'],
        ];
    }

    /**
     * Pesan kesalahan validasi berbahasa Indonesia yang mudah dipahami pengguna.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'arsip_id.required' => 'Dokumen surat masuk wajib dipilih.',
            'arsip_id.exists' => 'Dokumen surat masuk tidak ditemukan di arsip.',
            'parent_id.exists' => 'Disposisi induk tidak ditemukan.',
            'penerima_id.required' => 'Pegawai atau pejabat penerima disposisi wajib dipilih.',
            'penerima_id.exists' => 'Penerima disposisi tidak terdaftar.',
            'instruksi.required' => 'Isi instruksi disposisi wajib diisi.',
            'instruksi.min' => 'Instruksi disposisi minimal 5 karakter.',
            'sifat.required' => 'Sifat urgensi disposisi wajib dipilih.',
            'sifat.in' => 'Sifat disposisi harus salah satu dari: BIASA, PENTING, SEGERA, SANGAT_SEGERA, atau RAHASIA.',
            'batas_waktu.date' => 'Format tanggal batas waktu tidak valid.',
        ];
    }
}
