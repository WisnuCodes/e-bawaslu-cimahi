<?php

namespace App\Http\Requests\SuratKeluar;

use App\Models\SuratKeluarDraft;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSuratKeluarDraftRequest extends FormRequest
{
    /**
     * Pengecekan otorisasi peran dilakukan secara ketat di lapisan service agar pesan 403 konsisten.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Aturan validasi pembuatan draft naskah dinas keluar (4 jenis template Perbawaslu 11/2020).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'disposisi_id' => ['nullable', 'uuid', 'exists:disposisi_surat,id'],
            'klasifikasi_id' => ['required', 'uuid', 'exists:kode_klasifikasi_surat,id'],
            'divisi_id' => ['nullable', 'uuid', 'exists:divisi,divisi_id'],
            'jenis_naskah' => ['required', 'string', Rule::in(SuratKeluarDraft::JENIS_LIST)],
            'sifat' => ['required', 'string', Rule::in(SuratKeluarDraft::SIFAT_LIST)],
            'tujuan_penerima' => ['required', 'string', 'min:3', 'max:255'],
            'alamat_tujuan' => ['nullable', 'string', 'max:1000'],
            'perihal' => ['required', 'string', 'min:5', 'max:300'],
            'lampiran' => ['nullable', 'string', 'max:120'],
            'tanggal_surat' => ['required', 'date'],
            'isi_surat' => ['required', 'string', 'min:15'],
            'tembusan' => ['nullable', 'string', 'max:2000'],
            'meta_surat' => ['nullable', 'array'],

            // Metadata terstruktur opsional untuk SURAT_UNDANGAN (siap integrasi Modul Agenda Rapat / Opsi 4)
            'meta_surat.hari_tanggal' => ['nullable', 'string', 'max:120'],
            'meta_surat.waktu_mulai' => ['nullable', 'string', 'max:30'],
            'meta_surat.waktu_selesai' => ['nullable', 'string', 'max:30'],
            'meta_surat.tempat' => ['nullable', 'string', 'max:255'],
            'meta_surat.acara' => ['nullable', 'string', 'max:500'],

            // Metadata terstruktur opsional untuk SURAT_TUGAS
            'meta_surat.dasar_tugas' => ['nullable', 'string', 'max:2000'],
            'meta_surat.daftar_pegawai_ditugaskan' => ['nullable', 'array', 'max:50'],
            'meta_surat.daftar_pegawai_ditugaskan.*.nama' => ['required_with:meta_surat.daftar_pegawai_ditugaskan', 'string', 'max:150'],
            'meta_surat.daftar_pegawai_ditugaskan.*.jabatan' => ['nullable', 'string', 'max:150'],
            'meta_surat.daftar_pegawai_ditugaskan.*.nip' => ['nullable', 'string', 'max:60'],
            'meta_surat.tanggal_mulai' => ['nullable', 'date'],
            'meta_surat.tanggal_selesai' => ['nullable', 'date'],
            'meta_surat.lokasi_tugas' => ['nullable', 'string', 'max:300'],

            // Metadata terstruktur opsional untuk SURAT_BALASAN
            'meta_surat.nomor_surat_rujukan' => ['nullable', 'string', 'max:150'],
            'meta_surat.tanggal_surat_rujukan' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * Pesan kesalahan validasi berbahasa Indonesia.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'klasifikasi_id.required' => 'Kode klasifikasi surat (Perbawaslu 11/2020) wajib dipilih.',
            'klasifikasi_id.exists' => 'Kode klasifikasi surat yang dipilih tidak ditemukan.',
            'jenis_naskah.required' => 'Jenis naskah dinas wajib dipilih.',
            'jenis_naskah.in' => 'Jenis naskah hanya boleh SURAT_BALASAN, SURAT_TUGAS, SURAT_UNDANGAN, atau NOTA_DINAS.',
            'sifat.required' => 'Sifat surat wajib dipilih.',
            'sifat.in' => 'Sifat surat hanya boleh BIASA, PENTING, SEGERA, atau RAHASIA.',
            'tujuan_penerima.required' => 'Tujuan penerima surat wajib diisi.',
            'perihal.required' => 'Perihal surat wajib diisi (minimal 5 karakter).',
            'tanggal_surat.required' => 'Tanggal surat wajib diisi.',
            'isi_surat.required' => 'Isi naskah surat wajib diisi (minimal 15 karakter).',
            'isi_surat.min' => 'Isi naskah surat minimal 15 karakter agar jelas dan informatif.',
        ];
    }
}
