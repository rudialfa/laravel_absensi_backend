<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\DB;

/** Menentukan lembaga sekolah dari opsi --company (boleh kosong bila hanya ada satu sekolah). */
trait PilihLembaga
{
    protected function lembaga(): ?int
    {
        $pilihan = $this->option('company');
        $sekolah = DB::table('companies')->where('type', 'school')->orderBy('id')->get(['id', 'name', 'is_active']);

        if ($pilihan !== null && $pilihan !== '') {
            $cocok = $sekolah->first(fn ($s) => (string) $s->id === (string) $pilihan || strcasecmp($s->name, (string) $pilihan) === 0);
            if ($cocok) {
                return (int) $cocok->id;
            }
            $this->error("Lembaga sekolah \"{$pilihan}\" tidak ditemukan.");
        } elseif ($sekolah->count() === 1) {
            return (int) $sekolah->first()->id;
        } else {
            $this->error($sekolah->isEmpty() ? 'Belum ada lembaga bertipe sekolah.' : 'Ada beberapa lembaga sekolah. Pilih dengan --company=ID');
        }

        if ($sekolah->isNotEmpty()) {
            $this->table(['ID', 'Nama', 'Aktif'], $sekolah->map(fn ($s) => [$s->id, $s->name, $s->is_active ? 'ya' : 'tidak'])->all());
        }

        return null;
    }

    /** Buang kunci internal (diawali "_") sebelum ditampilkan / diekspor. */
    protected function bersihkan(array $rows): array
    {
        return array_map(fn ($r) => array_filter($r, fn ($k) => !str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY), $rows);
    }

    protected function pratinjau(array $rows, int $maks = 15): void
    {
        if (!$rows) {
            $this->line('(tidak ada data)');

            return;
        }
        $this->table(array_keys($rows[0]), array_map(fn ($r) => array_map(fn ($v) => is_bool($v) ? ($v ? 'ya' : 'tidak') : (string) $v, $r), array_slice($rows, 0, $maks)));
        if (count($rows) > $maks) {
            $this->line('... dan ' . (count($rows) - $maks) . ' baris lagi (lihat file).');
        }
    }
}
