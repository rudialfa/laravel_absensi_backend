<?php

namespace App\Models\School\Concerns;

use App\Services\School\AuditService;
use Illuminate\Database\Eloquent\Model;

/**
 * Catat setiap perubahan model ini ke audit_logs (tahap S7b): dibuat, diubah, dihapus, dipulihkan.
 * Perubahan lewat query massal (insert/update langsung ke tabel) TIDAK tercatat - misalnya alpa otomatis.
 * Kegagalan menulis log tidak pernah menggagalkan penyimpanan data utama.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $m) => app(AuditService::class)->catat($m, 'created', [], $m->getAttributes()));

        static::updated(function (Model $m) {
            $baru = $m->getChanges();
            // Pemulihan soft delete dicatat sebagai "restored" saja (bukan juga "updated").
            if (array_keys(array_diff_key($baru, ['updated_at' => 1])) === ['deleted_at'] && $m->getAttribute('deleted_at') === null) {
                return;
            }
            $lama = array_intersect_key($m->getRawOriginal(), $baru);
            app(AuditService::class)->catat($m, 'updated', $lama, $baru);
        });

        static::deleted(fn (Model $m) => app(AuditService::class)->catat($m, 'deleted', $m->getRawOriginal(), []));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn (Model $m) => app(AuditService::class)->catat($m, 'restored', [], ['deleted_at' => null]));
        }
    }
}
