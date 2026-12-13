<?php

namespace App\Console\Commands;

use App\Models\School\AcademicYear;
use App\Models\School\ActivitySchedule;
use App\Models\School\Dormitory;
use App\Models\School\Guardian;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentClassHistory;
use App\Models\User;
use App\Services\School\DormitoryService;
use App\Services\School\PromotionService;
use App\Services\School\ReportService;
use App\Services\School\RfidCardService;
use App\Services\School\StudentImportService;
use App\Support\School\SpreadsheetReader;
use App\Support\School\SpreadsheetWriter;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S6: uji baca/tulis Excel, impor siswa, rekap & laporan, kenaikan kelas massal.
 *
 *   php artisan school:test-s6        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file uji di folder sementara dihapus.
 */
class SchoolTestS6 extends Command
{
    protected $signature = 'school:test-s6';

    protected $description = 'Tahap S6: uji Excel, impor siswa, laporan, kenaikan kelas (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL_HITUNG = [
        'companies', 'users', 'students', 'guardians', 'guardian_student', 'rfid_cards', 'academic_years', 'school_classes',
        'student_class_histories', 'student_attendances', 'staff_attendances', 'activity_attendances', 'dorm_residents', 'dorm_movements',
    ];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $fileUji = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap S6: Excel, impor siswa, laporan, kenaikan kelas ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $sebelum = $this->hitungData();

        DB::beginTransaction();
        try {
            $this->skenario();
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::rollBack();
            SchoolContext::clear();
            Carbon::setTestNow();
            foreach ($this->fileUji as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $this->cek(!array_filter($this->fileUji, 'is_file'), 'File uji sementara sudah dihapus');

        return $this->ringkasan();
    }

    // =================================================================
    // SKENARIO
    // =================================================================
    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00', self::TZ));
        $impor   = app(StudentImportService::class);
        $laporan = app(ReportService::class);
        $naik    = app(PromotionService::class);

        // ---------- 1. Baca / tulis Excel & CSV ----------
        $this->line('<comment>-- 1. Baca / tulis Excel & CSV --</comment>');
        $contoh = [
            ['NIS' => '001', 'Nama Siswa' => 'Ahmad "Al-Fatih" & <Putra>', 'Hadir' => 12, 'Persen' => 93.5],
            ['NIS' => '002', 'Nama Siswa' => 'Siti; Aisyah', 'Hadir' => 0, 'Persen' => null],
        ];
        $harap = [
            ['_baris' => 2, 'nis' => '001', 'nama_siswa' => 'Ahmad "Al-Fatih" & <Putra>', 'hadir' => '12', 'persen' => '93.5'],
            ['_baris' => 3, 'nis' => '002', 'nama_siswa' => 'Siti; Aisyah', 'hadir' => '0', 'persen' => ''],
        ];
        $x = SpreadsheetReader::read(SpreadsheetWriter::write($this->temp('uji.xlsx'), $contoh));
        $this->cek($x['header'] === ['nis', 'nama_siswa', 'hadir', 'persen'] && $x['rows'] === $harap, '1.1 File .xlsx ditulis lalu dibaca kembali dengan isi sama (tanda kutip, &, <, > aman)');
        $c = SpreadsheetReader::read(SpreadsheetWriter::write($this->temp('uji.csv'), $contoh));
        $this->cek($c['rows'] === $harap, '1.2 File .csv (UTF-8 + titik koma) ditulis lalu dibaca kembali dengan isi sama');

        file_put_contents($this->temp('koma.csv'), "No. HP Wali,Nama\r\n\r\n0812-111,\"Budi, S.Pd\"\r\n,\r\n0813-222,Ani\r\n");
        $k = SpreadsheetReader::read($this->temp('koma.csv'));
        $this->cek($k['header'] === ['no_hp_wali', 'nama'] && count($k['rows']) === 2 && $k['rows'][0]['nama'] === 'Budi, S.Pd' && $k['rows'][1]['_baris'] === 5,
            '1.3 CSV pemisah koma: judul dirapikan ("No. HP Wali" -> no_hp_wali), baris kosong dilewati, nomor baris benar', json_encode($k['rows']));
        $this->harusGagal(fn () => SpreadsheetReader::read($this->temp('lama.xls', 'x')), 'tidak didukung', '1.4 Format .xls lama ditolak dengan pesan jelas');

        // ---------- Data dasar ----------
        $a = $this->buatLembaga('UJI S6 Sekolah A');
        $b = $this->buatLembaga('UJI S6 Sekolah B');
        SchoolContext::set($a);
        $unit = SchoolUnit::create(['name' => 'SMP Uji S6', 'jenjang' => 'smp', 'timezone' => self::TZ, 'school_days' => '1,2,3,4,5']);
        $th1 = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);
        $kelas = [];
        foreach (['7A' => 7, '7B' => 7, '8A' => 8, '9A' => 9] as $nama => $tingkat) {
            $kelas[$nama] = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $th1->id, 'name' => $nama, 'grade_level' => $tingkat]);
        }
        $guru = $this->buatUser($a, 'guru', 'Guru Uji S6');
        SchoolHoliday::create(['name' => 'Libur Uji', 'start_date' => '2026-12-16', 'end_date' => '2026-12-16']);

        // ---------- 2. Impor siswa ----------
        $this->newLine();
        $this->line('<comment>-- 2. Impor siswa --</comment>');
        $judul = "NIS;Nama Lengkap;JK;Kelas;Tanggal Lahir;Mukim;UID Kartu;Nama Wali;No HP Wali;Hubungan Wali\r\n";
        $baik = "6001;Ahmad;L;7A;03/05/2014;ya;F6000001;Budi;081366660001;ayah\r\n"
            . "6002;Siti;Perempuan;7B;41762;tidak;F6000002;Aminah;081366660002;ibu\r\n"
            . "6003;Umar;laki-laki;7A;;;;Budi;0813-6666-0001;ayah\r\n"
            . "6004;Khadijah;P;8A;2013-01-09;;f6:00:00:04;;;\r\n";
        $buruk = "6005;;X;7Z;31/02/2014;;ZZ;;123;paman\r\n"
            . "6001;Ahmad Lagi;L;7A;;;;;;\r\n";

        $jumlahSiswa = fn () => Student::count();
        $awal = $jumlahSiswa();
        file_put_contents($this->temp('siswa_salah.csv'), "\xEF\xBB\xBF" . $judul . $baik . $buruk);
        $h = $impor->import($a, $this->temp('siswa_salah.csv'), true, ['tanggal' => '2026-07-13']);
        $semua = implode(' | ', $h['errors']);
        $this->cek(count($h['errors']) === 2 && str_contains($semua, 'Baris 6 (NIS 6005)') && str_contains($semua, 'kelas "7Z"') && str_contains($semua, 'UID kartu')
            && str_contains($semua, 'nomor HP wali') && str_contains($semua, 'tanggal_lahir') && str_contains($semua, 'Baris 7 (NIS 6001)') && str_contains($semua, 'dua kali'),
            '2.1 Semua kesalahan dilaporkan per baris (nama, jk, kelas, tanggal, UID, HP, NIS ganda)', $semua);
        $this->cek(!$h['disimpan'] && $jumlahSiswa() === $awal, '2.2 Ada kesalahan -> TIDAK ada satu pun siswa yang disimpan walau diminta simpan');

        file_put_contents($this->temp('siswa.csv'), $judul . $baik);
        $h = $impor->import($a, $this->temp('siswa.csv'), false, ['tanggal' => '2026-07-13']);
        $this->cek(!$h['errors'] && $h['baru'] === 4 && !$h['disimpan'] && $jumlahSiswa() === $awal, '2.3 Uji coba (tanpa simpan): 4 siswa baru terdeteksi, database tidak berubah', json_encode($h));

        $h = $impor->import($a, $this->temp('siswa.csv'), true, ['tanggal' => '2026-07-13']);
        $ahmad = Student::where('nis', '6001')->first();
        $siti = Student::where('nis', '6002')->first();
        $umar = Student::where('nis', '6003')->first();
        $khadijah = Student::where('nis', '6004')->first();
        $this->cek($h['disimpan'] && $h['baru'] === 4 && $h['kelas_diatur'] === 4 && $h['kartu_dipasang'] === 3 && $h['wali_dihubungkan'] === 3
            && (int) $ahmad->current_class_id === $kelas['7A']->id && $ahmad->is_boarding === true && $siti->gender === 'P'
            && $ahmad->birth_date?->toDateString() === '2014-05-03' && $siti->birth_date?->toDateString() === '2014-05-03'
            && $khadijah->activeCard()->value('active_uid') === 'F6000004',
            '2.4 Simpan: 4 siswa, kelas, kartu (UID dirapikan), tanggal Excel 41762 = 2014-05-03, mukim', json_encode($h));
        $budi = Guardian::where('phone', '6281366660001')->get();
        $this->cek($budi->count() === 1 && $budi->first()->students()->count() === 2 && (bool) DB::table('guardian_student')->where('student_id', $ahmad->id)->value('is_primary'),
            '2.5 Kakak-adik dengan nomor HP wali yang sama memakai SATU data wali');
        $h = $impor->import($a, $this->temp('siswa.csv'), true, ['tanggal' => '2026-07-13']);
        $this->cek($h['baru'] === 0 && $h['sudah_ada'] === 4 && $h['kelas_diatur'] === 0 && $h['kartu_dipasang'] === 0 && $h['wali_dihubungkan'] === 0 && $jumlahSiswa() === $awal + 4,
            '2.6 Impor file yang sama lagi tidak membuat data ganda', json_encode($h));

        file_put_contents($this->temp('pindah.csv'), "nis;nama;kelas\r\n6003;Umar bin Khattab;7B\r\n");
        $h = $impor->import($a, $this->temp('pindah.csv'), true, ['tanggal' => '2026-12-17']);
        $umar->refresh();
        $this->cek($h['kelas_diatur'] === 1 && $umar->name === 'Umar bin Khattab' && (int) $umar->current_class_id === $kelas['7B']->id
            && StudentClassHistory::where('student_id', $umar->id)->where('school_class_id', $kelas['7B']->id)->value('reason') === 'pindah_kelas',
            '2.7 Siswa lama diperbarui: nama & pindah kelas (riwayat pindah_kelas), kolom kosong tidak mengubah apa-apa');
        file_put_contents($this->temp('bentrok.csv'), "nis;nama;uid_kartu\r\n6003;Umar;F6000001\r\n");
        $h = $impor->import($a, $this->temp('bentrok.csv'), true);
        $this->cek(isset($h['errors'][0]) && str_contains($h['errors'][0], 'masih aktif dipakai Ahmad'), '2.8 Kartu yang masih dipakai siswa lain ditolak', $h['errors'][0] ?? '');

        SpreadsheetWriter::write($this->temp('siswa_baru.xlsx'), [['NIS' => '6005', 'Nama' => 'Zaid', 'Jenis Kelamin' => 'L', 'Kelas' => '8A', 'Tanggal Masuk' => '17/12/2026']]);
        $h = $impor->import($a, $this->temp('siswa_baru.xlsx'), true);
        $zaid = Student::where('nis', '6005')->first();
        $this->cek($h['baru'] === 1 && $zaid && $zaid->entered_at?->toDateString() === '2026-12-17' && (int) $zaid->current_class_id === $kelas['8A']->id,
            '2.9 Impor dari file .xlsx berjalan (tanggal masuk 17/12/2026 dipakai sebagai awal di kelas)', json_encode($h));
        file_put_contents($this->temp('tanpa_nis.csv'), "nama;jk\r\nX;L\r\n");
        $h = $impor->import($a, $this->temp('tanpa_nis.csv'), true);
        $this->cek(($h['errors'][0] ?? '') === 'Kolom "nis" tidak ditemukan di baris judul.', '2.10 File tanpa kolom NIS ditolak', $h['errors'][0] ?? '');

        // ---------- 3. Rekap & laporan ----------
        $this->newLine();
        $this->line('<comment>-- 3. Rekap & laporan --</comment>');
        $this->absen($ahmad, $kelas['7A'], '2026-12-14', 'hadir');
        $this->absen($ahmad, $kelas['7A'], '2026-12-15', 'terlambat', 20);
        $this->absen($ahmad, $kelas['7A'], '2026-12-17', 'izin');
        foreach (['2026-12-14', '2026-12-15', '2026-12-17', '2026-12-18'] as $d) {
            $this->absen($siti, $kelas['7B'], $d, 'hadir');
        }
        $this->absen($umar, $kelas['7A'], '2026-12-14', 'hadir');
        $this->absen($umar, $kelas['7A'], '2026-12-15', 'alpa');
        $this->absen($umar, $kelas['7B'], '2026-12-17', 'hadir');
        $this->absen($umar, $kelas['7B'], '2026-12-18', 'sakit');

        $this->cek($laporan->hariSekolah($unit, '2026-12-14', '2026-12-20') === ['2026-12-14', '2026-12-15', '2026-12-17', '2026-12-18'],
            '3.1 Hari sekolah 14-20 Des = 4 hari (Sabtu, Minggu, dan libur Rabu dikeluarkan)');

        $rekap = collect($laporan->studentRecap($a, '2026-12-14', '2026-12-20'))->keyBy('nis');
        $ra = $rekap['6001'] ?? [];
        $this->cek(($ra['hari_sekolah'] ?? 0) === 4 && $ra['hadir'] === 1 && $ra['terlambat'] === 1 && $ra['menit_terlambat'] === 20 && $ra['izin'] === 1 && $ra['belum_tercatat'] === 1 && $ra['persen_hadir'] === 50.0,
            '3.2 Rekap Ahmad: hadir 1, terlambat 1 (20 menit), izin 1, belum tercatat 1, kehadiran 50%', json_encode($ra));
        $this->cek(($rekap['6002']['persen_hadir'] ?? 0) === 100.0 && ($rekap['6005']['hari_sekolah'] ?? 0) === 2 && $rekap->count() === 5,
            '3.3 Siti 100%; Zaid (masuk 17 Des) hanya dihitung 2 hari sekolah', json_encode($rekap['6005'] ?? []));

        $r7a = collect($laporan->studentRecap($a, '2026-12-14', '2026-12-20', $kelas['7A']->id))->keyBy('nis');
        $this->cek(($r7a['6003']['hari_sekolah'] ?? 0) === 2 && $r7a['6003']['alpa'] === 1 && $r7a['6003']['kelas'] === '7A' && ($r7a['6001']['hari_sekolah'] ?? 0) === 4,
            '3.4 Rekap kelas 7A: Umar dihitung 2 hari (sebelum pindah ke 7B), Ahmad 4 hari', json_encode($r7a['6003'] ?? []));

        $rk = collect($laporan->classRecap($a, '2026-12-14', '2026-12-20'))->keyBy('kelas');
        $this->cek(($rk['7A']['hari_efektif'] ?? 0) === 6 && $rk['7A']['persen_hadir'] === 50.0 && $rk['7A']['alpa'] === 1
            && ($rk['7B']['hari_efektif'] ?? 0) === 6 && $rk['7B']['persen_hadir'] === 83.3 && $rk['7B']['jumlah_siswa'] === 2
            && ($rk['8A']['persen_hadir'] ?? -1) === 0.0 && $rk['9A']['persen_hadir'] === null,
            '3.5 Rekap per kelas: 7A 50%, 7B 83,3%, 8A 0%, 9A kosong', json_encode([$rk['7A'] ?? null, $rk['7B'] ?? null]));

        $hari = collect($laporan->dailyReport($a, '2026-12-18'))->keyBy('nis');
        $libur = collect($laporan->dailyReport($a, '2026-12-16'))->keyBy('nis');
        $this->cek(($hari['6001']['status'] ?? '') === 'belum_tercatat' && $hari['6002']['status'] === 'hadir' && $hari['6002']['jam_masuk'] === '06:50'
            && $hari['6003']['status'] === 'sakit' && $hari['6003']['kelas'] === '7B' && ($libur['6001']['status'] ?? '') === 'libur',
            '3.6 Laporan harian: hadir (jam 06:50), sakit, belum tercatat; tanggal libur -> libur', json_encode($hari['6002'] ?? []));

        foreach ([['2026-12-14', 'hadir', 0], ['2026-12-15', 'dinas', 0], ['2026-12-17', 'terlambat', 5]] as [$d, $st, $m]) {
            DB::table('staff_attendances')->insert(['company_id' => $a, 'school_unit_id' => $unit->id, 'user_id' => $guru->id, 'date' => $d, 'status' => $st, 'late_minutes' => $m, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
        $rp = collect($laporan->staffRecap($a, '2026-12-14', '2026-12-20'))->firstWhere('nama', 'Guru Uji S6');
        $this->cek($rp && $rp['hadir'] === 1 && $rp['dinas'] === 1 && $rp['terlambat'] === 1 && $rp['menit_terlambat'] === 5 && $rp['total_tercatat'] === 3, '3.7 Rekap pegawai: hadir, dinas, terlambat 5 menit', json_encode($rp));

        $pramuka = SchoolActivity::create(['name' => 'Pramuka S6', 'category' => 'ekskul']);
        $jadwal = ActivitySchedule::create(['school_activity_id' => $pramuka->id, 'day_of_week' => 5, 'start_time' => '14:00', 'end_time' => '16:00']);
        foreach ([['2026-12-04', 'hadir'], ['2026-12-11', 'hadir'], ['2026-12-18', 'alpa']] as [$d, $st]) {
            DB::table('activity_attendances')->insert(['company_id' => $a, 'school_activity_id' => $pramuka->id, 'activity_schedule_id' => $jadwal->id, 'student_id' => $ahmad->id, 'date' => $d, 'status' => $st, 'late_minutes' => 0, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        }
        $rkg = $laporan->activityRecap($a, '2026-12-01', '2026-12-31');
        $this->cek(count($rkg) === 1 && $rkg[0]['kegiatan'] === 'Pramuka S6' && $rkg[0]['hadir'] === 2 && $rkg[0]['alpa'] === 1 && $rkg[0]['persen_hadir'] === 66.7,
            '3.8 Rekap kegiatan: Pramuka 2 hadir, 1 alpa = 66,7%', json_encode($rkg));

        $putra = Dormitory::create(['name' => 'Asrama Putra S6', 'gender' => 'L']);
        app(DormitoryService::class)->assign($ahmad, $putra);
        foreach ([['2026-12-16 10:00', 'keluar', 'tanpa_izin', 0], ['2026-12-16 21:30', 'masuk', 'terlambat', 30]] as [$t, $arah, $flag, $m]) {
            DB::table('dorm_movements')->insert(['company_id' => $a, 'student_id' => $ahmad->id, 'dormitory_id' => $putra->id, 'direction' => $arah,
                'moved_at' => Carbon::parse($t, self::TZ)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'), 'is_offline' => false, 'source' => 'manual',
                'flag' => $flag, 'late_minutes' => $m, 'created_at' => now(), 'updated_at' => now()]);
        }
        $ras = $laporan->dormRecap($a, '2026-12-14', '2026-12-20');
        $this->cek(count($ras) === 1 && $ras[0]['nama'] === 'Ahmad' && $ras[0]['keluar_tanpa_izin'] === 1 && $ras[0]['kembali_terlambat'] === 1 && $ras[0]['menit_terlambat'] === 30 && $ras[0]['posisi_sekarang'] === 'di dalam',
            '3.9 Rekap asrama: keluar tanpa izin 1, kembali terlambat 1 (30 menit), posisi di dalam', json_encode($ras));

        $ekspor = SpreadsheetReader::read(SpreadsheetWriter::write($this->temp('rekap.xlsx'), $this->tanpaInternal($laporan->studentRecap($a, '2026-12-14', '2026-12-20'))));
        $this->cek(count($ekspor['rows']) === 5 && !in_array('_id', $ekspor['header'], true) && in_array('persen_hadir', $ekspor['header'], true), '3.10 Rekap diekspor ke .xlsx tanpa kolom internal');
        $this->harusGagal(fn () => $laporan->studentRecap($a, '2026-12-20', '2026-12-14'), 'Tanggal akhir', '3.11 Rentang terbalik ditolak');
        $this->harusGagal(fn () => $laporan->studentRecap($a, '2025-01-01', '2026-12-31'), 'paling panjang', '3.12 Rentang lebih dari 366 hari ditolak');

        // ---------- 4. Kenaikan kelas ----------
        $this->newLine();
        $this->line('<comment>-- 4. Kenaikan kelas massal --</comment>');
        $ali = $this->siswa($unit, $kelas['7A'], '6010', 'Ali', 'L');
        $hamzah = $this->siswa($unit, $kelas['9A'], '6011', 'Hamzah', 'L');
        app(RfidCardService::class)->assign($hamzah, 'F6000011');
        app(DormitoryService::class)->assign($hamzah, $putra);

        $th2 = AcademicYear::create(['name' => '2027/2028', 'start_date' => '2027-07-12', 'end_date' => '2028-06-30', 'is_active' => false]);
        $baru = [];
        foreach (['7A' => 7, '8A' => 8, '8B' => 8, '9A' => 9] as $nama => $tingkat) {
            $baru[$nama] = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $th2->id, 'name' => $nama, 'grade_level' => $tingkat]);
        }

        $p = $naik->plan($a, $th1->id, $th2->id);
        $aksi = collect($p['moves'])->keyBy('nis');
        $this->cek(!$p['errors'] && $p['summary']['total'] === 7 && ($p['summary']['naik'] ?? 0) === 6 && ($p['summary']['lulus'] ?? 0) === 1
            && $aksi['6001']['kelas_tujuan'] === '8A' && $aksi['6002']['kelas_tujuan'] === '8B' && $aksi['6004']['kelas_tujuan'] === '9A' && $aksi['6011']['aksi'] === 'lulus',
            '4.1 Rencana otomatis: 7A->8A, 7B->8B, 8A->9A, 9A (tingkat tertinggi) -> lulus', json_encode($p['summary']) . ' ' . implode(' | ', $p['errors']));
        $p = $naik->plan($a, $th1->id, $th2->id, [], [$ali->id => 'tinggal', $umar->id => 'keluar']);
        $aksi = collect($p['moves'])->keyBy('nis');
        $this->cek(!$p['errors'] && $aksi['6010']['aksi'] === 'tinggal' && $aksi['6010']['kelas_tujuan'] === '7A' && $aksi['6003']['aksi'] === 'keluar',
            '4.2 Pengecualian per siswa: Ali tinggal kelas (ke 7A tahun baru), Umar keluar');

        $kelas7c = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $th1->id, 'name' => '7C', 'grade_level' => 7]);
        $hasan = $this->siswa($unit, $kelas7c, '6012', 'Hasan', 'L');
        $p = $naik->plan($a, $th1->id, $th2->id);
        $this->cek(count($p['errors']) === 1 && str_contains($p['errors'][0], 'Kelas 7C') && $aksi->isNotEmpty(), '4.3 Kelas 7C tanpa pasangan (tahun baru hanya 8A & 8B) -> kesalahan jelas', $p['errors'][0] ?? '');
        $this->harusGagal(fn () => $naik->execute($a, $p, '2027-07-12'), 'masih punya', '4.4 Rencana yang masih salah tidak bisa dijalankan');

        [$petaKelas, $perSiswa, $salahPeta] = $naik->parseMap($a, $th1->id, $th2->id, [
            ['_baris' => 2, 'kelas_asal' => '7C', 'kelas_tujuan' => '8B', 'nis' => ''],
            ['_baris' => 3, 'kelas_asal' => '', 'kelas_tujuan' => 'Tinggal', 'nis' => '6010'],
            ['_baris' => 4, 'kelas_asal' => '', 'kelas_tujuan' => 'keluar', 'nis' => '6003'],
            ['_baris' => 5, 'kelas_asal' => '7Z', 'kelas_tujuan' => '8A', 'nis' => ''],
        ]);
        $this->cek(($petaKelas[$kelas7c->id] ?? null) === $baru['8B']->id && ($perSiswa[$ali->id] ?? '') === 'tinggal' && ($perSiswa[$umar->id] ?? '') === 'keluar'
            && count($salahPeta) === 1 && str_contains($salahPeta[0], 'Baris 5'),
            '4.5 File peta dibaca: 7C -> 8B, Ali tinggal, Umar keluar; baris salah dilaporkan', implode(' | ', $salahPeta));

        $baru['8B']->forceFill(['capacity' => 1])->save();
        $p = $naik->plan($a, $th1->id, $th2->id, $petaKelas, $perSiswa);
        $this->cek(count($p['errors']) === 1 && str_contains($p['errors'][0], 'melebihi kapasitas'), '4.6 Kapasitas kelas tujuan diperiksa', $p['errors'][0] ?? '');
        $baru['8B']->forceFill(['capacity' => null])->save();

        $p = $naik->plan($a, $th1->id, $th2->id, $petaKelas, $perSiswa);
        $hasil = $naik->execute($a, $p, '2027-07-12', true);
        $this->cek($hasil === ['naik' => 5, 'tinggal' => 1, 'lulus' => 1, 'keluar' => 1, 'dilewati' => 0], '4.7 Dijalankan: naik 5, tinggal 1, lulus 1, keluar 1', json_encode($hasil));

        $ahmad->refresh();
        $riwayatLama = StudentClassHistory::where('student_id', $ahmad->id)->where('school_class_id', $kelas['7A']->id)->first();
        $riwayatBaru = StudentClassHistory::where('student_id', $ahmad->id)->where('school_class_id', $baru['8A']->id)->first();
        $this->cek((int) $ahmad->current_class_id === $baru['8A']->id && $riwayatLama?->ended_at?->toDateString() === '2027-07-12'
            && $riwayatBaru?->reason === 'naik' && $riwayatBaru->started_at?->toDateString() === '2027-07-12' && (int) Student::find($hasan->id)->current_class_id === $baru['8B']->id,
            '4.8 Riwayat kelas: 7A ditutup 12-07-2027, 8A dimulai (alasan naik); Hasan masuk 8B sesuai peta');
        $hamzah->refresh();
        $this->cek($hamzah->status === 'lulus' && $hamzah->activeCard()->doesntExist() && app(DormitoryService::class)->current($hamzah) === null && $hamzah->is_boarding === false,
            '4.9 Hamzah lulus: kartu nonaktif, keluar dari asrama');
        $this->cek((int) $ali->fresh()->current_class_id === $baru['7A']->id && StudentClassHistory::where('student_id', $ali->id)->where('school_class_id', $baru['7A']->id)->value('reason') === 'tinggal'
            && $umar->fresh()->status === 'keluar', '4.10 Ali tinggal kelas di 7A tahun baru; Umar berstatus keluar');
        $this->cek($th2->fresh()->is_active === true && $th1->fresh()->is_active === false, '4.11 Tahun ajaran 2027/2028 jadi aktif');
        $this->cek($naik->plan($a, $th1->id, $th2->id)['summary']['total'] === 0, '4.12 Rencana ulang tahun yang sama -> tidak ada siswa yang dipindah lagi');
        $this->harusGagal(fn () => $naik->plan($a, $th2->id, $th2->id), 'tidak boleh sama', '4.13 Tahun asal = tujuan ditolak');

        // ---------- 5. Pemisahan sekolah ----------
        $this->newLine();
        $this->line('<comment>-- 5. Pemisahan sekolah --</comment>');
        SchoolContext::run($b, function () {
            $u = SchoolUnit::create(['name' => 'SMP B', 'jenjang' => 'smp', 'timezone' => self::TZ]);
            $t = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);
            SchoolClass::create(['school_unit_id' => $u->id, 'academic_year_id' => $t->id, 'name' => '7A', 'grade_level' => 7]);
        });
        $h = $impor->importRows($b, [['_baris' => 2, 'nis' => '6001', 'nama' => 'Ahmad Sekolah B', 'jk' => 'L', 'kelas' => '7A', 'uid_kartu' => 'F6000001']], true, ['tanggal' => '2026-07-13']);
        $this->cek($h['baru'] === 1 && $h['kartu_dipasang'] === 1 && $ahmad->fresh()->name === 'Ahmad', '5.1 NIS & UID yang sama boleh dipakai sekolah lain, data sekolah A tidak tersentuh', json_encode($h['errors']));
        $rb = $laporan->studentRecap($b, '2026-12-14', '2026-12-20');
        $this->cek(count($rb) === 1 && $rb[0]['nama'] === 'Ahmad Sekolah B', '5.2 Laporan sekolah B hanya berisi siswanya sendiri');
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function absen(Student $s, SchoolClass $k, string $tgl, string $status, int $telat = 0): void
    {
        DB::table('student_attendances')->insert([
            'company_id'      => $s->company_id,
            'school_unit_id'  => $k->school_unit_id,
            'student_id'      => $s->id,
            'school_class_id' => $k->id,
            'date'            => $tgl,
            'status'          => $status,
            'late_minutes'    => $telat,
            'check_in_at'     => in_array($status, ['hadir', 'terlambat'], true) ? Carbon::parse("{$tgl} 06:50", self::TZ)->addMinutes($telat)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null,
            'source'          => 'manual',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    private function siswa(SchoolUnit $u, SchoolClass $k, string $nis, string $nama, string $jk): Student
    {
        $s = Student::create(['school_unit_id' => $u->id, 'nis' => $nis, 'name' => $nama, 'gender' => $jk]);
        $s->assignToClass($k, 'masuk', Carbon::parse('2026-07-13'));

        return $s->fresh();
    }

    private function tanpaInternal(array $rows): array
    {
        return array_map(fn ($r) => array_filter($r, fn ($k) => !str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY), $rows);
    }

    private function temp(string $nama, ?string $isi = null): string
    {
        $path = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'uji_s6_' . getmypid() . '_' . $nama;
        if (!in_array($path, $this->fileUji, true)) {
            $this->fileUji[] = $path;
        }
        if ($isi !== null) {
            file_put_contents($path, $isi);
        }

        return $path;
    }

    private function hitungData(): array
    {
        $hasil = [];
        foreach (self::TABEL_HITUNG as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s6-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S6',
            'latitude'   => '-7.0',
            'longitude'  => '110.0',
            'radius_km'  => '0.1',
            'time_in'    => '07:00',
            'time_out'   => '15:00',
            'timezone'   => self::TZ,
            'type'       => 'school',
            'is_active'  => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatUser(int $companyId, string $role, string $nama): User
    {
        $user = new User();
        $user->forceFill([
            'name'       => $nama,
            'email'      => 'uji-s6-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s6',
        ])->save();

        return $user->fresh();
    }

    private function harusGagal(callable $aksi, string $pesanHarusMemuat, string $nama): void
    {
        try {
            $aksi();
            $this->cek(false, $nama, 'TIDAK ditolak, padahal seharusnya ditolak');
        } catch (Throwable $e) {
            $cocok = stripos($e->getMessage(), $pesanHarusMemuat) !== false;
            $this->cek($cocok, $nama, 'ditolak dengan alasan lain: ' . mb_substr($e->getMessage(), 0, 160));
        }
    }

    private function cek(bool $ok, string $nama, string $detail = ''): void
    {
        if ($ok) {
            $this->lulus++;
            $this->line("  <info>LULUS</info>  {$nama}");
        } else {
            $this->gagal++;
            $this->line("  <error>GAGAL</error>  {$nama}" . ($detail !== '' ? "  ({$detail})" : ''));
        }
    }

    private function ringkasan(): int
    {
        $this->newLine();
        $this->line("Lulus: {$this->lulus}");
        $this->{$this->gagal ? 'error' : 'info'}("Gagal: {$this->gagal}");

        return $this->gagal ? self::FAILURE : self::SUCCESS;
    }
}
