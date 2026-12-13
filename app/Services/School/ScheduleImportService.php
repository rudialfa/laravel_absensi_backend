<?php

namespace App\Services\School;

use App\Models\School\ClassSchedule;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Subject;
use App\Models\User;
use App\Support\School\SpreadsheetReader;
use App\Support\SchoolContext;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Impor jadwal pelajaran dari Excel (.xlsx) / .csv (tahap S7c).
 *
 * Kolom: kelas*, hari*, jam_ke (contoh "1" atau "1-2"), mulai*, selesai*, mapel* (nama atau kode),
 *        guru* (email atau nama persis), ruang, unit (hanya bila nama kelas sama di beberapa unit).
 *
 * Semua baris dicoba disimpan di dalam satu transaksi, jadi bentrok di dalam file sendiri juga ketahuan.
 * Ada satu saja kesalahan, atau tanpa $simpan = true (uji coba), transaksi DIBATALKAN.
 * Opsi:
 *   semester_id  : semester tujuan (bawaan: semester aktif)
 *   buat_mapel   : mapel yang belum ada dibuat otomatis
 *   ganti        : jadwal aktif lama milik kelas-kelas di file dinonaktifkan dulu (impor ulang satu semester)
 */
class ScheduleImportService
{
    private const ALIAS = [
        'kelas'   => ['kelas', 'rombel', 'nama_kelas'],
        'hari'    => ['hari'],
        'jam_ke'  => ['jam_ke', 'jp', 'jam_pelajaran'],
        'mulai'   => ['mulai', 'jam_mulai', 'dari'],
        'selesai' => ['selesai', 'jam_selesai', 'sampai'],
        'mapel'   => ['mapel', 'mata_pelajaran', 'pelajaran', 'nama_mapel'],
        'kode'    => ['kode_mapel', 'kode'],
        'guru'    => ['guru', 'email_guru', 'nama_guru', 'pengajar', 'guru_pengampu'],
        'ruang'   => ['ruang', 'ruangan', 'lokasi'],
        'unit'    => ['unit', 'unit_sekolah'],
    ];

    public static function semuaAlias(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::ALIAS))));
    }

    public static function templateRows(): array
    {
        return [
            ['kelas' => '7A', 'hari' => 'Senin', 'jam_ke' => '1-2', 'mulai' => '07:00', 'selesai' => '08:20', 'mapel' => 'Matematika', 'kode_mapel' => 'MTK', 'guru' => 'guru.mtk@sekolah.sch.id', 'ruang' => 'R-7A', 'unit' => ''],
            ['kelas' => '7A', 'hari' => 'Senin', 'jam_ke' => '3', 'mulai' => '08:20', 'selesai' => '09:00', 'mapel' => 'Bahasa Indonesia', 'kode_mapel' => 'BIN', 'guru' => 'Siti Rahma', 'ruang' => '', 'unit' => ''],
        ];
    }

    /**
     * @param array{semester_id?: int, buat_mapel?: bool, ganti?: bool} $opsi
     * @return array{total: int, dibuat: int, mapel_baru: int, dinonaktifkan: int, errors: array<int, string>, disimpan: bool}
     */
    public function import(int $companyId, string $path, bool $simpan = false, array $opsi = []): array
    {
        $data = SpreadsheetReader::read($path, self::semuaAlias());

        return $this->importRows($companyId, $data['rows'], $simpan, $opsi);
    }

    public function importRows(int $companyId, array $rows, bool $simpan = false, array $opsi = []): array
    {
        return SchoolContext::run($companyId, function () use ($rows, $simpan, $opsi) {
            $hasil = ['total' => count($rows), 'dibuat' => 0, 'mapel_baru' => 0, 'dinonaktifkan' => 0, 'errors' => [], 'disimpan' => false];
            if (!$rows) {
                $hasil['errors'][] = 'File tidak berisi data.';

                return $hasil;
            }
            $kolom = $this->petaKolom(array_keys($rows[0]));
            foreach (['kelas', 'hari', 'mulai', 'selesai', 'mapel', 'guru'] as $wajib) {
                if (!isset($kolom[$wajib])) {
                    $hasil['errors'][] = "Kolom \"{$wajib}\" tidak ditemukan di baris judul.";
                }
            }
            $semester = isset($opsi['semester_id']) ? Semester::find((int) $opsi['semester_id']) : Semester::where('is_active', true)->first();
            if (!$semester) {
                $hasil['errors'][] = isset($opsi['semester_id']) ? "Semester #{$opsi['semester_id']} tidak ditemukan." : 'Belum ada semester aktif. Pilih semester dengan opsi semester.';
            }
            if ($hasil['errors']) {
                return $hasil;
            }

            $units = SchoolUnit::orderBy('id')->get();
            $kelasTahun = SchoolClass::where('academic_year_id', $semester->academic_year_id)->get();
            $guruSekolah = User::query()->where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)->get(['id', 'name', 'email', 'role']);

            // Tahap 1: cocokkan kelas (dibutuhkan untuk opsi "ganti")
            $siap = [];
            foreach ($rows as $r) {
                $no = $r['_baris'] ?? '?';
                $v = fn (string $k) => isset($kolom[$k]) ? trim((string) ($r[$kolom[$k]] ?? '')) : '';
                $cocok = $kelasTahun->filter(fn ($k) => strcasecmp(trim($k->name), $v('kelas')) === 0);
                if ($cocok->count() > 1 && $v('unit') !== '') {
                    $cocok = $cocok->filter(fn ($k) => strcasecmp((string) $units->firstWhere('id', $k->school_unit_id)?->name, $v('unit')) === 0);
                }
                if ($cocok->count() !== 1) {
                    $hasil['errors'][] = "Baris {$no}: " . ($cocok->isEmpty()
                        ? "kelas \"{$v('kelas')}\" tidak ada di tahun ajaran semester ini."
                        : "kelas \"{$v('kelas')}\" ada di beberapa unit, isi kolom unit.");
                    continue;
                }
                $siap[] = ['no' => $no, 'v' => $v, 'kelas' => $cocok->first()];
            }

            DB::beginTransaction();
            try {
                if (!empty($opsi['ganti'])) {
                    $idKelas = array_values(array_unique(array_map(fn ($s) => $s['kelas']->id, $siap)));
                    ClassSchedule::where('semester_id', $semester->id)->whereIn('school_class_id', $idKelas)->where('is_active', true)->get()
                        ->each(function (ClassSchedule $j) use (&$hasil) {
                            $j->forceFill(['is_active' => false])->save();
                            $hasil['dinonaktifkan']++;
                        });
                }

                foreach ($siap as $s) {
                    ['no' => $no, 'v' => $v, 'kelas' => $kelas] = $s;
                    try {
                        $mapel = $this->mapel($kelas, $v('mapel'), $v('kode'), !empty($opsi['buat_mapel']), $hasil);
                        $guru = $this->guru($guruSekolah, $v('guru'));
                        [$jamAwal, $jamAkhir] = $this->jamKe($v('jam_ke'));
                        $j = new ClassSchedule([
                            'semester_id'     => $semester->id,
                            'school_class_id' => $kelas->id,
                            'subject_id'      => $mapel->id,
                            'teacher_user_id' => $guru->id,
                            'day_of_week'     => $v('hari'),
                            'period_start'    => $jamAwal,
                            'period_end'      => $jamAkhir,
                            'start_time'      => $v('mulai'),
                            'end_time'        => $v('selesai'),
                            'room'            => $v('ruang'),
                        ]);
                        $j->save();
                        $hasil['dibuat']++;
                    } catch (\InvalidArgumentException|\DomainException|\LogicException $e) {
                        $hasil['errors'][] = "Baris {$no} ({$v('kelas')} {$v('hari')} {$v('mulai')}): " . rtrim($e->getMessage(), '.') . '.';
                    }
                }

                if ($hasil['errors'] || !$simpan) {
                    DB::rollBack();
                } else {
                    DB::commit();
                    $hasil['disimpan'] = true;
                }
            } catch (Throwable $e) {
                DB::rollBack();
                throw $e;
            }

            return $hasil;
        });
    }

    private function mapel(SchoolClass $kelas, string $nama, string $kode, bool $buat, array &$hasil): Subject
    {
        if ($nama === '' && $kode === '') {
            throw new \InvalidArgumentException('mapel kosong');
        }
        $m = Subject::where('school_unit_id', $kelas->school_unit_id)
            ->where(fn ($q) => $q->when($nama !== '', fn ($w) => $w->orWhere('name', $nama)->orWhere('code', $nama))
                ->when($kode !== '', fn ($w) => $w->orWhere('code', $kode)))
            ->first();
        if ($m) {
            return $m;
        }
        if (!$buat) {
            throw new \InvalidArgumentException("mapel \"{$nama}\" belum ada (buat dulu, atau impor dengan opsi buat mapel)");
        }
        $hasil['mapel_baru']++;

        return Subject::create(['school_unit_id' => $kelas->school_unit_id, 'name' => $nama !== '' ? $nama : $kode, 'code' => $kode !== '' ? $kode : null]);
    }

    private function guru($guruSekolah, string $kunci): User
    {
        if ($kunci === '') {
            throw new \InvalidArgumentException('guru kosong');
        }
        $cocok = $guruSekolah->filter(fn ($u) => strcasecmp((string) $u->email, $kunci) === 0);
        if ($cocok->isEmpty()) {
            $cocok = $guruSekolah->filter(fn ($u) => strcasecmp(trim((string) $u->name), $kunci) === 0);
        }
        if ($cocok->count() > 1) {
            throw new \InvalidArgumentException("ada beberapa guru bernama \"{$kunci}\", pakai email");
        }
        if ($cocok->isEmpty()) {
            throw new \InvalidArgumentException("guru \"{$kunci}\" tidak ditemukan di sekolah ini (pakai email akun atau nama persis)");
        }

        return User::query()->find($cocok->first()->id);
    }

    /** "" -> [null, null]; "3" -> [3, 3]; "1-2" -> [1, 2] */
    private function jamKe(string $v): array
    {
        if ($v === '') {
            return [null, null];
        }
        if (!preg_match('/^(\d{1,2})(?:\s*(?:-|s\.?\/d\.?|sd|sampai)\s*(\d{1,2}))?$/i', $v, $m)) {
            throw new \InvalidArgumentException("jam ke- \"{$v}\" tidak valid (contoh 3 atau 1-2)");
        }

        return [(int) $m[1], (int) ($m[2] ?? $m[1])];
    }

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
}
