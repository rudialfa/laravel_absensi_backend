<?php

namespace App\Services\Hardware;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

/**
 * H1: cara absen pelanggan dan paket langganan yang berlaku untuknya.
 *   software : absen lewat aplikasi (semua pelanggan lama) -> hanya paket umum (solution kosong)
 *   rfid     : sekolah dengan kartu RFID + reader
 *   barcode  : company dengan QR / barcode + scanner
 * Pelanggan hardware melihat paket khusus solusinya bila superadmin sudah membuatnya;
 * kalau belum ada, tetap melihat paket umum seperti sekarang.
 */
class HardwareSolution
{
    public const SOLUTIONS = ['software', 'rfid', 'barcode'];

    public const LABEL = ['software' => 'Software (aplikasi HP)', 'rfid' => 'Hardware RFID', 'barcode' => 'Hardware Barcode / QR'];

    public static function untuk(?Company $c): string
    {
        $s = $c?->attendance_solution;

        return in_array($s, self::SOLUTIONS, true) ? $s : 'software';
    }

    /** Jenis harga hardware: company untuk perusahaan, school untuk sekolah / pesantren. */
    public static function jenisPelanggan(?Company $c): string
    {
        return ($c?->type ?? 'company') === 'company' ? 'company' : 'school';
    }

    /**
     * Saring paket langganan untuk pelanggan ini. Dipanggil setelah syarat lain (aktif, gratis, jenis lembaga)
     * sudah dipasang pada query, supaya pengecekan "ada paket khusus?" memakai syarat yang sama.
     */
    public static function saringPaket(Builder $q, ?Company $c): Builder
    {
        $solusi = self::untuk($c);
        if ($solusi !== 'software' && (clone $q)->where('solution', $solusi)->exists()) {
            return $q->where('solution', $solusi);
        }

        return $q->whereNull('solution');
    }
}
