<?php

namespace App\Services\School;

use App\Models\School\AuditLog;
use App\Models\School\Student;
use App\Models\User;
use App\Support\School\AuditContext;
use App\Support\School\Biodata;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Audit log (tahap S7b): menulis & membaca catatan perubahan data.
 *
 * - Kolom rahasia (password, hash kunci/kode) tidak pernah dicatat; NIK & nomor KK dicatat tersamar.
 * - Sumber: AuditContext (bila diset), selain itu "artisan" (perintah/scheduler) atau "web"/"api" (request).
 * - related_* = siswa / pegawai pemilik data, supaya riwayat satu orang bisa dilihat sekaligus.
 */
class AuditService
{
    /** Kolom yang tidak pernah dicatat. */
    public const DIABAIKAN = ['created_at', 'updated_at', 'password', 'remember_token', 'api_key_hash', 'activation_code_hash'];

    /** Kolom yang dicatat tersamar. */
    public const DISAMARKAN = ['nik', 'kk_number'];

    private static ?bool $adaTabel = null;

    public function catat(Model $m, string $peristiwa, array $lama, array $baru): void
    {
        if (AuditContext::mati() || !$this->tabelAda()) {
            return;
        }

        try {
            $lama = $this->bersihkan($lama);
            $baru = $this->bersihkan($baru);
            if ($peristiwa === 'updated' && !$baru) {
                return; // hanya updated_at yang berubah
            }

            [$relType, $relId] = $this->pemilik($m);

            DB::table('school_audit_logs')->insert([
                'company_id'     => $m->getAttribute('company_id'),
                'auditable_type' => $m->getMorphClass(),
                'auditable_id'   => $m->getKey(),
                'event'          => $peristiwa,
                'old_values'     => $lama ? json_encode($lama, JSON_UNESCAPED_UNICODE) : null,
                'new_values'     => $baru ? json_encode($baru, JSON_UNESCAPED_UNICODE) : null,
                'related_type'   => $relType,
                'related_id'     => $relId,
                'user_id'        => $this->pelaku(),
                'source'         => $this->sumber(),
                'ip'             => app()->runningInConsole() ? null : request()->ip(),
                'url'            => app()->runningInConsole() ? null : mb_substr(request()->path(), 0, 255),
                'created_at'     => now(),
            ]);
        } catch (Throwable $e) {
            report($e); // audit tidak boleh menggagalkan penyimpanan data utama
        }
    }

    /** Riwayat satu baris data, terbaru dulu. */
    public function riwayat(Model $m, int $batas = 50): Collection
    {
        return AuditLog::forSchool((int) $m->getAttribute('company_id'))
            ->where('auditable_type', $m->getMorphClass())
            ->where('auditable_id', $m->getKey())
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit($batas)
            ->get();
    }

    /** Semua perubahan yang menyangkut satu siswa / pegawai (datanya, absensinya, izinnya, kartunya). */
    public function riwayatOrang(Model $orang, int $companyId, int $batas = 100): Collection
    {
        return AuditLog::forSchool($companyId)
            ->where('related_type', $orang->getMorphClass())
            ->where('related_id', $orang->getKey())
            ->with('user:id,name')
            ->orderByDesc('id')
            ->limit($batas)
            ->get();
    }

    /** Hapus log yang lebih tua dari $hari hari. @return int jumlah baris dihapus */
    public function prune(int $hari = 730): int
    {
        if (!$this->tabelAda()) {
            return 0;
        }
        $batas = now()->subDays(max(30, $hari));
        $total = 0;
        do {
            $n = DB::table('school_audit_logs')->where('created_at', '<', $batas)->orderBy('id')->limit(1000)->delete();
            $total += $n;
        } while ($n === 1000);

        return $total;
    }

    /** Ringkasan perubahan untuk ditampilkan: "status: alpa -> izin; notes: - -> Surat dokter". */
    public static function ringkas(AuditLog $log, int $maks = 200): string
    {
        $lama = $log->old_values ?? [];
        $baru = $log->new_values ?? [];
        $kunci = array_unique(array_merge(array_keys($lama), array_keys($baru)));
        $bagian = [];
        foreach ($kunci as $k) {
            $a = array_key_exists($k, $lama) ? self::tampil($lama[$k]) : null;
            $b = array_key_exists($k, $baru) ? self::tampil($baru[$k]) : null;
            $bagian[] = match ($log->event) {
                'created' => "{$k}: {$b}",
                'deleted' => "{$k}: {$a}",
                default   => "{$k}: " . ($a ?? '-') . ' -> ' . ($b ?? '-'),
            };
        }
        $teks = implode('; ', $bagian);

        return mb_strlen($teks) > $maks ? mb_substr($teks, 0, $maks - 3) . '...' : $teks;
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function bersihkan(array $nilai): array
    {
        $hasil = [];
        foreach ($nilai as $k => $v) {
            if (in_array($k, self::DIABAIKAN, true)) {
                continue;
            }
            if ($v instanceof DateTimeInterface) {
                $v = Carbon::instance($v)->format('Y-m-d H:i:s');
            } elseif (is_object($v)) {
                $v = method_exists($v, '__toString') ? (string) $v : json_encode($v);
            }
            if (in_array($k, self::DISAMARKAN, true) && $v !== null) {
                $v = Biodata::samarkan((string) $v);
            }
            $hasil[$k] = $v;
        }

        return $hasil;
    }

    /** @return array{0: ?string, 1: ?int} */
    private function pemilik(Model $m): array
    {
        if ($m instanceof Student) {
            return [$m->getMorphClass(), (int) $m->getKey()];
        }
        if ($m->getAttribute('student_id')) {
            return [(new Student())->getMorphClass(), (int) $m->getAttribute('student_id')];
        }
        if ($m->getAttribute('cardable_type') && $m->getAttribute('cardable_id')) {
            return [(string) $m->getAttribute('cardable_type'), (int) $m->getAttribute('cardable_id')];
        }
        if ($m->getAttribute('user_id')) {
            return [(new User())->getMorphClass(), (int) $m->getAttribute('user_id')];
        }

        return [null, null];
    }

    private function pelaku(): ?int
    {
        if (AuditContext::userId() !== null) {
            return AuditContext::userId();
        }
        try {
            $id = auth()->id();

            return $id !== null ? (int) $id : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function sumber(): string
    {
        if (AuditContext::sumber() !== null) {
            return AuditContext::sumber();
        }
        if (app()->runningInConsole()) {
            return 'artisan';
        }

        return request()->is('api/*') ? 'api' : 'web';
    }

    private function tabelAda(): bool
    {
        return self::$adaTabel ??= Schema::hasTable('school_audit_logs');
    }

    private static function tampil(mixed $v): string
    {
        return match (true) {
            $v === null  => '-',
            is_bool($v)  => $v ? 'ya' : 'tidak',
            is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE),
            default      => (string) $v,
        };
    }
}
