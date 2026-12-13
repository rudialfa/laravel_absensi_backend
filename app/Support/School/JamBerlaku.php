<?php

namespace App\Support\School;

/**
 * Jam sekolah / jam kerja yang berlaku untuk satu orang pada satu tanggal
 * (hasil SchoolHoursService setelah jam bawaan unit, aturan jam, jadwal pegawai, dan hari libur digabung).
 * Semua jam dalam format "HH:MM:SS" waktu lokal unit.
 */
final class JamBerlaku
{
    /** @param array<int, string> $sumber nama aturan yang dipakai (untuk ditampilkan / dicek) */
    public function __construct(
        public readonly bool $hariSekolah,
        public readonly string $gateOpen,
        public readonly string $checkIn,
        public readonly string $lateAfter,
        public readonly string $checkOutEarliest,
        public readonly string $checkOut,
        public readonly string $autoAbsent,
        public readonly bool $libur = false,
        public readonly array $sumber = [],
    ) {
    }

    public function toArray(): array
    {
        return [
            'hari_sekolah'       => $this->hariSekolah,
            'libur'              => $this->libur,
            'gate_open_at'       => $this->gateOpen,
            'check_in_time'      => $this->checkIn,
            'late_after'         => $this->lateAfter,
            'check_out_earliest' => $this->checkOutEarliest,
            'check_out_time'     => $this->checkOut,
            'auto_absent_at'     => $this->autoAbsent,
            'sumber'             => $this->sumber,
        ];
    }
}
