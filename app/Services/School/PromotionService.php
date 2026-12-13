<?php

namespace App\Services\School;

use App\Models\School\AcademicYear;
use App\Models\School\DormResident;
use App\Models\School\SchoolClass;
use App\Models\School\Student;
use App\Support\SchoolContext;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kenaikan kelas massal di akhir tahun ajaran.
 *
 * 1. plan()    : susun rencana (TIDAK mengubah data). Tujuan tiap kelas ditentukan otomatis:
 *                - kelas tingkat N di tahun tujuan, unit sama, nama sejenis ("7A" -> "8A", "X IPA 1" -> "XI IPA 1");
 *                - kalau tingkat N+1 hanya ada satu kelas, itu yang dipakai;
 *                - kalau tingkat N adalah tingkat tertinggi unit itu dan tidak ada tingkat N+1 -> LULUS.
 *                Peta manual ($petaKelas) dan pengecualian per siswa ($perSiswa) mengalahkan aturan otomatis.
 * 2. execute() : jalankan rencana yang TIDAK punya kesalahan, dalam satu transaksi.
 *
 * Aksi per siswa: naik, tinggal (tinggal kelas), lulus, keluar.
 * Riwayat kelas tetap tersimpan (student_class_histories), kartu siswa yang lulus/keluar otomatis
 * dinonaktifkan (Student::markLeft), dan masa tinggal asramanya ditutup.
 */
class PromotionService
{
    private const ROMAWI = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /**
     * @param array<int, int|string> $petaKelas [id kelas asal => id kelas tujuan | 'lulus']
     * @param array<int, int|string> $perSiswa  [id siswa => id kelas tujuan | 'tinggal' | 'lulus' | 'keluar' | 'naik']
     * @return array{from_year: AcademicYear, to_year: AcademicYear, moves: array<int, array>, errors: array<int, string>, summary: array<string, int>}
     */
    public function plan(int $companyId, int $dariTahunId, int $keTahunId, array $petaKelas = [], array $perSiswa = []): array
    {
        $dari = AcademicYear::forSchool($companyId)->find($dariTahunId);
        $ke   = AcademicYear::forSchool($companyId)->find($keTahunId);
        if (!$dari || !$ke) {
            throw new DomainException('Tahun ajaran asal / tujuan tidak ditemukan di lembaga ini.');
        }
        if ($dari->id === $ke->id) {
            throw new DomainException('Tahun ajaran asal dan tujuan tidak boleh sama.');
        }
        if ($ke->start_date && $dari->start_date && $ke->start_date->lte($dari->start_date)) {
            throw new DomainException('Tahun ajaran tujuan harus sesudah tahun ajaran asal.');
        }

        $kelasAsal = SchoolClass::forSchool($companyId)->where('academic_year_id', $dari->id)->orderBy('school_unit_id')->orderBy('grade_level')->orderBy('name')->get();
        $kelasTujuan = SchoolClass::forSchool($companyId)->where('academic_year_id', $ke->id)->where('is_active', true)->get();
        $kelasTujuanById = $kelasTujuan->keyBy('id');

        $errors = [];
        $moves = [];

        foreach ($kelasAsal as $k) {
            $siswa = Student::forSchool($companyId)->where('current_class_id', $k->id)->where('status', 'aktif')->orderBy('name')->get();
            if ($siswa->isEmpty()) {
                continue;
            }

            // Tujuan kelas
            $tujuanKelas = null;
            $alasanGagal = null;
            if (array_key_exists($k->id, $petaKelas)) {
                $v = $petaKelas[$k->id];
                if ($v === 'lulus') {
                    $tujuanKelas = 'lulus';
                } elseif ($kelasTujuanById->has((int) $v) && (int) $kelasTujuanById[(int) $v]->school_unit_id === (int) $k->school_unit_id) {
                    $tujuanKelas = $kelasTujuanById[(int) $v];
                } else {
                    $alasanGagal = "Kelas {$k->name}: tujuan di peta kelas bukan kelas aktif di tahun {$ke->name} pada unit yang sama.";
                }
            } else {
                [$tujuanKelas, $alasanGagal] = $this->tujuanOtomatis($k, $kelasAsal, $kelasTujuan);
            }

            foreach ($siswa as $s) {
                $aksi = $tujuanKelas === 'lulus' ? 'lulus' : 'naik';
                $ke_ = $tujuanKelas instanceof SchoolClass ? $tujuanKelas : null;
                $gagal = $alasanGagal;

                if (array_key_exists($s->id, $perSiswa)) {
                    $v = $perSiswa[$s->id];
                    $gagal = null;
                    if (in_array($v, ['lulus', 'keluar'], true)) {
                        $aksi = $v;
                        $ke_ = null;
                    } elseif ($v === 'tinggal') {
                        $aksi = 'tinggal';
                        $ke_ = $this->kelasSetingkat($k, $kelasTujuan);
                        if (!$ke_) {
                            $gagal = "Siswa {$s->name} ({$s->nis}) tinggal kelas, tetapi kelas tingkat {$k->grade_level} di tahun {$ke->name} tidak bisa ditentukan otomatis. Sebutkan kelas tujuannya.";
                        }
                    } elseif ($v === 'naik') {
                        $gagal = $alasanGagal;
                    } elseif ($kelasTujuanById->has((int) $v)) {
                        $ke_ = $kelasTujuanById[(int) $v];
                        $aksi = (int) $ke_->grade_level <= (int) $k->grade_level ? 'tinggal' : 'naik';
                    } else {
                        $gagal = "Siswa {$s->name} ({$s->nis}): kelas tujuan bukan kelas aktif di tahun {$ke->name}.";
                    }
                }

                if ($gagal) {
                    $errors[] = $gagal;
                }

                $moves[] = [
                    'student_id'    => $s->id,
                    'nis'           => $s->nis,
                    'nama'          => $s->name,
                    'kelas_asal'    => $k->name,
                    'kelas_asal_id' => $k->id,
                    'aksi'          => $gagal ? 'gagal' : $aksi,
                    'kelas_tujuan'  => $ke_?->name ?? ($aksi === 'lulus' || $aksi === 'keluar' ? '-' : ''),
                    'kelas_tujuan_id' => $gagal ? null : $ke_?->id,
                ];
            }
        }

        // Kapasitas kelas tujuan
        $masuk = collect($moves)->whereNotNull('kelas_tujuan_id')->countBy('kelas_tujuan_id');
        foreach ($masuk as $kelasId => $jumlah) {
            $kt = $kelasTujuanById[$kelasId];
            if ($kt->capacity) {
                $sudahAda = Student::forSchool($companyId)->where('current_class_id', $kt->id)->where('status', 'aktif')->count();
                if ($sudahAda + $jumlah > $kt->capacity) {
                    $errors[] = "Kelas {$kt->name} ({$ke->name}) melebihi kapasitas: {$sudahAda} + {$jumlah} > {$kt->capacity}.";
                }
            }
        }

        $errors = array_values(array_unique($errors));

        return [
            'from_year' => $dari,
            'to_year'   => $ke,
            'moves'     => $moves,
            'errors'    => $errors,
            'summary'   => collect($moves)->countBy('aksi')->all() + ['total' => count($moves)],
        ];
    }

    /** Jalankan rencana dari plan(). Ditolak bila rencana masih punya kesalahan. @return array<string, int> */
    public function execute(int $companyId, array $rencana, ?string $tanggal = null, bool $aktifkanTahunTujuan = false): array
    {
        if (!empty($rencana['errors'])) {
            throw new DomainException('Rencana kenaikan kelas masih punya ' . count($rencana['errors']) . ' kesalahan. Perbaiki dulu.');
        }

        $tgl = Carbon::parse($tanggal ?? ($rencana['to_year']->start_date ?? now()));

        return SchoolContext::run($companyId, function () use ($companyId, $rencana, $tgl, $aktifkanTahunTujuan) {
            return DB::transaction(function () use ($companyId, $rencana, $tgl, $aktifkanTahunTujuan) {
                $hasil = ['naik' => 0, 'tinggal' => 0, 'lulus' => 0, 'keluar' => 0, 'dilewati' => 0];
                $kelas = SchoolClass::forSchool($companyId)->whereIn('id', collect($rencana['moves'])->pluck('kelas_tujuan_id')->filter()->unique())->get()->keyBy('id');
                $asrama = app(DormitoryService::class);

                foreach ($rencana['moves'] as $m) {
                    $s = Student::forSchool($companyId)->whereKey($m['student_id'])->lockForUpdate()->first();
                    // Sudah dipindah / statusnya berubah sejak rencana dibuat -> lewati.
                    if (!$s || $s->status !== 'aktif' || (int) $s->current_class_id !== (int) $m['kelas_asal_id']) {
                        $hasil['dilewati']++;
                        continue;
                    }

                    if (in_array($m['aksi'], ['naik', 'tinggal'], true)) {
                        $s->assignToClass($kelas[$m['kelas_tujuan_id']], $m['aksi'], $tgl);
                    } elseif (in_array($m['aksi'], ['lulus', 'keluar'], true)) {
                        $s->markLeft($m['aksi'], $tgl);
                        if (DormResident::where('student_id', $s->id)->whereNull('end_date')->exists()) {
                            $asrama->release($s, $tgl->toDateString());
                        }
                    } else {
                        $hasil['dilewati']++;
                        continue;
                    }
                    $hasil[$m['aksi']]++;
                }

                if ($aktifkanTahunTujuan) {
                    AcademicYear::forSchool($companyId)->findOrFail($rencana['to_year']->id)->activate();
                }

                return $hasil;
            });
        });
    }

    /**
     * Ubah daftar baris file peta (kolom: kelas_asal, kelas_tujuan, nis) menjadi [$petaKelas, $perSiswa].
     * kelas_tujuan boleh nama kelas di tahun tujuan, "lulus", "tinggal", atau "keluar" (dua terakhir hanya per siswa).
     *
     * @return array{0: array<int, int|string>, 1: array<int, int|string>, 2: array<int, string>}
     */
    public function parseMap(int $companyId, int $dariTahunId, int $keTahunId, array $baris): array
    {
        $asal = SchoolClass::forSchool($companyId)->where('academic_year_id', $dariTahunId)->get();
        $tujuan = SchoolClass::forSchool($companyId)->where('academic_year_id', $keTahunId)->get();
        $cari = fn (Collection $daftar, string $nama) => $daftar->filter(fn ($k) => strcasecmp(trim($k->name), trim($nama)) === 0);

        $petaKelas = [];
        $perSiswa = [];
        $errors = [];

        foreach ($baris as $r) {
            $no = $r['_baris'] ?? '?';
            $nis = trim((string) ($r['nis'] ?? ''));
            $namaAsal = trim((string) ($r['kelas_asal'] ?? ''));
            $nilai = trim((string) ($r['kelas_tujuan'] ?? ($r['aksi'] ?? '')));
            $kecil = strtolower($nilai);

            if ($nilai === '') {
                $errors[] = "Baris {$no}: kelas_tujuan kosong.";
                continue;
            }

            if ($nis !== '') {
                $s = Student::forSchool($companyId)->where('nis', $nis)->first();
                if (!$s) {
                    $errors[] = "Baris {$no}: siswa dengan NIS {$nis} tidak ditemukan.";
                    continue;
                }
                if (in_array($kecil, ['lulus', 'tinggal', 'keluar', 'naik'], true)) {
                    $perSiswa[$s->id] = $kecil;
                    continue;
                }
                $k = $cari($tujuan, $nilai);
                $kelasSekarang = $asal->firstWhere('id', $s->current_class_id);
                if ($kelasSekarang) {
                    $k = $k->where('school_unit_id', $kelasSekarang->school_unit_id);
                }
                if ($k->count() !== 1) {
                    $errors[] = "Baris {$no}: kelas tujuan \"{$nilai}\" tidak ditemukan (atau lebih dari satu) di tahun tujuan.";
                    continue;
                }
                $perSiswa[$s->id] = $k->first()->id;
                continue;
            }

            $ka = $cari($asal, $namaAsal);
            if ($namaAsal === '' || $ka->count() !== 1) {
                $errors[] = "Baris {$no}: kelas asal \"{$namaAsal}\" tidak ditemukan (atau lebih dari satu) di tahun asal.";
                continue;
            }
            if ($kecil === 'lulus') {
                $petaKelas[$ka->first()->id] = 'lulus';
                continue;
            }
            $kt = $cari($tujuan, $nilai)->where('school_unit_id', $ka->first()->school_unit_id);
            if ($kt->count() !== 1) {
                $errors[] = "Baris {$no}: kelas tujuan \"{$nilai}\" tidak ditemukan di tahun tujuan pada unit yang sama.";
                continue;
            }
            $petaKelas[$ka->first()->id] = $kt->first()->id;
        }

        return [$petaKelas, $perSiswa, $errors];
    }

    // =================================================================
    // Pembantu
    // =================================================================

    /** @return array{0: SchoolClass|string|null, 1: ?string} */
    private function tujuanOtomatis(SchoolClass $k, Collection $kelasAsal, Collection $kelasTujuan): array
    {
        $tingkat = (int) $k->grade_level;
        $calon = $kelasTujuan->where('school_unit_id', $k->school_unit_id)->where('grade_level', $tingkat + 1);

        if ($calon->isEmpty()) {
            $tertinggi = (int) $kelasAsal->where('school_unit_id', $k->school_unit_id)->max('grade_level');
            if ($tingkat >= $tertinggi) {
                return ['lulus', null];
            }

            return [null, "Kelas {$k->name}: belum ada kelas tingkat " . ($tingkat + 1) . ' di tahun tujuan. Buat dulu kelasnya, atau isi peta kelas.'];
        }

        $nama = $this->namaTingkatBerikut($k->name, $tingkat, $tingkat + 1);
        if ($nama !== null) {
            $cocok = $calon->filter(fn ($c) => strcasecmp(trim($c->name), $nama) === 0);
            if ($cocok->count() === 1) {
                return [$cocok->first(), null];
            }
        }

        if ($calon->count() === 1) {
            return [$calon->first(), null];
        }

        return [null, "Kelas {$k->name}: tujuan tidak bisa ditentukan otomatis (ada " . $calon->count() . ' kelas tingkat ' . ($tingkat + 1) . ', tidak ada yang namanya sejenis). Isi peta kelas.'];
    }

    private function kelasSetingkat(SchoolClass $k, Collection $kelasTujuan): ?SchoolClass
    {
        $calon = $kelasTujuan->where('school_unit_id', $k->school_unit_id)->where('grade_level', (int) $k->grade_level);
        $sama = $calon->filter(fn ($c) => strcasecmp(trim($c->name), trim($k->name)) === 0);

        if ($sama->count() === 1) {
            return $sama->first();
        }

        return $calon->count() === 1 ? $calon->first() : null;
    }

    /** "7A" -> "8A", "VII-B" -> "VIII-B", "X IPA 1" -> "XI IPA 1". Null bila nama tidak diawali tingkatnya. */
    private function namaTingkatBerikut(string $nama, int $dari, int $ke): ?string
    {
        $nama = trim($nama);

        if (preg_match('/^' . $dari . '(?!\d)(.*)$/', $nama, $m)) {
            return $ke . $m[1];
        }

        $romawiDari = self::ROMAWI[$dari] ?? null;
        $romawiKe = self::ROMAWI[$ke] ?? null;
        if ($romawiDari && $romawiKe && preg_match('/^' . $romawiDari . '(?![IVX])(.*)$/i', $nama, $m)) {
            return $romawiKe . $m[1];
        }

        return null;
    }
}
