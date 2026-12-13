<?php

namespace App\Services\School;

use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\RfidCard;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Support\School\Biodata;
use App\Support\School\SpreadsheetReader;
use App\Support\SchoolContext;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Impor data siswa dari Excel (.xlsx) atau .csv.
 *
 * Kolom (judul boleh huruf besar/kecil; beberapa nama lain juga dikenali, termasuk nama kolom ekspor Dapodik
 * seperti NIPD, Rombel Saat Ini, Anak ke-berapa, No KK, Jenis Tinggal):
 *   nis*, nama*, jk* (L/P), nisn, kelas, unit, tempat_lahir, tanggal_lahir, alamat, tanggal_masuk,
 *   mukim (ya/tidak), uid_kartu, nama_wali, hp_wali, hubungan_wali,
 *   nik, no_kk, agama, kewarganegaraan, anak_ke, nama_ayah, nama_ibu, jenis_tinggal,
 *   rt, rw, kelurahan, kecamatan, kabupaten, provinsi, kode_pos                       (biodata S7b)
 *   (* wajib untuk siswa baru; untuk siswa yang sudah ada, kolom kosong = tidak diubah)
 * Baris judul laporan di atas tabel (misalnya pada file ekspor Dapodik) dilewati otomatis.
 *
 * Siswa dicocokkan lewat NIS: NIS baru = siswa baru, NIS yang sudah ada = data diperbarui.
 * SEMUA baris diperiksa dulu. Kalau ada satu saja kesalahan, TIDAK ada data yang disimpan
 * (semua-atau-tidak sama sekali), dan daftar kesalahan per baris dikembalikan.
 * Tanpa $simpan = true hanya pemeriksaan (uji coba).
 */
class StudentImportService
{
    private const ALIAS = [
        'nis'           => ['nis', 'nipd', 'no_induk', 'nomor_induk', 'nomor_induk_siswa'],
        'nisn'          => ['nisn'],
        'nama'          => ['nama', 'nama_siswa', 'nama_lengkap', 'nama_santri', 'nama_peserta_didik'],
        'jk'            => ['jk', 'jenis_kelamin', 'l_p', 'gender', 'kelamin'],
        'kelas'         => ['kelas', 'nama_kelas', 'rombel', 'rombel_saat_ini'],
        'unit'          => ['unit', 'unit_sekolah', 'sekolah'],
        'tempat_lahir'  => ['tempat_lahir'],
        'tanggal_lahir' => ['tanggal_lahir', 'tgl_lahir'],
        'alamat'        => ['alamat'],
        'tanggal_masuk' => ['tanggal_masuk', 'tgl_masuk'],
        'mukim'         => ['mukim', 'asrama', 'santri_mukim', 'boarding'],
        'uid_kartu'     => ['uid_kartu', 'uid', 'kartu', 'rfid', 'uid_rfid', 'no_kartu'],
        'nama_wali'     => ['nama_wali', 'wali', 'nama_orang_tua'],
        'hp_wali'       => ['hp_wali', 'no_hp_wali', 'nomor_hp_wali', 'telepon_wali', 'wa_wali', 'no_wa_wali'],
        'hubungan_wali' => ['hubungan_wali', 'hubungan'],
        // Biodata Dapodik (S7b)
        'nik'             => ['nik', 'nik_siswa', 'nik_peserta_didik'],
        'no_kk'           => ['no_kk', 'nomor_kk', 'no_kartu_keluarga', 'nomor_kartu_keluarga'],
        'agama'           => ['agama'],
        'kewarganegaraan' => ['kewarganegaraan', 'warga_negara'],
        'anak_ke'         => ['anak_ke', 'anak_ke_berapa', 'anakke'],
        'nama_ayah'       => ['nama_ayah', 'nama_ayah_kandung', 'ayah', 'data_ayah_nama'],
        'nama_ibu'        => ['nama_ibu', 'nama_ibu_kandung', 'ibu_kandung', 'data_ibu_nama'],
        'jenis_tinggal'   => ['jenis_tinggal', 'tinggal_bersama'],
        'rt'              => ['rt'],
        'rw'              => ['rw'],
        'kelurahan'       => ['kelurahan', 'desa', 'desa_kelurahan', 'kelurahan_desa'],
        'kecamatan'       => ['kecamatan'],
        'kabupaten'       => ['kabupaten', 'kota', 'kabupaten_kota', 'kab_kota'],
        'provinsi'        => ['provinsi'],
        'kode_pos'        => ['kode_pos', 'kodepos'],
    ];

    /** Semua nama kolom yang dikenali (untuk menemukan baris judul). @return array<int, string> */
    public static function semuaAlias(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::ALIAS))));
    }

    /** Contoh isi file (untuk template). */
    public static function templateRows(): array
    {
        return [
            ['nis' => '2026001', 'nama' => 'Ahmad Fauzi', 'jk' => 'L', 'nisn' => '0123456789', 'kelas' => '7A', 'unit' => '', 'tempat_lahir' => 'Kudus', 'tanggal_lahir' => '03/05/2014', 'alamat' => 'Jl. Contoh 1', 'tanggal_masuk' => '13/07/2026', 'mukim' => 'ya', 'uid_kartu' => '04A1B2C3', 'nama_wali' => 'Budi Santoso', 'hp_wali' => '081234567890', 'hubungan_wali' => 'ayah',
                'nik' => '3319010305140001', 'no_kk' => '3319010101100005', 'agama' => 'Islam', 'kewarganegaraan' => 'WNI', 'anak_ke' => '1', 'nama_ayah' => 'Budi Santoso', 'nama_ibu' => 'Siti Maryam', 'jenis_tinggal' => 'Bersama orang tua',
                'rt' => '1', 'rw' => '3', 'kelurahan' => 'Contoh', 'kecamatan' => 'Kota', 'kabupaten' => 'Kudus', 'provinsi' => 'Jawa Tengah', 'kode_pos' => '59312'],
            ['nis' => '2026002', 'nama' => 'Siti Aisyah', 'jk' => 'P', 'nisn' => '', 'kelas' => '7B', 'unit' => '', 'tempat_lahir' => '', 'tanggal_lahir' => '2014-09-21', 'alamat' => '', 'tanggal_masuk' => '', 'mukim' => 'tidak', 'uid_kartu' => '', 'nama_wali' => 'Aminah', 'hp_wali' => '6281298765432', 'hubungan_wali' => 'ibu',
                'nik' => '', 'no_kk' => '', 'agama' => 'Islam', 'kewarganegaraan' => '', 'anak_ke' => '', 'nama_ayah' => '', 'nama_ibu' => 'Aminah', 'jenis_tinggal' => 'Asrama',
                'rt' => '', 'rw' => '', 'kelurahan' => '', 'kecamatan' => '', 'kabupaten' => '', 'provinsi' => '', 'kode_pos' => ''],
        ];
    }

    /**
     * @param array{academic_year_id?: int, unit_id?: int, tanggal?: string} $opsi
     * @return array{total: int, baru: int, sudah_ada: int, kelas_diatur: int, kartu_dipasang: int, wali_dihubungkan: int, errors: array<int, string>, disimpan: bool}
     */
    public function import(int $companyId, string $path, bool $simpan = false, array $opsi = []): array
    {
        $data = SpreadsheetReader::read($path, self::semuaAlias());

        return $this->importRows($companyId, $data['rows'], $simpan, $opsi);
    }

    public function importRows(int $companyId, array $rows, bool $simpan = false, array $opsi = []): array
    {
        return SchoolContext::run($companyId, function () use ($companyId, $rows, $simpan, $opsi) {
            $hasil = ['total' => count($rows), 'baru' => 0, 'sudah_ada' => 0, 'kelas_diatur' => 0, 'kartu_dipasang' => 0, 'wali_dihubungkan' => 0, 'errors' => [], 'disimpan' => false];

            if (!$rows) {
                $hasil['errors'][] = 'File tidak berisi data (hanya judul kolom, atau kosong).';

                return $hasil;
            }

            $kolom = $this->petaKolom(array_keys($rows[0]));
            foreach (['nis', 'nama'] as $wajib) {
                if (!isset($kolom[$wajib])) {
                    $hasil['errors'][] = "Kolom \"{$wajib}\" tidak ditemukan di baris judul.";
                }
            }
            if ($hasil['errors']) {
                return $hasil;
            }

            $tahunId = $opsi['academic_year_id'] ?? AcademicYear::where('is_active', true)->value('id');
            $units = SchoolUnit::orderBy('id')->get();
            $kelasTahun = $tahunId ? SchoolClass::where('academic_year_id', $tahunId)->get() : collect();
            $unitBawaan = isset($opsi['unit_id']) ? $units->firstWhere('id', (int) $opsi['unit_id']) : ($units->count() === 1 ? $units->first() : null);
            $tanggal = Carbon::parse($opsi['tanggal'] ?? now()->toDateString());

            $siapSimpan = [];
            $nisDipakai = [];
            $uidDipakai = [];
            $nikDipakai = [];

            foreach ($rows as $r) {
                $no = $r['_baris'] ?? '?';
                $v = fn (string $k) => isset($kolom[$k]) ? trim((string) ($r[$kolom[$k]] ?? '')) : '';
                $salah = [];

                $nis = $v('nis');
                if ($nis === '') {
                    $hasil['errors'][] = "Baris {$no}: NIS kosong.";
                    continue;
                }
                if (isset($nisDipakai[$nis])) {
                    $salah[] = "NIS {$nis} muncul dua kali (juga di baris {$nisDipakai[$nis]})";
                }
                $nisDipakai[$nis] = $no;

                $ada = Student::withTrashed()->where('nis', $nis)->first();
                if ($ada?->trashed()) {
                    $salah[] = "NIS {$nis} milik siswa yang sudah dihapus";
                }

                $nama = $v('nama');
                if (!$ada && $nama === '') {
                    $salah[] = 'nama wajib diisi untuk siswa baru';
                }

                $jk = $this->jenisKelamin($v('jk'));
                if ($v('jk') !== '' && $jk === null) {
                    $salah[] = "jk \"{$v('jk')}\" tidak dikenal (isi L atau P)";
                } elseif (!$ada && $jk === null) {
                    $salah[] = 'jk wajib diisi untuk siswa baru (L/P)';
                }

                $lahir = $this->tanggal($v('tanggal_lahir'), $salah, 'tanggal_lahir');
                $masuk = $this->tanggal($v('tanggal_masuk'), $salah, 'tanggal_masuk');

                // Unit & kelas
                $unit = null;
                if ($v('unit') !== '') {
                    $unit = $units->first(fn ($u) => strcasecmp($u->name, $v('unit')) === 0);
                    if (!$unit) {
                        $salah[] = "unit \"{$v('unit')}\" tidak ditemukan";
                    }
                }
                $kelas = null;
                if ($v('kelas') !== '') {
                    if (!$tahunId) {
                        $salah[] = 'belum ada tahun ajaran aktif untuk mencari kelas';
                    } else {
                        $cocok = $kelasTahun->filter(fn ($k) => strcasecmp(trim($k->name), $v('kelas')) === 0);
                        $unitCari = $unit ?? ($ada ? $units->firstWhere('id', $ada->school_unit_id) : null) ?? $unitBawaan;
                        if ($cocok->count() > 1 && $unitCari) {
                            $cocok = $cocok->where('school_unit_id', $unitCari->id);
                        }
                        if ($cocok->count() === 1) {
                            $kelas = $cocok->first();
                            if ($unit && (int) $kelas->school_unit_id !== (int) $unit->id) {
                                $salah[] = "kelas {$kelas->name} bukan bagian dari unit {$unit->name}";
                            }
                        } elseif ($cocok->isEmpty()) {
                            $salah[] = "kelas \"{$v('kelas')}\" tidak ada di tahun ajaran ini";
                        } else {
                            $salah[] = "kelas \"{$v('kelas')}\" ada di beberapa unit, isi kolom unit";
                        }
                    }
                }
                $unitAkhir = $kelas ? $units->firstWhere('id', $kelas->school_unit_id) : ($unit ?? ($ada ? null : $unitBawaan));
                if (!$ada && !$unitAkhir) {
                    $salah[] = 'unit tidak bisa ditentukan (isi kolom kelas atau unit)';
                }
                if ($ada && $ada->status !== 'aktif' && ($kelas || $v('uid_kartu') !== '')) {
                    $salah[] = "siswa berstatus {$ada->status}, kelas/kartu tidak bisa diatur";
                }

                // Kartu
                $uid = null;
                if ($v('uid_kartu') !== '') {
                    try {
                        $uid = RfidCard::normalizeUid($v('uid_kartu'));
                        if (isset($uidDipakai[$uid])) {
                            $salah[] = "UID {$uid} dipakai dua kali (juga di baris {$uidDipakai[$uid]})";
                        }
                        $uidDipakai[$uid] = $no;
                        $kartu = RfidCard::where('active_uid', $uid)->first();
                        if ($kartu && !($ada && $kartu->cardable_type === $ada->getMorphClass() && (int) $kartu->cardable_id === (int) $ada->id)) {
                            $salah[] = "kartu {$uid} masih aktif dipakai " . ($kartu->cardable?->name ?? 'orang lain');
                        }
                    } catch (\InvalidArgumentException) {
                        $salah[] = "UID kartu \"{$v('uid_kartu')}\" tidak valid (harus HEX, 4-32 karakter)";
                    }
                }

                // Wali
                $hp = null;
                $hubungan = strtolower($v('hubungan_wali')) ?: 'wali';
                if ($v('hp_wali') !== '') {
                    try {
                        $hp = Guardian::normalizePhone($v('hp_wali'));
                    } catch (\InvalidArgumentException) {
                        $salah[] = "nomor HP wali \"{$v('hp_wali')}\" tidak valid";
                    }
                    if (!in_array($hubungan, Guardian::RELATIONSHIPS, true)) {
                        $salah[] = "hubungan_wali \"{$hubungan}\" tidak dikenal (" . implode('/', Guardian::RELATIONSHIPS) . ')';
                    }
                }

                // Biodata Dapodik (S7b)
                $bio = [];
                foreach ([
                    'nik'             => ['nik', fn ($x) => Biodata::nik($x)],
                    'kk_number'       => ['no_kk', fn ($x) => Biodata::nomorKk($x)],
                    'religion'        => ['agama', fn ($x) => Biodata::agama($x)],
                    'citizenship'     => ['kewarganegaraan', fn ($x) => Biodata::kewarganegaraan($x)],
                    'child_order'     => ['anak_ke', fn ($x) => Biodata::anakKe($x)],
                    'father_name'     => ['nama_ayah', fn ($x) => Biodata::teks($x, 150)],
                    'mother_name'     => ['nama_ibu', fn ($x) => Biodata::teks($x, 150)],
                    'living_with'     => ['jenis_tinggal', fn ($x) => Biodata::jenisTinggal($x)],
                    'rt'              => ['rt', fn ($x) => Biodata::rtRw($x, 'RT')],
                    'rw'              => ['rw', fn ($x) => Biodata::rtRw($x, 'RW')],
                    'village'         => ['kelurahan', fn ($x) => Biodata::teks($x, 100)],
                    'district'        => ['kecamatan', fn ($x) => Biodata::teks($x, 100)],
                    'regency'         => ['kabupaten', fn ($x) => Biodata::teks($x, 100)],
                    'province'        => ['provinsi', fn ($x) => Biodata::teks($x, 100)],
                    'postal_code'     => ['kode_pos', fn ($x) => Biodata::kodePos($x)],
                ] as $kolomDb => [$kolomFile, $fn]) {
                    try {
                        $bio[$kolomDb] = $fn($v($kolomFile));
                    } catch (\InvalidArgumentException $e) {
                        $salah[] = rtrim($e->getMessage(), '.');
                    }
                }
                if (!empty($bio['nik'])) {
                    if (isset($nikDipakai[$bio['nik']])) {
                        $salah[] = "NIK {$bio['nik']} dipakai dua kali (juga di baris {$nikDipakai[$bio['nik']]})";
                    }
                    $nikDipakai[$bio['nik']] = $no;
                    $pemilikNik = Student::withTrashed()->where('nik', $bio['nik'])->first(['id', 'nis', 'name']);
                    if ($pemilikNik && (!$ada || (int) $pemilikNik->id !== (int) $ada->id)) {
                        $salah[] = "NIK {$bio['nik']} sudah dipakai siswa lain ({$pemilikNik->name}, NIS {$pemilikNik->nis})";
                    }
                }

                if ($salah) {
                    $hasil['errors'][] = "Baris {$no} (NIS {$nis}): " . implode('; ', $salah) . '.';
                    continue;
                }

                $ada ? $hasil['sudah_ada']++ : $hasil['baru']++;
                $siapSimpan[] = compact('nis', 'ada', 'nama', 'jk', 'lahir', 'masuk', 'kelas', 'unitAkhir', 'uid', 'hp', 'hubungan') + [
                    'nisn'         => $v('nisn'),
                    'tempat_lahir' => $v('tempat_lahir'),
                    'alamat'       => $v('alamat'),
                    'mukim'        => $this->yaTidak($v('mukim')),
                    'nama_wali'    => $v('nama_wali'),
                    'bio'          => $bio,
                ];
            }

            // Kuota siswa paket langganan (S8a): hitung siswa BARU terhadap sisa kuota
            if (!$hasil['errors'] && $hasil['baru'] > 0) {
                $sisa = app(SchoolQuota::class)->sisaSiswa($companyId);
                if ($sisa !== null && $hasil['baru'] > $sisa) {
                    $hasil['errors'][] = "Kuota siswa paket langganan tidak cukup: file berisi {$hasil['baru']} siswa baru, sisa kuota {$sisa}. Upgrade paket atau kurangi siswa baru.";
                }
            }

            if ($hasil['errors'] || !$simpan) {
                return $hasil;
            }

            DB::transaction(function () use ($siapSimpan, $tanggal, &$hasil) {
                $kartuSvc = app(RfidCardService::class);

                foreach ($siapSimpan as $d) {
                    $s = $d['ada'] ?? new Student();
                    $isi = array_filter([
                        'nis'         => $d['nis'],
                        'nisn'        => $d['nisn'],
                        'name'        => $d['nama'],
                        'gender'      => $d['jk'],
                        'birth_place' => $d['tempat_lahir'],
                        'birth_date'  => $d['lahir'],
                        'address'     => $d['alamat'],
                        'entered_at'  => $d['masuk'],
                        'is_boarding' => $d['mukim'],
                    ] + $d['bio'], fn ($x) => $x !== null && $x !== '');
                    if (!$s->exists) {
                        $isi['school_unit_id'] = $d['unitAkhir']->id;
                        $isi['status'] = 'aktif';
                    }
                    $s->forceFill($isi)->save();

                    if ($d['kelas'] && (int) $s->current_class_id !== (int) $d['kelas']->id) {
                        $s->assignToClass($d['kelas'], $d['ada'] && $s->current_class_id ? 'pindah_kelas' : 'masuk', $d['masuk'] ? Carbon::parse($d['masuk']) : $tanggal);
                        $hasil['kelas_diatur']++;
                    }

                    if ($d['uid'] && $s->activeCard()->value('active_uid') !== $d['uid']) {
                        $kartuSvc->assign($s, $d['uid']);
                        $hasil['kartu_dipasang']++;
                    }

                    if ($d['hp']) {
                        $wali = Guardian::where('phone', $d['hp'])->first();
                        if (!$wali) {
                            $wali = Guardian::create(['name' => $d['nama_wali'] ?: ('Wali ' . $s->name), 'phone' => $d['hp']]);
                        }
                        $terhubung = DB::table('guardian_student')->where('guardian_id', $wali->id)->where('student_id', $s->id)->exists();
                        if (!$terhubung) {
                            $wali->linkStudent($s, $d['hubungan'], !DB::table('guardian_student')->where('student_id', $s->id)->where('is_primary', true)->exists());
                            $hasil['wali_dihubungkan']++;
                        }
                    }
                }
            });

            $hasil['disimpan'] = true;

            return $hasil;
        });
    }

    /** @return array<string, string> [nama baku => nama kolom di file] */
    private function petaKolom(array $judul): array
    {
        $peta = [];
        foreach (self::ALIAS as $baku => $alias) {
            foreach ($alias as $a) {
                if (in_array($a, $judul, true)) {
                    $peta[$baku] = $a;
                    break;
                }
            }
        }

        return $peta;
    }

    private function jenisKelamin(string $v): ?string
    {
        $v = strtolower(trim($v));

        return match (true) {
            in_array($v, ['l', 'lk', 'laki', 'laki-laki', 'laki laki', 'pria', 'putra'], true)      => 'L',
            in_array($v, ['p', 'pr', 'perempuan', 'wanita', 'putri'], true)                        => 'P',
            default                                                                                => null,
        };
    }

    private function yaTidak(string $v): ?bool
    {
        $v = strtolower(trim($v));
        if ($v === '') {
            return null;
        }

        return in_array($v, ['ya', 'y', '1', 'true', 'mukim', 'iya'], true);
    }

    /** "03/05/2014", "3-5-2014", "2014-05-03", "03.05.2014", atau nomor tanggal Excel (41762). */
    private function tanggal(string $v, array &$salah, string $nama): ?string
    {
        if ($v === '') {
            return null;
        }
        if (ctype_digit($v) && (int) $v > 10000 && (int) $v < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y', 'Y/m/d'] as $format) {
            $t = \DateTime::createFromFormat('!' . $format, $v);
            $e = \DateTime::getLastErrors();
            if ($t && (!$e || ($e['warning_count'] === 0 && $e['error_count'] === 0))) {
                return $t->format('Y-m-d');
            }
        }
        $salah[] = "{$nama} \"{$v}\" tidak dikenali (pakai format 31/12/2014 atau 2014-12-31)";

        return null;
    }
}
