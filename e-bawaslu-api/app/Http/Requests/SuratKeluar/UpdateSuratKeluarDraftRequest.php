<?php

namespace App\Http\Requests\SuratKeluar;

use App\Models\SuratKeluarDraft;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSuratKeluarDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Aturan validasi pembaruan draft naskah dinas (hanya berlaku saat DRAFT atau PERLU_REVISI).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'klasifikasi_id' => ['sometimes', 'required', 'uuid', 'exists:kode_klasifikasi_surat,id'],
            'divisi_id' => ['sometimes', 'nullable', 'uuid', 'exists:divisi,divisi_id'],
            'jenis_naskah' => ['sometimes', 'required', 'string', Rule::in(SuratKeluarDraft::JENIS_LIST)],
            'sifat' => ['sometimes', 'required', 'string', Rule::in(SuratKeluarDraft::SIFAT_LIST)],
            'tujuan_penerima' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'alamat_tujuan' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'perihal' => ['sometimes', 'required', 'string', 'min:5', 'max:300'],
            'lampiran' => ['sometimes', 'nullable', 'string', 'max:120'],
            'tanggal_surat' => ['sometimes', 'required', 'date'],
            'isi_surat' => ['sometimes', 'required', 'string', 'min:15'],
            'tembusan' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'meta_surat' => ['sometimes', 'nullable', 'array'],
            'meta_surat.hari_tanggal' => ['nullable', 'string', 'max:120'],
            'meta_surat.waktu_mulai' => ['nullable', 'string', 'max:30'],
            'meta_surat.waktu_selesai' => ['nullable', 'string', 'max:30'],
            'meta_surat.tempat' => ['nullable', 'string', 'max:255'],
            'meta_surat.acara' => ['nullable', 'string', 'max:500'],
            'meta_surat.dasar_tugas' => ['nullable', 'string', 'max:2000'],
            'meta_surat.daftar_pegawai_ditugaskan' => ['nullable', 'array', 'max:50'],
            'meta_surat.daftar_pegawai_ditugaskan.*.nama' => ['required_with:meta_surat.daftar_pegawai_ditugaskan', 'string', 'max:150'],
            'meta_surat.daftar_pegawai_ditugaskan.*.jabatan' => ['nullable', 'string', 'max:150'],
            'meta_surat.daftar_pegawai_ditugaskan.*.nip' => ['nullable', 'string', 'max:60'],
            'meta_surat.tanggal_mulai' => ['nullable', 'date'],
            'meta_surat.tanggal_selesai' => ['nullable', 'date'],
            'meta_surat.lokasi_tugas' => ['nullable', 'string', 'max:300'],
            'meta_surat.nomor_surat_rujukan' => ['nullable', 'string', 'max:150'],
            'meta_surat.tanggal_surat_rujukan' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function messages(): array
    {
        return [
            'klasifikasi_id.exists' => 'Kode klasifikasi surat tidak ditemukan.',
            'jenis_naskah.in' => 'Jenis naskah tidak valid.',
            'sifat.in' => 'Sifat surat tidak valid.',
            'perihal.min' => 'Perihal surat minimal 5 karakter.',
            'isi_surat.min' => 'Isi naskah surat minimal 15 karakter.',
        ];
    }
}
