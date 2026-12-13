<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap S0: hapus lembaga sekolah lama (data demo) beserta semua akunnya.
 *
 *   php artisan school:s0-purge            (HANYA MENAMPILKAN, tidak menghapus apa pun)
 *   php artisan school:s0-purge --force    (menghapus, setelah Anda mengetik HAPUS)
 *
 * Yang dihapus: baris `companies` dengan type = 'school'. Karena foreign key
 * ON DELETE CASCADE, ikut terhapus: akun admin/guru/wali sekolah itu, langganan,
 * invoice, VA, notifikasi, dan data lain milik lembaga tersebut.
 * Token login (personal_access_tokens) akun-akun itu dihapus terpisah.
 *
 * Lembaga company dan pesantren TIDAK disentuh.
 * Perintah ini menolak jalan kalau tabel modul sekolah baru (S1) sudah ada,
 * supaya tidak pernah menghapus sekolah sungguhan di kemudian hari.
 */
class SchoolS0Purge extends Command
{
    protected $signature = 'school:s0-purge {--force : Benar-benar menghapus (tanpa ini hanya menampilkan)}';

    protected $description = 'Tahap S0: hapus lembaga sekolah lama (data demo) beserta akunnya';

    public function handle(): int
    {
        if (Schema::hasTable('school_units')) {
            $this->error('Tabel modul sekolah baru (S1) sudah ada. Perintah S0 ini tidak boleh dipakai lagi.');
            return self::FAILURE;
        }

        if (Schema::hasTable('students')) {
            $this->error('Tabel sekolah lama masih ada. Jalankan dulu: php artisan migrate (BAGIAN 6).');
            return self::FAILURE;
        }

        $companies = DB::table('companies')
            ->where('type', 'school')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'is_active']);

        if ($companies->isEmpty()) {
            $this->info('Tidak ada lembaga sekolah lama. Tidak ada yang perlu dihapus.');
            return self::SUCCESS;
        }

        $rows = [];
        $adaBayar = false;

        foreach ($companies as $c) {
            $perRole = DB::table('users')
                ->where('company_id', $c->id)
                ->selectRaw('role, COUNT(*) AS n')
                ->groupBy('role')
                ->pluck('n', 'role');

            $lunas = DB::table('subscription_invoices')
                ->where('company_id', $c->id)
                ->where('status', 'paid')
                ->where('total_amount', '>', 0)
                ->count();

            $adaBayar = $adaBayar || $lunas > 0;

            $rows[] = [
                $c->id,
                $c->name,
                $c->email,
                $c->is_active ? 'ya' : 'tidak',
                $perRole->map(fn($n, $role) => "{$role}:{$n}")->implode(' ') ?: '-',
                DB::table('company_subscriptions')->where('company_id', $c->id)->value('status') ?? '-',
                $lunas,
            ];
        }

        $this->table(['ID', 'Nama', 'Email', 'Aktif', 'Akun (per role)', 'Langganan', 'Invoice lunas berbayar'], $rows);

        $totalAkun = DB::table('users')->whereIn('company_id', $companies->pluck('id'))->count();
        $this->line("Total: {$companies->count()} lembaga sekolah, {$totalAkun} akun.");

        if ($adaBayar) {
            $this->newLine();
            $this->warn('PERHATIAN: ada lembaga di atas yang pernah MEMBAYAR langganan (invoice lunas > Rp0).');
            $this->warn('Pastikan itu memang data uji, bukan pelanggan sungguhan.');
        }

        if (!$this->option('force')) {
            $this->newLine();
            $this->info('Mode LIHAT SAJA. Tidak ada yang dihapus.');
            $this->line('Kalau daftar di atas benar data demo, jalankan: php artisan school:s0-purge --force');
            return self::SUCCESS;
        }

        $this->newLine();
        $jawab = $this->ask("Ketik HAPUS (huruf besar) untuk menghapus {$companies->count()} lembaga dan {$totalAkun} akun di atas");

        if ($jawab !== 'HAPUS') {
            $this->warn('Dibatalkan. Tidak ada yang dihapus.');
            return self::FAILURE;
        }

        $ids = $companies->pluck('id')->all();

        try {
            [$hapusLembaga, $hapusAkun, $hapusToken] = DB::transaction(function () use ($ids) {
                $userIds = DB::table('users')->whereIn('company_id', $ids)->pluck('id')->all();

                $token = DB::table('personal_access_tokens')
                    ->where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', $userIds ?: [0])
                    ->delete();

                $lembaga = DB::table('companies')->whereIn('id', $ids)->delete();

                DB::table('audit_logs')->insert([
                    'user_id'      => null,
                    'action'       => 'purge_legacy_school',
                    'subject_type' => 'Company',
                    'subject_id'   => null,
                    'description'  => "Tahap S0: hapus {$lembaga} lembaga sekolah lama dan " . count($userIds) . ' akun (data demo).',
                    'meta'         => json_encode(['company_ids' => $ids, 'user_ids' => $userIds]),
                    'ip_address'   => null,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);

                return [$lembaga, count($userIds), $token];
            });
        } catch (QueryException $e) {
            $this->error('GAGAL menghapus. Tidak ada yang berubah (transaksi dibatalkan).');
            $this->line($e->getMessage());
            return self::FAILURE;
        }

        $this->info("Terhapus: {$hapusLembaga} lembaga, {$hapusAkun} akun, {$hapusToken} token login.");
        $this->line('Dicatat di audit_logs (action = purge_legacy_school).');

        return self::SUCCESS;
    }
}
