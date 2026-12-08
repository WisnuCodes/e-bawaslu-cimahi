import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from '../api.service';

export interface SignQrResponseData {
  arsip_id: string;
  no_surat: string;
  perihal: string;
  kategori: string;
  qr_verification_token: string;
  document_hash: string;
  verify_url: string;
  signed_at: string;
  signed_at_wib: string;
  signed_file_url: string;
  signed_by: {
    user_id: string;
    name: string;
    role: string;
  };
  page_count: number;
}

export interface PublicVerifyDocumentData {
  qr_verification_token: string;
  document_hash: string;
  jenis_dokumen: string;
  no_surat: string;
  perihal: string;
  tgl_surat: string | null;
  kategori: string;
  klasifikasi: string;
  pengirim: string | null;
  divisi: string;
  signed_by_name: string;
  signed_by_role: string;
  signed_at: string | null;
  signed_at_wib: string;
  verified_count: number;
  last_verified_at: string | null;
  instansi: string;
  algoritma_hash: string;
}

export interface PublicVerifyResponse {
  success: boolean;
  valid: boolean;
  status: 'VERIFIED' | 'INVALID';
  message: string;
  data?: PublicVerifyDocumentData;
}

export interface TamperCheckResult {
  is_authentic: boolean;
  tamper_status: 'IDENTIK' | 'TERINDIKASI_MODIFIKASI';
  message: string;
  expected_hash: string;
  uploaded_hash: string;
  file_name: string;
  file_size: number;
  checked_at: string;
}

@Injectable({
  providedIn: 'root'
})
export class DigitalSignService {
  private api = inject(ApiService);

  // Melakukan pengesahan elektronik & stamping QR-Code SHA-256 pada PDF arsip persuratan
  signQr(arsipId: string): Observable<{ success: boolean; message: string; data: SignQrResponseData }> {
    return this.api.post<{ success: boolean; message: string; data: SignQrResponseData }>(`/arsip/${arsipId}/sign-qr`, {});
  }

  // Mengunduh berkas PDF hasil stamping QR-Code (utuh tanpa modifikasi ulang agar hash SHA-256 identik)
  downloadSignedPdf(arsipId: string): Observable<Blob> {
    return this.api.getBlob(`/arsip/${arsipId}/download-signed`);
  }

  // Verifikasi publik keaslian dokumen berdasarkan token QR-Code (tanpa login)
  verifyPublic(token: string): Observable<PublicVerifyResponse> {
    return this.api.get<PublicVerifyResponse>(`/verify-doc/${encodeURIComponent(token)}`);
  }

  // Uji keutuhan berkas PDF mandiri via perbandingan SHA-256 (Tamper Check, tanpa login)
  checkPdfIntegrity(token: string, file: File): Observable<{ success: boolean; data: TamperCheckResult }> {
    const formData = new FormData();
    formData.append('file_pdf', file);
    return this.api.post<{ success: boolean; data: TamperCheckResult }>(
      `/verify-doc/${encodeURIComponent(token)}/check-pdf`,
      formData
    );
  }
}
