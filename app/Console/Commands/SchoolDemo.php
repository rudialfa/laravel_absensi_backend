<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\ActivitySchedule;
use App\Models\School\ClassSchedule;
use App\Models\School\Dormitory;
use App\Models\School\DormRoom;
use App\Models\School\Guardian;
use App\Models\School\PointThreshold;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolHourRule;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StaffAttendance;
use App\Models\School\Subject;
use App\Models\School\ViolationType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\ActivityService;
use App\Services\School\AnnouncementService;
use App\Services\School\AttendanceService;
use App\Services\School\BoardingService;
use App\Services\School\DeviceService;
use App\Services\School\DormitoryService;
use App\Services\School\GuardianActivationService;
use App\Services\School\LeaveRequestService;
use App\Services\School\PointService;
use App\Services\School\RfidCardService;
use App\Services\School\SchoolTenantService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Data contoh untuk uji coba aplikasi HP & web di LOKAL (lewat ngrok). TIDAK BOLEH dijalankan di server produksi.
 *
 *   php artisan school:demo                  buat sekolah demo + perusahaan demo (sekali; kalau sudah ada, tampilkan akunnya)
 *   php artisan school:demo --ulang          arsipkan data demo lama (dinonaktifkan & diganti nama), lalu buat baru
 *   php artisan school:demo --tanpa-perusahaan
 *   php artisan db:seed --class=DemoSekolahSeeder   (sama dengan school:demo)
 *
 * Semua akun memakai password yang sama (PASSWORD di bawah). Wali murid login dengan nomor HP.
 */
class SchoolDemo extends Command
{
    protected $signature = 'school:demo
        {--ulang : Arsipkan data demo lama lalu buat baru}
        {--tanpa-perusahaan : Jangan buat perusahaan demo (kartu nama & QR)}';

    protected $description = 'Data contoh sekolah (admin, kepsek, guru, staf, musyrif, wali, siswa) & perusahaan demo untuk uji coba lokal';

    public const PASSWORD = 'demo12345';
    private const EMAIL_SEKOLAH = 'demo-sekolah@absenpintar.test';
    private const EMAIL_PERUSAHAAN = 'demo-perusahaan@absenpintar.test';
    private const DOMAIN_SEKOLAH = 'demo-sekolah.test';
    private const DOMAIN_PERUSAHAAN = 'demo-perusahaan.test';
    private const HP_WALI = ['081299900001', '081299900002', '081299900003'];

    private array $akun = [];
    private array $catatan = [];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('DITOLAK: APP_ENV=production. Data demo hanya untuk lokal / server uji, bukan server pelanggan.');

            return self::FAILURE;
        }

        $lama = Company::where('email', self::EMAIL_SEKOLAH)->first();
        if ($lama && !$this->option('ulang')) {
            $this->warn("Sekolah demo sudah ada (ID {$lama->id}). Tidak ada yang diubah. Pakai --ulang untuk membuat ulang.");
            $this->tampilAkunTersimpan();

            return self::SUCCESS;
        }
        if ($this->option('ulang')) {
            $this->arsipkan();
        }

        try {
            $this->buatSekolah();
            if (!$this->option('tanpa-perusahaan')) {
                $this->buatPerusahaan();
            }
        } catch (Throwable $e) {
            $this->error('GAGAL: ' . $e->getMessage());
            $this->line($e->getFile() . ':' . $e->getLine());
            $this->line('Data yang sudah terbuat bisa dibersihkan dengan: php artisan school:demo --ulang');

            return self::FAILURE;
        }

        // Antrean notifikasi push untuk akun demo (tidak punya HP) dibuang, supaya tidak menggantung
        // dan tidak mengganggu test school:test-s4c / s4d yang memeriksa seluruh antrean.
        DB::table('school_push_outbox')->whereIn('company_id', Company::where('email', 'like', '%' . self::EMAIL_SEKOLAH)->pluck('id'))->delete();

        $this->ringkasan();

        return self::SUCCESS;
    }

    // ================================================================
    // SEKOLAH
    // ================================================================

    private function buatSekolah(): void
    {
        $this->line('<comment>-- Sekolah demo --</comment>');
        $tz = 'Asia/Jakarta';
        $kini = Carbon::now($tz);
        $hariIni = $kini->toDateString();

        // Paket & langganan aktif 1 tahun (kuota 500 siswa)
        $paket = SubscriptionPlan::where('slug', 'demo-sekolah')->first();
        if (!$paket) {
            $paket = new SubscriptionPlan();
            $paket->forceFill([
                'name' => 'Demo Sekolah', 'slug' => 'demo-sekolah', 'description' => 'Paket untuk data demo (lokal)',
                'duration_days' => 365, 'price' => 0, 'is_free' => false, 'company_type' => 'school',
                'is_popular' => false, 'is_active' => false, 'sort_order' => 250,
            ]);
            if (Schema::hasColumn('subscription_plans', 'max_students')) {
                $paket->max_students = 500;
            }
            $paket->save();
        }

        $sekolah = new Company();
        $sekolah->forceFill([
            'name' => 'SMP Demo Absen Pintar', 'email' => self::EMAIL_SEKOLAH, 'address' => 'Jl. Pendidikan No. 1, Semarang',
            'latitude' => '-6.9932', 'longitude' => '110.4203', 'radius_km' => '0.2', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => $tz, 'type' => 'school', 'is_boarding' => true, 'is_active' => true,
        ])->save();
        $sekolah = $sekolah->fresh();
        $this->langganan($sekolah->id, $paket->id);

        app(SchoolTenantService::class)->siapkan($sekolah, 'smp');
        $unit = SchoolUnit::forSchool($sekolah->id)->firstOrFail();
        DB::table('school_units')->where('id', $unit->id)->update([
            'name' => 'SMP Demo Absen Pintar', 'jenjang' => 'smp', 'timezone' => $tz, 'is_boarding' => true, 'school_days' => '1,2,3,4,5',
        ]);
        $unitId = (int) $unit->id;

        // Pegawai
        $admin = $this->pegawai($sekolah->id, $unitId, 'admin', 'Siti Rahma (Admin TU)', 'admin', 'Kepala TU');
        $kepsek = $this->pegawai($sekolah->id, $unitId, 'kepsek', 'Drs. Bambang Hartono', 'kepsek', 'Kepala Sekolah');
        $guru1 = $this->pegawai($sekolah->id, $unitId, 'guru', 'Ahmad Fauzi, S.Pd.', 'guru1', 'Guru Matematika, wali kelas 7A');
        $guru2 = $this->pegawai($sekolah->id, $unitId, 'guru', 'Dewi Lestari, S.Pd.', 'guru2', 'Guru IPA & B. Inggris, wali kelas 7B');
        $guru3 = $this->pegawai($sekolah->id, $unitId, 'guru', 'Rudi Santoso, S.Pd.', 'guru3', 'Guru PJOK & PAI, pembina Pramuka');
        $staf = $this->pegawai($sekolah->id, $unitId, 'staf', 'Yanto (Staf Tata Usaha)', 'staf', 'Staf TU');
        $musyrif = $this->pegawai($sekolah->id, $unitId, 'musyrif', 'Ustadz Hasan', 'musyrif', 'Musyrif asrama putra');

        $data = SchoolContext::run($sekolah->id, function () use ($unitId, $kini, $guru1, $guru2, $guru3, $musyrif, $admin) {
            // Tahun ajaran & semester (Ganjil Jul-Des, Genap Jan-Jun) mengikuti tanggal hari ini
            $mulaiTahun = $kini->month >= 7 ? $kini->year : $kini->year - 1;
            $tahun = new AcademicYear();
            $tahun->forceFill(['name' => "{$mulaiTahun}/" . ($mulaiTahun + 1), 'start_date' => "{$mulaiTahun}-07-13",
                'end_date' => ($mulaiTahun + 1) . '-06-30', 'is_active' => false])->save();
            $tahun->activate();
            $ganjil = new Semester();
            $ganjil->forceFill(['academic_year_id' => $tahun->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => "{$mulaiTahun}-07-13",
                'end_date' => "{$mulaiTahun}-12-31", 'is_active' => false])->save();
            $genap = new Semester();
            $genap->forceFill(['academic_year_id' => $tahun->id, 'number' => 2, 'name' => 'Genap', 'start_date' => ($mulaiTahun + 1) . '-01-01',
                'end_date' => ($mulaiTahun + 1) . '-06-30', 'is_active' => false])->save();
            $semAktif = $kini->month >= 7 ? $ganjil : $genap;
            $semAktif->activate();

            // Kelas
            $kelas = [];
            foreach ([['7A', 7, $guru1->id], ['7B', 7, $guru2->id], ['8A', 8, null]] as [$nama, $tingkat, $wali]) {
                $k = new SchoolClass();
                $k->forceFill(['school_unit_id' => $unitId, 'academic_year_id' => $tahun->id, 'name' => $nama, 'grade_level' => $tingkat,
                    'capacity' => 32, 'is_active' => true, 'homeroom_user_id' => $wali])->save();
                $kelas[$nama] = $k;
            }

            // Siswa
            $daftar = [
                '7A' => [['Muhammad Rizky Pratama', 'L'], ['Aisyah Putri Ramadhani', 'P'], ['Fajar Nugroho', 'L'], ['Nabila Azzahra', 'P'], ['Dimas Saputra', 'L'], ['Salsabila Khairunnisa', 'P']],
                '7B' => [['Rafi Akbar Maulana', 'L'], ['Zahra Aulia', 'P'], ['Bagas Prakoso', 'L'], ['Keisha Amanda', 'P'], ['Galih Wicaksono', 'L']],
                '8A' => [['Farhan Hidayat', 'L'], ['Intan Permatasari', 'P'], ['Yusuf Alfarizi', 'L'], ['Citra Maharani', 'P']],
            ];
            $siswa = [];
            $no = 0;
            foreach ($daftar as $namaKelas => $isi) {
                foreach ($isi as [$nama, $jk]) {
                    $no++;
                    $s = Student::create([
                        'school_unit_id' => $unitId, 'nis' => sprintf('26%03d', $no), 'nisn' => sprintf('00%08d', 12340000 + $no),
                        'name' => $nama, 'gender' => $jk, 'birth_place' => 'Semarang',
                        'birth_date' => Carbon::create($namaKelas === '8A' ? 2012 : 2013, ($no % 12) + 1, ($no % 27) + 1)->toDateString(),
                        'address' => 'Semarang', 'entered_at' => $tahun->start_date,
                    ]);
                    $s->assignToClass($kelas[$namaKelas], 'masuk', Carbon::parse($tahun->start_date));
                    $siswa[] = $s->fresh();
                }
            }

            // Kartu RFID (UID uji, bisa dipakai di alat / dimasukkan manual)
            $kartu = app(RfidCardService::class);
            foreach ($siswa as $i => $s) {
                $kartu->assign($s, sprintf('DE%06X', 0xA00 + $i + 1), $admin->id);
            }
            foreach ([$guru1, $guru2, $guru3] as $i => $g) {
                $kartu->assign($g, sprintf('DF%06X', 0xB00 + $i + 1), $admin->id);
            }

            // Mapel & jadwal Senin-Jumat (7A: Fauzi MTK, Dewi IPA; 7B: Dewi IPA & B. Inggris, Fauzi MTK; 8A: Rudi PJOK)
            $mapel = [];
            foreach ([['MTK', 'Matematika', 'Umum'], ['IPA', 'Ilmu Pengetahuan Alam', 'Umum'], ['BIG', 'Bahasa Inggris', 'Umum'],
                ['PJOK', 'Pendidikan Jasmani', 'Umum'], ['PAI', 'Pendidikan Agama Islam', 'Agama']] as [$kode, $nama, $grup]) {
                $mapel[$kode] = Subject::create(['school_unit_id' => $unitId, 'code' => $kode, 'name' => $nama, 'group' => $grup]);
            }
            $jam = [['07:30', '09:00', 1, 2], ['09:15', '10:45', 3, 4], ['11:00', '12:30', 5, 6]];
            // urutan = jam ke-1, 2, 3; tiap guru tepat satu kelas per jam (tidak bentrok)
            $pola = [
                '7A' => [['MTK', $guru1], ['PJOK', $guru3], ['IPA', $guru2]],
                '7B' => [['IPA', $guru2], ['MTK', $guru1], ['PAI', $guru3]],
                '8A' => [['PJOK', $guru3], ['BIG', $guru2], ['MTK', $guru1]],
            ];
            foreach (range(1, 5) as $hari) {
                foreach ($pola as $namaKelas => $isi) {
                    foreach ($isi as $urut => [$kode, $guru]) {
                        // semua kelas digeser sama banyak tiap hari, jadi tetap tidak bentrok
                        $slot = $jam[($urut + $hari) % 3];
                        ClassSchedule::create([
                            'semester_id' => $semAktif->id, 'school_class_id' => $kelas[$namaKelas]->id, 'subject_id' => $mapel[$kode]->id,
                            'teacher_user_id' => $guru->id, 'day_of_week' => $hari, 'start_time' => $slot[0], 'end_time' => $slot[1],
                            'period_start' => $slot[2], 'period_end' => $slot[3], 'room' => "R-{$namaKelas}",
                        ]);
                    }
                }
            }

            // Asrama
            $putra = Dormitory::create(['school_unit_id' => $unitId, 'name' => 'Asrama Putra Al-Fatih', 'gender' => 'L', 'supervisor_user_id' => $musyrif->id, 'curfew_time' => '21:00'])->fresh();
            $putri = Dormitory::create(['school_unit_id' => $unitId, 'name' => 'Asrama Putri Khadijah', 'gender' => 'P', 'curfew_time' => '21:00'])->fresh();
            $kamar = [
                'A1' => DormRoom::create(['dormitory_id' => $putra->id, 'name' => 'A1', 'capacity' => 6, 'is_active' => true]),
                'A2' => DormRoom::create(['dormitory_id' => $putra->id, 'name' => 'A2', 'capacity' => 6, 'is_active' => true]),
                'B1' => DormRoom::create(['dormitory_id' => $putri->id, 'name' => 'B1', 'capacity' => 6, 'is_active' => true]),
            ];
            $asrama = app(DormitoryService::class);
            $mulai = Carbon::parse($tahun->start_date)->toDateString();
            foreach ([[0, $putra, 'A1'], [2, $putra, 'A1'], [6, $putra, 'A2'], [11, $putra, 'A2'], [1, $putri, 'B1'], [7, $putri, 'B1']] as [$i, $d, $k]) {
                $siswa[$i]->forceFill(['is_boarding' => true])->save();
                $asrama->assign($siswa[$i], $d, $kamar[$k], $mulai);
            }

            // Kegiatan
            $keg = app(ActivityService::class);
            $pramuka = SchoolActivity::create(['school_unit_id' => $unitId, 'name' => 'Pramuka', 'category' => 'ekskul', 'participant_scope' => 'anggota',
                'is_mandatory' => false, 'skip_holidays' => true, 'open_before_minutes' => 15, 'late_after_minutes' => 10, 'supervisor_user_id' => $guru3->id])->fresh();
            ActivitySchedule::create(['school_activity_id' => $pramuka->id, 'day_of_week' => 5, 'start_time' => '14:00', 'end_time' => '16:00']);
            foreach ([0, 2, 4, 6, 8, 11] as $i) {
                $keg->addMember($pramuka, $siswa[$i], $mulai);
            }
            $dhuha = SchoolActivity::create(['school_unit_id' => $unitId, 'name' => 'Sholat Dhuha', 'category' => 'ibadah', 'participant_scope' => 'unit',
                'is_mandatory' => true, 'skip_holidays' => true, 'open_before_minutes' => 10, 'late_after_minutes' => 5, 'supervisor_user_id' => $guru1->id])->fresh();
            ActivitySchedule::create(['school_activity_id' => $dhuha->id, 'day_of_week' => null, 'start_time' => '07:00', 'end_time' => '07:25']);
            $futsal = SchoolActivity::create(['school_unit_id' => $unitId, 'name' => 'Futsal', 'category' => 'ekskul', 'participant_scope' => 'kelas',
                'is_mandatory' => false, 'skip_holidays' => true, 'open_before_minutes' => 15, 'late_after_minutes' => 10, 'supervisor_user_id' => $guru3->id])->fresh();
            ActivitySchedule::create(['school_activity_id' => $futsal->id, 'day_of_week' => 3, 'start_time' => '15:00', 'end_time' => '16:30']);
            $keg->attachClass($futsal, $kelas['8A']);

            // Alat RFID (kunci rahasia hanya tampil di ringkasan ini)
            $alat = [];
            $dev = app(DeviceService::class);
            foreach ([['Gerbang Utama', 'gerbang', 'Pintu gerbang depan'], ['Masjid Sekolah', 'kegiatan', 'Serambi masjid'], ['Pos Asrama Putra', 'asrama', 'Pos jaga asrama']] as [$nama, $mode, $lokasi]) {
                [$a, $kunci] = $dev->create(['name' => $nama, 'mode' => $mode, 'location' => $lokasi, 'school_unit_id' => $unitId, 'company_id' => $guru1->company_id]);
                $alat[] = [$a, $kunci];
            }
            $keg->attachDevice($dhuha, $alat[1][0]);

            // Poin: jenis & ambang
            $jenis = [];
            foreach ([['SRG', 'Tidak memakai seragam lengkap', 'pelanggaran', 10], ['HP', 'Membawa HP saat pelajaran', 'pelanggaran', 15],
                ['BLS', 'Membolos pelajaran', 'pelanggaran', 25], ['JUARA', 'Juara lomba tingkat kabupaten', 'prestasi', 20],
                ['PTGS', 'Petugas upacara', 'prestasi', 5]] as [$kode, $nama, $kat, $poin]) {
                $jenis[$kode] = ViolationType::create(['code' => "DEMO-{$kode}", 'name' => $nama, 'category' => $kat, 'points' => $poin]);
            }
            foreach ([[25, 'Teguran wali kelas', 'Wali kelas menegur & mencatat', false], [50, 'Panggilan orang tua', 'Orang tua dipanggil ke sekolah', true],
                [100, 'Surat peringatan', 'Surat peringatan dari kepala sekolah', true]] as [$p, $n, $t, $kabari]) {
                PointThreshold::create(['points' => $p, 'name' => $n, 'action' => $t, 'notify_guardian' => $kabari]);
            }

            // Hari libur & jam khusus
            SchoolHoliday::create(['name' => 'Tahun Baru', 'start_date' => $kini->copy()->addYear()->startOfYear()->toDateString(), 'end_date' => $kini->copy()->addYear()->startOfYear()->toDateString()]);
            $aturan = new SchoolHourRule();
            $aturan->forceFill(['school_unit_id' => $unitId, 'name' => 'Jumat pulang awal', 'applies_to' => 'siswa', 'target' => 'unit',
                'day_of_week' => 5, 'check_out_time' => '11:00:00', 'is_active' => true])->save();

            return compact('tahun', 'semAktif', 'kelas', 'siswa', 'alat', 'jenis', 'putra');
        });

        // Wali murid: wali 1 (2 anak, salah satunya santri asrama) sudah aktif; wali 2 aktif; wali 3 belum aktif (uji aktivasi)
        $siswa = $data['siswa'];
        $aktivasi = app(GuardianActivationService::class);
        $wali = SchoolContext::run($sekolah->id, function () use ($siswa) {
            $hasil = [];
            foreach ([
                [self::HP_WALI[0], 'Bapak Hendra Pratama', 'ayah', [0, 6]],
                [self::HP_WALI[1], 'Ibu Ratna Sari', 'ibu', [1, 2]],
                [self::HP_WALI[2], 'Bapak Agus Salim', 'ayah', [11]],
            ] as [$hp, $nama, $hub, $anak]) {
                $g = new Guardian();
                $g->fill(['name' => $nama, 'phone' => $hp, 'occupation' => 'Wiraswasta', 'address' => 'Semarang'])->save();
                foreach ($anak as $n => $i) {
                    $g->linkStudent($siswa[$i], $hub, $n === 0, true);
                }
                $hasil[] = $g;
            }

            return $hasil;
        });
        $akunWali = [];
        foreach ([0, 1] as $i) {
            $kode = SchoolContext::run($sekolah->id, fn () => $aktivasi->issueCode($wali[$i]));
            $akunWali[$i] = $aktivasi->activate(self::HP_WALI[$i], $kode, self::PASSWORD);
        }
        $kode3 = SchoolContext::run($sekolah->id, fn () => $aktivasi->issueCode($wali[2]));

        // Riwayat absensi 10 hari sekolah terakhir (hari ini: kelas 7A sudah tiba)
        $this->riwayatAbsen($sekolah->id, $unitId, $siswa, [$admin, $kepsek, $guru1, $guru2, $guru3, $staf, $musyrif], $kini, $tz);

        // Poin, izin, pengumuman
        $poin = app(PointService::class);
        $kemarin = $this->hariSekolahSebelum($kini, 1);
        $duaHari = $this->hariSekolahSebelum($kini, 2);
        $tigaHari = $this->hariSekolahSebelum($kini, 3);
        $j = $data['jenis'];
        $this->coba('poin', function () use ($poin, $siswa, $j, $admin, $guru1, $kemarin, $duaHari, $tigaHari) {
            $poin->catatManual($siswa[4], $j['BLS'], $tigaHari, $guru1, 'Tidak masuk jam ke-3 dan ke-4');
            $poin->catatManual($siswa[4], $j['HP'], $duaHari, $guru1, 'HP disita, dikembalikan ke orang tua');
            $poin->catatManual($siswa[4], $j['SRG'], $kemarin, $admin);
            $poin->catatManual($siswa[0], $j['SRG'], $kemarin, $guru1);
            $poin->catatManual($siswa[1], $j['JUARA'], $duaHari, $admin, 'Juara 2 olimpiade matematika');
            $poin->catatManual($siswa[7], $j['PTGS'], $tigaHari, $admin);
        });

        $izin = app(LeaveRequestService::class);
        $besok = $kini->copy()->addDay()->toDateString();
        $lusa = $kini->copy()->addDays(2)->toDateString();
        $this->coba('izin siswa', fn () => $izin->submitStudentLeave($akunWali[1], $siswa[2], 'sakit', $besok, $lusa, 'Demam sejak semalam, sudah ke dokter'));
        $this->coba('izin guru', fn () => $izin->submitStaffLeave($guru3, 'dinas', $besok, $besok, 'Mendampingi lomba Pramuka tingkat kabupaten'));
        $this->coba('izin asrama', fn () => app(BoardingService::class)->submit($akunWali[0], $siswa[6], 'pulang',
            $kini->copy()->addDays(2)->format('Y-m-d') . ' 15:00', $kini->copy()->addDays(3)->format('Y-m-d') . ' 17:00', 'Acara keluarga (khitanan adik)', 'Ayah'));

        $peng = app(AnnouncementService::class);
        $kelas = $data['kelas'];
        $this->coba('pengumuman', function () use ($peng, $admin, $kelas) {
            $p = $peng->buat($admin, ['title' => 'Pembagian rapor semester', 'audience' => 'semua',
                'body' => "Assalamu'alaikum Bapak/Ibu wali murid.\nPembagian rapor dilaksanakan hari Sabtu pukul 08.00-11.00 di kelas masing-masing. Mohon hadir tepat waktu."]);
            $peng->terbitkan($p, $admin);
            $peng->buat($admin, ['title' => 'Kerja bakti kelas 7A', 'audience' => 'kelas', 'school_class_id' => $kelas['7A']->id,
                'body' => 'Siswa kelas 7A membawa alat kebersihan untuk kerja bakti hari Jumat.']);
        });

        // Akun untuk ringkasan
        $this->akun = [
            ['Admin sekolah', $admin->email, self::PASSWORD, 'Aplikasi Admin Sekolah'],
            ['Kepala sekolah', $kepsek->email, self::PASSWORD, 'Admin (hanya melihat)'],
            ['Guru, wali kelas 7A', $guru1->email, self::PASSWORD, 'Aplikasi Guru (mengajar + wali kelas)'],
            ['Guru, wali kelas 7B', $guru2->email, self::PASSWORD, 'Aplikasi Guru'],
            ['Guru, pembina Pramuka', $guru3->email, self::PASSWORD, 'Aplikasi Guru (kegiatan; izin dinas menunggu)'],
            ['Staf TU', $staf->email, self::PASSWORD, 'Aplikasi Pegawai'],
            ['Musyrif', $musyrif->email, self::PASSWORD, 'Aplikasi Pegawai (asrama)'],
            ['Wali murid 1 (2 anak, 1 santri asrama)', self::HP_WALI[0] . ' (HP)', self::PASSWORD, 'Kartu "Wali murid" di halaman login'],
            ['Wali murid 2 (2 anak, ada izin sakit)', self::HP_WALI[1] . ' (HP)', self::PASSWORD, 'Kartu "Wali murid"'],
            ['Wali murid 3 (BELUM aktif)', self::HP_WALI[2] . ' (HP)', "kode aktivasi: {$kode3}", 'Uji Aktivasi akun di aplikasi'],
        ];
        $this->catatan[] = "Sekolah demo: ID {$sekolah->id}, {$sekolah->name}, " . count($siswa) . ' siswa di 3 kelas, langganan aktif 1 tahun.';
        $this->catatan[] = 'Kartu siswa: DE000A01 s.d. DE000A' . sprintf('%02X', count($siswa)) . ', kartu guru: DF000B01-DF000B03.';
        foreach ($data['alat'] as [$a, $kunci]) {
            $this->catatan[] = "Alat {$a->name} ({$a->mode}): kode {$a->code}, kunci {$kunci}";
        }
        $this->simpanInfo($sekolah->id);
    }

    private function riwayatAbsen(int $companyId, int $unitId, array $siswa, array $pegawai, Carbon $kini, string $tz): void
    {
        $absen = app(AttendanceService::class);
        $hari = [];
        for ($n = 10; $n >= 1; $n--) {
            $hari[] = $this->hariSekolahSebelum($kini, $n);
        }
        SchoolContext::run($companyId, function () use ($absen, $hari, $siswa, $pegawai, $tz, $unitId, $kini) {
            $unit = SchoolUnit::find($unitId);
            foreach ($hari as $h => $tgl) {
                foreach ($siswa as $i => $s) {
                    // pola tetap supaya mudah dicek: siswa ke-4 sering terlambat, siswa ke-9 pernah alpa, dst.
                    $kode = ($i * 7 + $h * 3) % 23;
                    $status = match (true) {
                        $i === 4 && $h % 3 === 0 => 'terlambat',
                        $i === 9 && $h === 6 => 'alpa',
                        $i === 13 && $h === 2 => 'sakit',
                        $i === 5 && $h === 8 => 'izin',
                        $kode === 0 => 'terlambat',
                        default => 'hadir',
                    };
                    $a = $absen->setStudentStatus($s, $tgl, $status);
                    if (in_array($status, ['hadir', 'terlambat'], true)) {
                        $telat = $status === 'terlambat' ? 5 + ($kode % 20) : 0;
                        $masuk = Carbon::parse("{$tgl} 06:40", $tz)->addMinutes($status === 'terlambat' ? 35 + $telat : ($i * 3 + $h) % 25);
                        $a->forceFill(['late_minutes' => $telat, 'check_in_at' => $masuk->copy()->setTimezone(config('app.timezone')),
                            'check_out_at' => Carbon::parse("{$tgl} 14:05", $tz)->addMinutes(($i + $h) % 20)->setTimezone(config('app.timezone')),
                            'source' => 'rfid'])->save();
                    }
                }
                foreach ($pegawai as $p => $u) {
                    $status = ($p === 4 && $h === 5) ? 'dinas' : (($p === 3 && $h === 7) ? 'terlambat' : 'hadir');
                    $x = $absen->setStaffStatus($u, $unit, $tgl, $status);
                    if (in_array($status, ['hadir', 'terlambat'], true)) {
                        $isi = ['check_in_at' => Carbon::parse("{$tgl} 06:30", $tz)->addMinutes($status === 'terlambat' ? 50 : $p * 4)->setTimezone(config('app.timezone')),
                            'check_out_at' => Carbon::parse("{$tgl} 15:00", $tz)->addMinutes($p * 3)->setTimezone(config('app.timezone'))];
                        if ($status === 'terlambat') {
                            $isi['late_minutes'] = 20;
                        }
                        $x->forceFill(array_filter($isi, fn ($k) => Schema::hasColumn($x->getTable(), $k), ARRAY_FILTER_USE_KEY))->save();
                    }
                }
            }
            // Hari ini (bila hari sekolah dan sudah lewat jam 07:00): siswa kelas 7A sudah tiba
            if ($kini->isWeekday() && $kini->format('H:i') >= '07:00') {
                foreach (array_slice($siswa, 0, 6) as $i => $s) {
                    $a = $absen->setStudentStatus($s, $kini->toDateString(), 'hadir');
                    $a->forceFill(['check_in_at' => Carbon::parse($kini->toDateString() . ' 06:45', $tz)->addMinutes($i * 2)->setTimezone(config('app.timezone')), 'source' => 'rfid'])->save();
                }
            }
        });
    }

    // ================================================================
    // PERUSAHAAN (kartu nama & QR absen)
    // ================================================================

    private function buatPerusahaan(): void
    {
        $this->line('<comment>-- Perusahaan demo --</comment>');
        $paket = SubscriptionPlan::where('slug', 'demo-perusahaan')->first();
        if (!$paket) {
            $paket = new SubscriptionPlan();
            $paket->forceFill([
                'name' => 'Demo Perusahaan', 'slug' => 'demo-perusahaan', 'description' => 'Paket untuk data demo (lokal)',
                'duration_days' => 365, 'price' => 0, 'is_free' => false, 'company_type' => 'company',
                'is_popular' => false, 'is_active' => false, 'sort_order' => 251,
            ])->save();
        }
        $pt = new Company();
        $pt->forceFill([
            'name' => 'PT Demo Absen Pintar', 'email' => self::EMAIL_PERUSAHAAN, 'address' => 'Jl. Pemuda No. 10', 'city' => 'Semarang',
            'latitude' => '-6.9820', 'longitude' => '110.4090', 'radius_km' => '0.2', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => 'company', 'is_active' => true,
        ]);
        foreach (array_keys($pt->getAttributes()) as $k) {
            if (!Schema::hasColumn('companies', $k)) {
                unset($pt->{$k});
            }
        }
        $pt->save();
        $pt = $pt->fresh();
        $this->langganan($pt->id, $paket->id);

        $hr = $this->user($pt->id, 'hr', 'Maya Anggraini', 'hr@' . self::DOMAIN_PERUSAHAAN, '081299910001', ['position' => 'HR Manager', 'department' => 'HRD']);
        $k1 = $this->user($pt->id, 'employee', 'Andi Wijaya', 'karyawan1@' . self::DOMAIN_PERUSAHAAN, '081299910002', ['position' => 'Staff Marketing', 'department' => 'Marketing']);
        $k2 = $this->user($pt->id, 'employee', 'Lina Marlina', 'karyawan2@' . self::DOMAIN_PERUSAHAAN, '081299910003', ['position' => 'Akuntan', 'department' => 'Keuangan']);

        $this->coba('desain kartu nama', function () use ($pt) {
            $kelas = 'App\\Modules\\NameCard\\Models\\CardDesign';
            $file = app_path('Modules/NameCard/templates/klasik.json');
            if (!class_exists($kelas) || !is_file($file)) {
                throw new \RuntimeException('modul kartu nama (H2) tidak ditemukan');
            }
            $kelas::create(['company_id' => $pt->id, 'name' => 'Kartu Klasik', 'design' => json_decode(file_get_contents($file), true), 'in_app' => true]);
        });

        $this->akun[] = ['HR perusahaan', $hr->email, self::PASSWORD, 'Aplikasi HR (Lainnya > Kartu Nama & QR Absen)'];
        $this->akun[] = ['Karyawan 1', $k1->email, self::PASSWORD, 'Profil > Kartu Nama & QR Absen'];
        $this->akun[] = ['Karyawan 2', $k2->email, self::PASSWORD, 'Tombol QR di Beranda'];
        $this->catatan[] = "Perusahaan demo: ID {$pt->id}, {$pt->name}, desain kartu 'Klasik' tampil di aplikasi.";
    }

    // ================================================================
    // PEMBANTU
    // ================================================================

    private function langganan(int $companyId, int $planId): void
    {
        $l = CompanySubscription::where('company_id', $companyId)->first() ?? new CompanySubscription();
        $l->forceFill(['company_id' => $companyId, 'plan_id' => $planId, 'status' => 'active',
            'started_at' => now()->subDays(30), 'expires_at' => now()->addDays(365), 'has_used_trial' => true])->save();
    }

    private function user(int $companyId, string $role, string $nama, string $email, ?string $hp = null, array $lain = []): User
    {
        $u = new User();
        $isi = ['name' => $nama, 'email' => $email, 'phone' => $hp, 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make(self::PASSWORD)] + $lain;
        $u->forceFill(array_filter($isi, fn ($k) => Schema::hasColumn('users', $k), ARRAY_FILTER_USE_KEY))->save();

        return $u->fresh();
    }

    private function pegawai(int $companyId, int $unitId, string $role, string $nama, string $alias, string $jabatan): User
    {
        static $hp = 10;
        $hp++;
        $u = $this->user($companyId, $role, $nama, "{$alias}@" . self::DOMAIN_SEKOLAH, '0812999200' . $hp, ['position' => $jabatan]);
        SchoolContext::run($companyId, fn () => SchoolStaff::create([
            'user_id' => $u->id, 'school_unit_id' => $unitId, 'nip' => '19850101' . sprintf('%06d', $u->id),
            'position' => $jabatan, 'joined_at' => '2020-07-13', 'is_active' => true,
        ]));

        return $u;
    }

    /** Tanggal hari sekolah (Senin-Jumat) ke-n sebelum hari ini. */
    private function hariSekolahSebelum(Carbon $kini, int $n): string
    {
        $t = $kini->copy()->startOfDay();
        $hitung = 0;
        while ($hitung < $n) {
            $t->subDay();
            if ($t->isWeekday()) {
                $hitung++;
            }
        }

        return $t->toDateString();
    }

    private function coba(string $nama, callable $f): void
    {
        try {
            $f();
        } catch (Throwable $e) {
            $this->warn("  (lewati {$nama}: {$e->getMessage()})");
        }
    }

    /** Arsipkan data demo lama: lembaga dinonaktifkan & diganti nama; email / HP akunnya dibebaskan untuk data baru. */
    private function arsipkan(): void
    {
        $tanda = 'lama' . now()->format('ymdHis');
        foreach ([self::EMAIL_SEKOLAH, self::EMAIL_PERUSAHAAN] as $email) {
            $c = Company::where('email', $email)->first();
            if (!$c) {
                continue;
            }
            DB::table('companies')->where('id', $c->id)->update(['email' => "{$tanda}-{$email}", 'name' => "[ARSIP DEMO] {$c->name}", 'is_active' => false]);
            $this->line("Diarsipkan: lembaga ID {$c->id} ({$c->name}).");
        }
        $users = User::where('email', 'like', '%@' . self::DOMAIN_SEKOLAH)->orWhere('email', 'like', '%@' . self::DOMAIN_PERUSAHAAN)->get();
        foreach ($users as $u) {
            DB::table('users')->where('id', $u->id)->update(['email' => "{$tanda}-{$u->email}", 'phone' => null, 'is_active' => false]);
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $u->id)->delete();
        }
        foreach (self::HP_WALI as $hp) {
            $nomor = Guardian::normalizePhone($hp);
            foreach (User::where('role', 'wali')->whereNull('company_id')->where('phone', $nomor)->get() as $u) {
                DB::table('users')->where('id', $u->id)->update(['email' => "{$tanda}-{$u->email}", 'phone' => "{$tanda}-{$nomor}", 'is_active' => false]);
                DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $u->id)->delete();
            }
        }
        $this->line('Akun demo lama dinonaktifkan (' . $users->count() . ' pegawai/karyawan + wali).');
    }

    private function simpanInfo(int $companyId): void
    {
        $file = storage_path('app/demo_akun.txt');
        $baris = ['Akun demo dibuat ' . now()->format('Y-m-d H:i') . " (lembaga sekolah ID {$companyId})", ''];
        foreach ($this->akun as $a) {
            $baris[] = str_pad($a[0], 42) . str_pad($a[1], 36) . str_pad($a[2], 26) . $a[3];
        }
        $baris[] = '';
        array_push($baris, ...$this->catatan);
        @file_put_contents($file, implode(PHP_EOL, $baris) . PHP_EOL);
    }

    private function tampilAkunTersimpan(): void
    {
        $file = storage_path('app/demo_akun.txt');
        if (is_file($file)) {
            $this->line(file_get_contents($file));
        } else {
            $this->line('Password semua akun demo: ' . self::PASSWORD . ' (email @' . self::DOMAIN_SEKOLAH . ', wali login dengan HP ' . implode(' / ', self::HP_WALI) . ').');
        }
    }

    private function ringkasan(): void
    {
        $this->newLine();
        $this->info('DATA DEMO SIAP. Semua password: ' . self::PASSWORD);
        $this->table(['Peran', 'Login', 'Password', 'Masuk ke'], $this->akun);
        foreach ($this->catatan as $c) {
            $this->line(' - ' . $c);
        }
        $this->line(' - Daftar akun juga disimpan di storage/app/demo_akun.txt (lihat lagi: php artisan school:demo).');
        $this->line(' - Wali 3 belum aktif: di aplikasi pilih Wali murid > Aktivasi, masukkan HP + kode di atas, lalu buat password.');
    }
}
