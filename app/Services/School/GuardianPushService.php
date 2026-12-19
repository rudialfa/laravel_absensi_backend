<?php

namespace App\Services\School;

use App\Models\AppNotification;
use App\Models\School\GuardianDevice;
use App\Models\School\PushOutbox;
use App\Support\School\SchoolGate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * S4c: notifikasi push untuk wali murid. S4d: juga untuk guru / pegawai sekolah (antreUntukPegawai).
 *
 *   antreUntukSiswa()  kejadian -> satu baris kotak keluar per akun wali (dedupe_key unik, tidak pernah dobel)
 *   kumpulkan()        alpa, pengumuman terbit, ambang poin -> kotak keluar
 *   kirim()            kotak keluar -> kotak masuk aplikasi (app_notifications) + push FCM ke semua HP wali
 *
 * Penerima: wali yang SUDAH aktivasi, akunnya aktif, dan "terima notifikasi" untuk anak itu menyala.
 * Sekolah yang terkunci (nonaktif / langganan habis) tidak mengirim notifikasi.
 */
class GuardianPushService
{
    private const BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** @var array<int, bool> */
    private array $gerbang = [];

    public function __construct(private GuardianPushSender $pengirim) {}

    // =================================================================
    // ANTRE
    // =================================================================

    /**
     * @param array<string, mixed> $isi  title, body, action, data, reference_type, reference_id
     * @param array<int, int> $kecuali  user id yang tidak perlu diberi tahu (mis. wali yang membatalkan sendiri)
     * @return int jumlah baris baru
     */
    public function antreUntukSiswa(int $companyId, int $studentId, string $jenis, string $kunci, array $isi, array $kecuali = []): int
    {
        if (!in_array($jenis, PushOutbox::KINDS, true)) {
            throw new \InvalidArgumentException("Jenis notifikasi wali '{$jenis}' tidak dikenal.");
        }
        if (!$this->sekolahBoleh($companyId)) {
            return 0;
        }

        $akun = $this->akunWali($companyId, $studentId);
        $baru = 0;
        foreach ($akun as $userId) {
            if (in_array($userId, $kecuali, true)) {
                continue;
            }
            $baru += $this->sisip($companyId, $userId, $studentId, $jenis, "{$kunci}:u{$userId}", $isi);
        }

        return $baru;
    }

    /** Akun wali penerima untuk satu siswa. @return array<int, int> */
    public function akunWali(int $companyId, int $studentId): array
    {
        return DB::table('guardian_student as gs')
            ->join('guardians as g', 'g.id', '=', 'gs.guardian_id')
            ->join('users as u', 'u.id', '=', 'g.user_id')
            ->where('gs.company_id', $companyId)
            ->where('gs.student_id', $studentId)
            ->where('gs.receive_notifications', true)
            ->where('u.is_active', true)
            ->where('u.role', 'wali')
            ->distinct()
            ->pluck('u.id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * S4d: notifikasi untuk pegawai sekolah (guru, wali kelas, musyrif, admin). Dikirim ke users.fcm_token
     * yang sudah didaftarkan aplikasi lewat /api/auth/update-fcm-token (sama seperti modul company).
     *
     * @param array<int, int> $userIds
     * @param array<int, int> $kecuali
     */
    public function antreUntukPegawai(int $companyId, array $userIds, ?int $studentId, string $jenis, string $kunci, array $isi, array $kecuali = []): int
    {
        if (!in_array($jenis, PushOutbox::KINDS_PEGAWAI, true)) {
            throw new \InvalidArgumentException("Jenis notifikasi pegawai '{$jenis}' tidak dikenal.");
        }
        if (!$userIds || !$this->sekolahBoleh($companyId)) {
            return 0;
        }
        $aktif = DB::table('users')->whereIn('id', array_unique($userIds))->where('company_id', $companyId)->where('is_active', true)
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
        $baru = 0;
        foreach ($aktif as $userId) {
            if (in_array($userId, $kecuali, true)) {
                continue;
            }
            $baru += $this->sisip($companyId, $userId, $studentId, $jenis, "{$kunci}:u{$userId}", $isi);
        }

        return $baru;
    }

    private function sisip(int $companyId, int $userId, ?int $studentId, string $jenis, string $kunci, array $isi): int
    {
        return DB::table('school_push_outbox')->insertOrIgnore([
            'company_id'     => $companyId,
            'user_id'        => $userId,
            'student_id'     => $studentId,
            'kind'           => $jenis,
            'dedupe_key'     => mb_substr($kunci, 0, 120),
            'title'          => mb_substr((string) $isi['title'], 0, 150),
            'body'           => mb_substr((string) $isi['body'], 0, 500),
            'action'         => $isi['action'] ?? null,
            'data'           => json_encode((object) ($isi['data'] ?? [])),
            'reference_type' => $isi['reference_type'] ?? null,
            'reference_id'   => $isi['reference_id'] ?? null,
            'status'         => 'menunggu',
            'attempts'       => 0,
            'available_at'   => now(),
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    private function sekolahBoleh(int $companyId): bool
    {
        return $this->gerbang[$companyId] ??= SchoolGate::boleh($companyId);
    }

    public function lupakanGerbang(): void
    {
        $this->gerbang = [];
    }

    // =================================================================
    // KUMPULKAN (alpa, pengumuman, ambang poin)
    // =================================================================

    /** @return array{alpa: int, pengumuman: int, poin: int} */
    public function kumpulkan(int $batas = 500): array
    {
        $this->lupakanGerbang();

        return [
            'alpa'       => $this->kumpulkanAlpa($batas),
            'pengumuman' => $this->kumpulkanPengumuman($batas),
            'poin'       => $this->kumpulkanAmbang($batas),
        ];
    }

    /**
     * Siswa yang baru ditandai alpa (12 jam terakhir, tanggal hari ini / kemarin), di unit yang menyalakan notifikasi alpa, di sekolah yang tidak terkunci,
     * dan punya minimal satu akun wali penerima (supaya baris tanpa penerima tidak diperiksa ulang tiap menit).
     */
    private function kumpulkanAlpa(int $batas): int
    {
        $aktif = SchoolGate::idAktif();
        if (!$aktif) {
            return 0;
        }
        $baris = DB::table('student_attendances as a')
            ->join('school_units as u', 'u.id', '=', 'a.school_unit_id')
            ->join('students as s', 's.id', '=', 'a.student_id')
            ->whereIn('a.company_id', $aktif)
            ->where('a.status', 'alpa')
            ->where('a.date', '>=', now()->subDay()->toDateString())
            ->where('a.updated_at', '>=', now()->subHours(12))
            ->where('u.notify_guardian_absent', true)
            ->whereExists(fn ($q) => $q->from('guardian_student as gs')
                ->join('guardians as g', 'g.id', '=', 'gs.guardian_id')
                ->join('users as w', 'w.id', '=', 'g.user_id')
                ->whereColumn('gs.student_id', 'a.student_id')
                ->where('gs.receive_notifications', true)
                ->where('w.is_active', true)
                ->where('w.role', 'wali'))
            ->whereNotExists(fn ($q) => $q->from('school_push_outbox as o')
                ->whereColumn('o.reference_id', 'a.id')->where('o.reference_type', 'StudentAttendance')->where('o.kind', 'alpa'))
            ->orderByDesc('a.id')
            ->limit($batas)
            ->get(['a.id', 'a.company_id', 'a.student_id', 'a.date', 's.name']);

        $jumlah = 0;
        foreach ($baris as $r) {
            $jumlah += $this->antreUntukSiswa((int) $r->company_id, (int) $r->student_id, 'alpa', "alpa:{$r->id}", [
                'title'          => '⚠️ Tidak hadir',
                'body'           => "{$r->name} tercatat ALPA (tidak hadir tanpa keterangan) pada " . $this->tgl($r->date) . '. Hubungi sekolah bila ada kekeliruan.',
                'action'         => 'school_attendance',
                'data'           => ['student_id' => (int) $r->student_id, 'date' => (string) $r->date, 'status' => 'alpa'],
                'reference_type' => 'StudentAttendance',
                'reference_id'   => (int) $r->id,
            ]);
        }

        return $jumlah;
    }

    private function kumpulkanPengumuman(int $batas): int
    {
        $antre = app(AnnouncementService::class)->antreanNotifikasi($batas);
        $jumlah = 0;
        foreach ($antre as $r) {
            $p = DB::table('school_announcements')->where('id', $r->announcement_id)->first(['id', 'company_id', 'title', 'body']);
            $userId = (int) DB::table('guardians as g')->join('users as u', 'u.id', '=', 'g.user_id')
                ->where('g.id', $r->guardian_id)->where('u.is_active', true)->value('u.id');
            // dilewati hanya bila wali mematikan notifikasi untuk SEMUA anaknya
            $terima = DB::table('guardian_student')->where('guardian_id', $r->guardian_id)->where('receive_notifications', true)->exists();

            $status = 'lewati';
            if ($p && $userId && $terima && $this->sekolahBoleh((int) $p->company_id)) {
                $jumlah += $this->sisip((int) $p->company_id, $userId, $r->student_id ? (int) $r->student_id : null, 'pengumuman', "pengumuman:{$p->id}:u{$userId}", [
                    'title'          => '📢 ' . $p->title,
                    'body'           => mb_strimwidth(trim(preg_replace('/\s+/', ' ', strip_tags((string) $p->body))), 0, 180, '…'),
                    'action'         => 'school_announcement_detail',
                    'data'           => ['announcement_id' => (int) $p->id],
                    'reference_type' => 'Announcement',
                    'reference_id'   => (int) $p->id,
                ]);
                $status = 'terkirim';
            }
            DB::table('school_announcement_recipients')->where('id', $r->id)
                ->update(['notify_status' => $status, 'notified_at' => $status === 'terkirim' ? now() : null, 'updated_at' => now()]);
        }

        return $jumlah;
    }

    private function kumpulkanAmbang(int $batas): int
    {
        $antre = DB::table('school_point_threshold_hits as h')
            ->join('school_point_thresholds as t', 't.id', '=', 'h.threshold_id')
            ->join('students as s', 's.id', '=', 'h.student_id')
            ->where('h.notify_status', 'menunggu')
            ->orderBy('h.id')
            ->limit($batas)
            ->get(['h.id', 'h.company_id', 'h.student_id', 'h.total_points', 't.name', 't.points', 't.notify_guardian', 's.name as siswa']);

        $jumlah = 0;
        foreach ($antre as $h) {
            $n = 0;
            if ($h->notify_guardian) {
                $n = $this->antreUntukSiswa((int) $h->company_id, (int) $h->student_id, 'poin_ambang', "poin_ambang:{$h->id}", [
                    'title'          => '🔔 Poin pelanggaran: ' . $h->name,
                    'body'           => "{$h->siswa} mencapai {$h->total_points} poin pelanggaran (batas {$h->points} poin). Sekolah akan menghubungi Anda.",
                    'action'         => 'school_points',
                    'data'           => ['student_id' => (int) $h->student_id, 'hit_id' => (int) $h->id],
                    'reference_type' => 'PointThresholdHit',
                    'reference_id'   => (int) $h->id,
                ]);
            }
            DB::table('school_point_threshold_hits')->where('id', $h->id)
                ->update(['notify_status' => $n > 0 ? 'terkirim' : 'lewati', 'updated_at' => now()]);
            $jumlah += $n;
        }

        return $jumlah;
    }

    // =================================================================
    // KIRIM
    // =================================================================

    /** @return array{diproses: int, terkirim: int, tanpa_hp: int, gagal: int, ulang: int, token_dibuang: int, fcm_siap: bool, menunggu?: int} */
    public function kirim(int $batas = 200): array
    {
        $hasil = ['diproses' => 0, 'terkirim' => 0, 'tanpa_hp' => 0, 'gagal' => 0, 'ulang' => 0, 'token_dibuang' => 0, 'fcm_siap' => $this->pengirim->siap()];
        if (!$hasil['fcm_siap']) {
            // FCM belum diatur: antrean dibiarkan menunggu, tidak ada yang hilang
            $hasil['menunggu'] = PushOutbox::where('status', 'menunggu')->count();
            if ($hasil['menunggu'] > 0) {
                Log::warning('school:push dilewati: FCM belum dikonfigurasi', ['menunggu' => $hasil['menunggu']]);
            }

            return $hasil;
        }

        $id = PushOutbox::query()
            ->where('status', 'menunggu')
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->orderBy('id')
            ->limit($batas)
            ->pluck('id');

        foreach ($id as $satu) {
            // klaim baris: kalau proses lain sudah mengambilnya, lewati
            if (!PushOutbox::whereKey($satu)->where('status', 'menunggu')->update(['status' => 'proses', 'updated_at' => now()])) {
                continue;
            }
            $o = PushOutbox::find($satu);
            $hasil['diproses']++;
            try {
                $this->kirimSatu($o, $hasil);
            } catch (Throwable $e) {
                $this->gagalSementara($o, mb_substr($e->getMessage(), 0, 250), $hasil);
            }
        }

        return $hasil;
    }

    private function kirimSatu(PushOutbox $o, array &$hasil): void
    {
        if (!$o->notification_id) {
            $n = AppNotification::create([
                'company_id'     => $o->company_id,
                'user_id'        => $o->user_id,
                'type'           => 'school.' . $o->kind,
                'category'       => 'school',
                'title'          => $o->title,
                'body'           => $o->body,
                'data'           => $o->data ?: null,
                'action'         => $o->action,
                'reference_type' => $o->reference_type,
                'reference_id'   => $o->reference_id,
                'push_status'    => null,
            ]);
            $o->notification_id = $n->id;
            $o->save();
        }

        // HP wali (school_guardian_devices) + token HP pegawai sekolah (users.fcm_token, sama dengan modul company)
        $hp = GuardianDevice::where('user_id', $o->user_id)->get(['id', 'fcm_token'])
            ->map(fn ($d) => ['token' => $d->fcm_token, 'device' => $d]);
        $tokenPegawai = DB::table('users')->where('id', $o->user_id)->whereNotNull('company_id')->value('fcm_token');
        if ($tokenPegawai && !$hp->contains('token', $tokenPegawai)) {
            $hp->push(['token' => $tokenPegawai, 'device' => null]);
        }
        if ($hp->isEmpty()) {
            $this->selesai($o, 'lewati', 'no_device', 'no_token');
            $hasil['tanpa_hp']++;

            return;
        }

        $payload = array_merge($o->data ?? [], [
            'type'            => 'school.' . $o->kind,
            'category'        => 'school',
            'action'          => $o->action ?? '',
            'notification_id' => $o->notification_id,
            'reference_type'  => $o->reference_type ?? '',
            'reference_id'    => $o->reference_id ?? '',
        ]);

        $ok = 0;
        $galat = null;
        foreach ($hp as $d) {
            $r = $this->pengirim->kirim($d['token'], $o->title, $o->body, $payload);
            if ($r['ok']) {
                $ok++;
                continue;
            }
            $galat = (string) ($r['error'] ?? 'gagal');
            if ($r['invalid_token']) {
                if ($d['device']) {
                    $d['device']->delete();
                } else {
                    DB::table('users')->where('fcm_token', $d['token'])->update(['fcm_token' => null]);
                }
                $hasil['token_dibuang']++;
            }
        }

        if ($ok > 0) {
            $this->selesai($o, 'terkirim', null, 'sent');
            $hasil['terkirim']++;
        } elseif (!GuardianDevice::where('user_id', $o->user_id)->exists()
            && !DB::table('users')->where('id', $o->user_id)->whereNotNull('company_id')->whereNotNull('fcm_token')->exists()) {
            $this->selesai($o, 'lewati', 'semua token tidak berlaku', 'no_token');
            $hasil['tanpa_hp']++;
        } else {
            $this->gagalSementara($o, mb_substr($galat ?? 'gagal', 0, 250), $hasil);
        }
    }

    private function selesai(PushOutbox $o, string $status, ?string $galat, string $pushStatus): void
    {
        $o->forceFill(['status' => $status, 'attempts' => $o->attempts + 1, 'last_error' => $galat, 'sent_at' => $status === 'terkirim' ? now() : null])->save();
        if ($o->notification_id) {
            AppNotification::whereKey($o->notification_id)->update(['push_status' => $pushStatus, 'push_sent_at' => $status === 'terkirim' ? now() : null]);
        }
    }

    private function gagalSementara(PushOutbox $o, string $galat, array &$hasil): void
    {
        $coba = $o->attempts + 1;
        $habis = $coba >= PushOutbox::MAKS_COBA;
        $o->forceFill([
            'status'       => $habis ? 'gagal' : 'menunggu',
            'attempts'     => $coba,
            'last_error'   => $galat,
            'available_at' => now()->addMinutes(2 ** $coba),
        ])->save();
        if ($habis && $o->notification_id) {
            AppNotification::whereKey($o->notification_id)->update(['push_status' => 'failed']);
        }
        $hasil[$habis ? 'gagal' : 'ulang']++;
    }

    /** Hapus kotak keluar yang sudah selesai lebih dari $hari hari. */
    public function bersihkan(int $hari = 60): int
    {
        $batas = now()->subDays($hari);
        $n = PushOutbox::whereIn('status', ['terkirim', 'lewati', 'gagal'])->where('updated_at', '<', $batas)->delete();
        // baris "proses" yang macet (mis. server mati di tengah kirim) dikembalikan ke antrean
        PushOutbox::where('status', 'proses')->where('updated_at', '<', now()->subMinutes(30))->update(['status' => 'menunggu']);

        return $n;
    }

    public function tgl($tanggal): string
    {
        $d = Carbon::parse($tanggal);

        return $d->day . ' ' . self::BULAN[$d->month] . ' ' . $d->year;
    }
}
