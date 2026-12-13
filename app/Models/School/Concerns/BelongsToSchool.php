<?php

namespace App\Models\School\Concerns;

use App\Models\Company;
use App\Models\User;
use App\Support\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Dipakai semua model modul sekolah.
 *
 * 1. Filter otomatis: kalau SchoolContext terisi, query hanya mengambil baris
 *    lembaga tersebut (global scope "school").
 * 2. Isi otomatis: saat membuat data baru, company_id diambil dari SchoolContext.
 * 3. Pengaman: company_id tidak boleh diubah, dan tidak boleh berbeda dengan
 *    lembaga aktif.
 */
trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope('school', function (Builder $query) {
            if (SchoolContext::has()) {
                $query->where($query->getModel()->getTable() . '.company_id', SchoolContext::id());
            }
        });

        static::creating(function (Model $model) {
            if (empty($model->company_id) && SchoolContext::has()) {
                $model->company_id = SchoolContext::id();
            }

            if (empty($model->company_id)) {
                throw new LogicException(class_basename($model) . ': company_id wajib diisi (SchoolContext belum diset).');
            }

            if (SchoolContext::has() && (int) $model->company_id !== SchoolContext::id()) {
                throw new LogicException(class_basename($model) . ': company_id berbeda dengan lembaga yang sedang aktif.');
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('company_id')) {
                throw new LogicException(class_basename($model) . ': company_id tidak boleh diubah.');
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Ambil data lembaga tertentu tanpa bergantung pada SchoolContext. */
    public function scopeForSchool(Builder $query, int $companyId): Builder
    {
        return $query->withoutGlobalScope('school')->where($this->getTable() . '.company_id', $companyId);
    }

    /**
     * Pastikan data yang dirujuk (unit, kelas, tahun ajaran, user, ...) milik lembaga yang sama.
     *
     * @param array<class-string, int|string|null> $rujukan [NamaKelasModel => id]
     */
    protected function assertSameSchool(array $rujukan): void
    {
        foreach ($rujukan as $kelas => $id) {
            if ($id === null || $id === '') {
                continue;
            }

            $query = $kelas === User::class
                ? User::query()
                : $kelas::query()->withoutGlobalScope('school');

            $milik = $query->whereKey($id)->value('company_id');

            if ($milik === null || (int) $milik !== (int) $this->company_id) {
                throw new LogicException(class_basename($this) . ': ' . class_basename($kelas) . " #{$id} bukan milik lembaga ini.");
            }
        }
    }
}
