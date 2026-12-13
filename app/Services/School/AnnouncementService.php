<?php

namespace App\Services\School;

use App\Models\School\Announcement;
use App\Models\School\AnnouncementRecipient;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pengumuman sekolah untuk wali (tahap S7d).
 *
 *   buat()        -> draf (belum terlihat wali)
 *   terbitkan()   -> daftar wali penerima dibentuk saat itu dari siswa AKTIF yang dituju; antrean notifikasi "menunggu"
 *                    (wali yang mematikan notifikasi untuk semua anaknya -> "lewati", tetapi tetap bisa membaca di aplikasi)
 *   batalkan()    -> hilang dari aplikasi wali
 *   untukWali()   -> pengumuman yang sedang tayang untuk akun wali (publish_at sudah lewat, belum kedaluwarsa)
 *   tandaiDibaca(), statistik(), antreanNotifikasi() (dipakai pengirim notifikasi di tahap S4)
 *
 * Hak: admin & kepsek semua jenis sasaran; guru hanya untuk kelas perwaliannya (sasaran "kelas" / "siswa" di kelas itu).
 */
class AnnouncementService
{
    private const PENGELOLA = ['admin', 'kepsek'];

    /**
     * @param array{title: string, body: string, audience: string, school_unit_id?: ?int, grade_level?: ?int,
     *              school_class_id?: ?int, student_ids?: array<int, int>, publish_at?: ?string, expires_at?: ?string} $data
     *        publish_at / expires_at dalam waktu lokal unit (atau zona aplikasi bila tanpa unit), contoh "2027-01-10 07:00".
     */
    public function buat(User $oleh, array $data): Announcement
    {
        $cid = (int) $oleh->company_id;
        if (!$cid || !in_array($oleh->role, array_merge(self::PENGELOLA, ['guru']), true)) {
            throw new DomainException('Hanya admin, kepala sekolah, atau guru (untuk kelas perwaliannya) yang boleh membuat pengumuman.');
        }

        return SchoolContext::run($cid, function () use ($oleh, $data, $cid) {
            $judul = trim(preg_replace('/\s+/', ' ', (string) ($data['title'] ?? '')));
            $isi = trim((string) ($data['body'] ?? ''));
            if (mb_strlen($judul) < 3 || mb_strlen($judul) > 150) {
                throw new InvalidArgumentException('Judul pengumuman 3 - 150 karakter.');
            }
            if ($isi === '' || mb_strlen($isi) > 10000) {
                throw new InvalidArgumentException('Isi pengumuman wajib diisi (maksimal 10.000 karakter).');
            }
            $sasaran = (string) ($data['audience'] ?? '');
            if (!in_array($sasaran, Announcement::AUDIENCE, true)) {
                throw new InvalidArgumentException("Sasaran '{$sasaran}' tidak dikenal (" . implode(' / ', Announcement::AUDIENCE) . ').');
            }

            $unitId = isset($data['school_unit_id']) ? (int) $data['school_unit_id'] : null;
            $tingkat = isset($data['grade_level']) ? (int) $data['grade_level'] : null;
            $kelasId = isset($data['school_class_id']) ? (int) $data['school_class_id'] : null;
            $siswaId = array_values(array_unique(array_map('intval', $data['student_ids'] ?? [])));
            $unit = $unitId ? SchoolUnit::find($unitId) : null;
            $kelas = $kelasId ? SchoolClass::find($kelasId) : null;
            if ($unitId && !$unit) {
                throw new InvalidArgumentException('Unit tidak ditemukan di sekolah ini.');
            }
            if ($kelasId && !$kelas) {
                throw new InvalidArgumentException('Kelas tidak ditemukan di sekolah ini.');
            }

            match ($sasaran) {
                'unit'    => $unit ?: throw new InvalidArgumentException('Sasaran unit: pilih unitnya.'),
                'tingkat' => $tingkat !== null && $tingkat >= 0 && $tingkat <= 12 ?: throw new InvalidArgumentException('Sasaran tingkat: isi tingkat 0 - 12.'),
                'kelas'   => $kelas ?: throw new InvalidArgumentException('Sasaran kelas: pilih kelasnya.'),
                'siswa'   => $siswaId ?: throw new InvalidArgumentException('Sasaran siswa: pilih minimal satu siswa.'),
                default   => true,
            };
            if ($sasaran === 'siswa' && Student::whereIn('id', $siswaId)->count() !== count($siswaId)) {
                throw new InvalidArgumentException('Ada siswa yang tidak ditemukan di sekolah ini.');
            }
            if ($sasaran !== 'unit' && $sasaran !== 'tingkat') {
                $unitId = $sasaran === 'kelas' ? (int) $kelas->school_unit_id : null;
            }

            // Guru: hanya kelas perwaliannya
            if ($oleh->role === 'guru') {
                $kelasWali = SchoolClass::where('homeroom_user_id', $oleh->id)->where('is_active', true)->pluck('id')->map(fn ($v) => (int) $v)->all();
                $boleh = match ($sasaran) {
                    'kelas' => in_array((int) $kelas->id, $kelasWali, true),
                    'siswa' => $kelasWali && Student::whereIn('id', $siswaId)->whereNotIn('current_class_id', $kelasWali)->doesntExist()
                        && Student::whereIn('id', $siswaId)->whereNull('current_class_id')->doesntExist(),
                    default => false,
                };
                if (!$boleh) {
                    throw new DomainException('Guru hanya boleh membuat pengumuman untuk kelas perwaliannya sendiri.');
                }
            }

            $tz = ($unit ?? ($kelas ? SchoolUnit::find($kelas->school_unit_id) : null))?->timezone
                ?: (SchoolUnit::orderBy('id')->value('timezone') ?: config('app.timezone'));
            // disimpan dalam zona waktu aplikasi, sama dengan now(), supaya perbandingan tayang selalu benar
            $zonaApp = config('app.timezone');
            $mulai = !empty($data['publish_at']) ? Carbon::parse($data['publish_at'], $tz)->setTimezone($zonaApp) : now();
            $akhir = !empty($data['expires_at']) ? Carbon::parse($data['expires_at'], $tz)->setTimezone($zonaApp) : null;
            if ($akhir && $akhir->lte($mulai)) {
                throw new InvalidArgumentException('Batas tayang harus sesudah waktu mulai tayang.');
            }

            $p = new Announcement();
            $p->forceFill([
                'company_id'         => $cid,
                'title'              => $judul,
                'body'               => $isi,
                'audience'           => $sasaran,
                'school_unit_id'     => $sasaran === 'semua' || $sasaran === 'siswa' ? null : $unitId,
                'grade_level'        => $sasaran === 'tingkat' ? $tingkat : null,
                'school_class_id'    => $sasaran === 'kelas' ? $kelas->id : null,
                'target_student_ids' => $sasaran === 'siswa' ? $siswaId : null,
                'publish_at'         => $mulai,
                'expires_at'         => $akhir,
                'status'             => 'draf',
                'created_by'         => $oleh->id,
            ])->save();

            return $p;
        });
    }

    /** Terbitkan draf: bentuk daftar wali penerima. @return int jumlah wali penerima */
    public function terbitkan(Announcement $p, User $oleh): int
    {
        $this->periksaPemilik($p, $oleh);
        if ($p->status !== 'draf') {
            throw new DomainException("Pengumuman berstatus {$p->status}, tidak bisa diterbitkan.");
        }

        return SchoolContext::run((int) $p->company_id, fn () => DB::transaction(function () use ($p) {
            $siswa = $this->siswaSasaran($p);
            $wali = DB::table('guardian_student')
                ->where('company_id', $p->company_id)
                ->whereIn('student_id', $siswa)
                ->orderBy('student_id')
                ->get(['guardian_id', 'student_id', 'receive_notifications'])
                ->groupBy('guardian_id');
            if ($wali->isEmpty()) {
                throw new DomainException('Tidak ada wali penerima untuk sasaran ini (belum ada wali yang terhubung ke siswanya).');
            }
            $sekarang = now();
            $baris = $wali->map(fn ($g, $idWali) => [
                'company_id'    => $p->company_id,
                'announcement_id' => $p->id,
                'guardian_id'   => (int) $idWali,
                'student_id'    => (int) $g->first()->student_id,
                'notify_status' => $g->contains(fn ($x) => (bool) $x->receive_notifications) ? 'menunggu' : 'lewati',
                'created_at'    => $sekarang,
                'updated_at'    => $sekarang,
            ])->values()->all();
            foreach (array_chunk($baris, 500) as $potong) {
                DB::table('school_announcement_recipients')->insertOrIgnore($potong);
            }
            $p->forceFill(['status' => 'terbit', 'published_at' => $sekarang])->save();

            return count($baris);
        }));
    }

    public function batalkan(Announcement $p, User $oleh): Announcement
    {
        $this->periksaPemilik($p, $oleh);
        if ($p->status === 'dibatalkan') {
            throw new DomainException('Pengumuman sudah dibatalkan.');
        }
        $p->forceFill(['status' => 'dibatalkan', 'cancelled_at' => now()])->save();
        DB::table('school_announcement_recipients')->where('announcement_id', $p->id)->where('notify_status', 'menunggu')->update(['notify_status' => 'lewati', 'updated_at' => now()]);

        return $p;
    }

    /** Pengumuman yang sedang tayang untuk akun wali (lintas sekolah), terbaru dulu. @return Collection<int, Announcement> */
    public function untukWali(User $akun): Collection
    {
        $wali = Guardian::withoutGlobalScope('school')->where('user_id', $akun->id)->pluck('id');
        if ($wali->isEmpty()) {
            return collect();
        }
        $penerima = AnnouncementRecipient::withoutGlobalScope('school')->whereIn('guardian_id', $wali)->get(['announcement_id', 'read_at', 'student_id'])
            ->groupBy('announcement_id');

        return Announcement::withoutGlobalScope('school')
            ->whereIn('id', $penerima->keys())
            ->where('status', 'terbit')
            ->where('publish_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('publish_at')
            ->get()
            ->each(function (Announcement $p) use ($penerima) {
                $baris = $penerima->get($p->id);
                $p->setAttribute('dibaca', $baris->contains(fn ($r) => $r->read_at !== null));
            });
    }

    public function tandaiDibaca(Announcement $p, User $akun): void
    {
        $tayang = $this->untukWali($akun)->contains(fn ($x) => (int) $x->id === (int) $p->id);
        if (!$tayang) {
            throw new DomainException('Pengumuman ini tidak ditujukan / sudah tidak tayang untuk akun ini.');
        }
        $wali = Guardian::withoutGlobalScope('school')->where('user_id', $akun->id)->pluck('id');
        DB::table('school_announcement_recipients')->where('announcement_id', $p->id)->whereIn('guardian_id', $wali)->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{penerima: int, dibaca: int, persen_dibaca: ?float, antrean: int} */
    public function statistik(Announcement $p): array
    {
        $q = DB::table('school_announcement_recipients')->where('announcement_id', $p->id);
        $penerima = (clone $q)->count();
        $dibaca = (clone $q)->whereNotNull('read_at')->count();

        return [
            'penerima'      => $penerima,
            'dibaca'        => $dibaca,
            'persen_dibaca' => $penerima ? round($dibaca * 100 / $penerima, 1) : null,
            'antrean'       => (clone $q)->where('notify_status', 'menunggu')->count(),
        ];
    }

    /** Penerima yang menunggu dikirimi notifikasi (pengumuman terbit & sudah waktunya tayang). Dipakai di tahap S4. */
    public function antreanNotifikasi(int $batas = 500): Collection
    {
        return AnnouncementRecipient::withoutGlobalScope('school')
            ->join('school_announcements as p', 'p.id', '=', 'school_announcement_recipients.announcement_id')
            ->where('school_announcement_recipients.notify_status', 'menunggu')
            ->where('p.status', 'terbit')
            ->where('p.publish_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('p.expires_at')->orWhere('p.expires_at', '>', now()))
            ->orderBy('school_announcement_recipients.id')
            ->limit($batas)
            ->get(['school_announcement_recipients.*']);
    }

    // =================================================================

    /** ID siswa AKTIF yang dituju pengumuman. @return array<int, int> */
    private function siswaSasaran(Announcement $p): array
    {
        $q = Student::where('status', 'aktif');
        match ($p->audience) {
            'unit'    => $q->where('school_unit_id', $p->school_unit_id),
            'tingkat' => $q->whereIn('current_class_id', SchoolClass::where('grade_level', $p->grade_level)->where('is_active', true)
                ->when($p->school_unit_id, fn ($w) => $w->where('school_unit_id', $p->school_unit_id))->select('id')),
            'kelas'   => $q->where('current_class_id', $p->school_class_id),
            'siswa'   => $q->whereIn('id', $p->target_student_ids ?? []),
            default   => $q,
        };

        return $q->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    private function periksaPemilik(Announcement $p, User $oleh): void
    {
        if ((int) $oleh->company_id !== (int) $p->company_id) {
            throw new DomainException('Akun ini bukan milik sekolah tersebut.');
        }
        if (!in_array($oleh->role, self::PENGELOLA, true) && (int) $p->created_by !== (int) $oleh->id) {
            throw new DomainException('Hanya pembuat pengumuman, admin, atau kepala sekolah yang boleh mengubah statusnya.');
        }
    }
}
