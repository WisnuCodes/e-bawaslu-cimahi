<?php

namespace App\Http\Requests\Disposisi;

use App\Models\DisposisiSurat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDisposisiStatusRequest extends FormRequest
{
    /**
     * Validasi otorisasi kepemilikan disposisi dilakukan pada lapisan service.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Aturan validasi pembaruan status disposisi (IN_PROGRESS / COMPLETED) beserta bukti tindak lanjut.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isCompleting = strtoupper((string) $this->input('status')) === DisposisiSurat::STATUS_COMPLETED;

        return [
            'status' => [
                'required',
                'string',
                Rule::in([
                    DisposisiSurat::STATUS_IN_PROGRESS,
                    DisposisiSurat::STATUS_COMPLETED,
                ]),
            ],
            'laporan_tindak_lanjut' => [
                $isCompleting ? 'required' : 'nullable',
                'string',
                $isCompleting ? 'min:10' : 'min:0',
                'max:5000',
            ],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'surat_keluar_draft_id' => ['nullable', 'uuid'],
            'file_bukti' => [
                $isCompleting ? 'required_without:surat_keluar_draft_id' : 'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:5120', // Maksimal 5 MB
            ],
        ];
    }

    /**
     * Pesan validasi dalam Bahasa Indonesia.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status baru disposisi wajib diisi.',
            'status.in' => 'Status tujuan hanya boleh IN_PROGRESS atau COMPLETED.',
            'laporan_tindak_lanjut.required' => 'Laporan tindak lanjut wajib diisi saat menyelesaikan disposisi.',
            'laporan_tindak_lanjut.min' => 'Laporan tindak lanjut minimal 10 karakter agar informatif untuk audit.',
            'file_bukti.required' => 'Berkas bukti tindak lanjut (PDF/JPG/PNG) wajib diunggah saat menyelesaikan disposisi.',
            'file_bukti.required_without' => 'Berkas bukti tindak lanjut (PDF/JPG/PNG) wajib diunggah atau pilih surat balasan resmi yang telah terbit.',
            'file_bukti.mimes' => 'Format file bukti tindak lanjut hanya mendukung PDF, JPG, JPEG, atau PNG.',
            'file_bukti.max' => 'Ukuran file bukti tindak lanjut maksimal 5 MB.',
        ];
    }
}
