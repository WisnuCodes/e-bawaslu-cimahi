<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Aturan Validasi Koordinat GPS
 * Memastikan string koordinat memiliki format "latitude, longitude" dengan nilai numerik
 * serta rentang derajat yang valid di permukaan bumi.
 */
class Coordinates implements ValidationRule
{
    /**
     * Menjalankan validasi terhadap atribut koordinat GPS yang dikirimkan.
     *
     * @param string $attribute Nama atribut input
     * @param mixed $value Nilai koordinat yang dikirimkan
     * @param Closure $fail Callback jika validasi gagal
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Pisahkan string koordinat berdasarkan pemisah koma
        $parts = is_string($value) ? explode(',', $value) : [];

        // Validasi: harus terdiri dari 2 bagian (latitude & longitude), bernilai numerik,
        // serta nilai latitude antara -90 s.d. 90 dan longitude antara -180 s.d. 180 derajat
        if (count($parts) !== 2 || !is_numeric(trim($parts[0])) || !is_numeric(trim($parts[1]))
            || abs((float) $parts[0]) > 90 || abs((float) $parts[1]) > 180) {
            $fail('Koordinat harus berupa latitude, longitude yang valid.');
        }
    }
}
