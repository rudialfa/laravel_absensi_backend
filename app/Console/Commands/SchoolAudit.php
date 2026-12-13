<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\AuditLog;
use App\Models\School\RfidCard;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHourRule;
use App\Models\School\StaffAttendance;
use App\Models\School\StaffLeaveRequest;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Models\User;
use App\Services\School\AuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Lihat riwayat perubahan data (audit log).
 *
 *   php artisan school:audit siswa 2026001          (NIS: data siswa + absensi, izin, kartu miliknya)
 *   php artisan school:audit pegawai guru@sekolah.id (email / ID akun: data kepegawaian + absensi, izin, jadwal)
 *   php artisan school:audit absen-siswa 1234       (ID baris absensi siswa)
 *   php artisan school:audit absen-pegawai | izin-siswa | izin-pegawai | kartu | kelas | aturan-jam  <ID>
 */
class SchoolAudit extends Command
{
    use PilihLembaga;

    private const JENIS = [
        'absen-siswa'   => StudentAttendance::class,
        'absen-pegawai' => StaffAttendance::class,
        'izin-siswa'    => StudentLeaveRequest::class,
        'izin-pegawai'  => StaffLeaveRequest::class,
        'kartu'         => RfidCard::class,
        'kelas'         => SchoolClass::class,
        'aturan-jam'    => SchoolHourRule::class,
    ];

    protected $signature = 'school:audit
        {jenis : siswa | pegawai | absen-siswa | absen-pegawai | izin-siswa | izin-pegawai | kartu | kelas | aturan-jam}
        {kunci : NIS (siswa), email/ID (pegawai), atau ID baris data}
        {--company= : ID / nama lembaga}
        {--limit=50 : Jumlah catatan terbaru yang ditampilkan}';

    protected $description = 'Sekolah: lihat riwayat perubahan data (siapa, kapan, dari mana, nilai lama -> baru)';

    public function handle(AuditService $audit): int
    {
        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }
        $jenis = strtolower($this->argument('jenis'));
        $kunci = (string) $this->argument('kunci');
        $batas = max(1, min(500, (int) $this->option('limit')));

        if ($jenis === 'siswa') {
            $siswa = Student::forSchool($cid)->withTrashed()->where('nis', $kunci)->first()
                ?? (ctype_digit($kunci) ? Student::forSchool($cid)->withTrashed()->find((int) $kunci) : null);
            if (!$siswa) {
                $this->error("Siswa dengan NIS / ID {$kunci} tidak ditemukan.");

                return self::FAILURE;
            }
            $this->info("Riwayat perubahan siswa {$siswa->name} (NIS {$siswa->nis})");
            $log = $audit->riwayatOrang($siswa, $cid, $batas);
        } elseif ($jenis === 'pegawai') {
            $akun = User::query()->where('company_id', $cid)->where(fn ($q) => $q->where('email', $kunci)->orWhere('id', ctype_digit($kunci) ? (int) $kunci : 0))->first();
            if (!$akun) {
                $this->error("Akun pegawai {$kunci} tidak ditemukan di lembaga ini.");

                return self::FAILURE;
            }
            $this->info("Riwayat perubahan pegawai {$akun->name}");
            $log = $audit->riwayatOrang($akun, $cid, $batas);
        } elseif (isset(self::JENIS[$jenis])) {
            $kelas = self::JENIS[$jenis];
            $model = ctype_digit($kunci) ? $kelas::forSchool($cid)->find((int) $kunci) : null;
            if ($model) {
                $log = $audit->riwayat($model, $batas);
            } else {
                // Baris yang sudah dihapus tetap bisa dilihat riwayatnya.
                $log = AuditLog::forSchool($cid)->where('auditable_type', (new $kelas())->getMorphClass())
                    ->where('auditable_id', (int) $kunci)->with('user:id,name')->orderByDesc('id')->limit($batas)->get();
            }
            $this->info("Riwayat {$jenis} #{$kunci}");
        } else {
            $this->error('Jenis tidak dikenal. Pilih: siswa, pegawai, ' . implode(', ', array_keys(self::JENIS)) . '.');

            return self::FAILURE;
        }

        if ($log->isEmpty()) {
            $this->line('(belum ada catatan perubahan)');

            return self::SUCCESS;
        }

        $tz = DB::table('school_units')->where('company_id', $cid)->orderBy('id')->value('timezone') ?: config('app.timezone');
        $this->table(['Waktu', 'Aksi', 'Data', 'Oleh', 'Sumber', 'Perubahan'], $log->map(fn (AuditLog $l) => [
            $l->created_at?->copy()->setTimezone($tz)->format('Y-m-d H:i:s'),
            $l->event,
            $l->jenis . ' #' . $l->auditable_id,
            $l->user?->name ?? 'sistem',
            $l->source,
            AuditService::ringkas($l, 120),
        ])->all());

        return self::SUCCESS;
    }
}
