<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\AppPolicy;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatMessageAttachment;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\HelpArticle;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Models\User;
use App\Support\HelpCenterFormat;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap C6: akun di web untuk semua peran — profil & password, notifikasi, chat, bantuan (artikel, kebijakan, tiket).
 *
 *   php artisan company:test-c6        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; foto & lampiran uji dihapus di akhir.
 * Siaran real-time (reverb) & antrean dibuat diam selama uji.
 */
class CompanyTestC6 extends Command
{
    protected $signature = 'company:test-c6';

    protected $description = 'Tahap C6: uji akun web (profil, notifikasi, chat, bantuan) untuk semua peran (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'app_notifications', 'chat_conversations', 'chat_messages', 'chat_message_reads', 'chat_message_attachments',
        'help_articles', 'app_policies', 'support_tickets', 'support_ticket_replies', 'subscription_plans', 'company_subscriptions', 'jobs', 'audit_logs'];

    private const ROUTE = ['akun.profile', 'akun.profile.update', 'akun.password', 'akun.notifications', 'akun.notifications.readAll', 'akun.notifications.open',
        'akun.notifications.destroy', 'akun.chat', 'akun.chat.new', 'akun.chat.open', 'akun.chat.room', 'akun.chat.poll', 'akun.chat.send', 'akun.chat.edit',
        'akun.chat.delete', 'akun.help', 'akun.help.article', 'akun.help.policy', 'akun.tickets', 'akun.tickets.create', 'akun.tickets.store', 'akun.tickets.show', 'akun.tickets.reply'];

    private int $lulus = 0;
    private int $gagal = 0;
    private string $galatTerakhir = '';

    /** @var array<int, string> file di public/ yang harus dihapus */
    private array $berkas = [];

    /** @var array<int, string> file di disk public (storage) yang harus dihapus */
    private array $berkasDisk = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C6: akun web (profil, notifikasi, chat, bantuan) untuk semua peran ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir; foto & lampiran uji dihapus.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $hilang = array_values(array_filter(self::ROUTE, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route akun C6 terdaftar (' . count(self::ROUTE) . ')', implode(', ', $hilang));
        $tanpa = collect(self::ROUTE)->filter(fn ($n) => Route::has($n))
            ->reject(fn ($n) => in_array(\App\Http\Middleware\AkunWeb::class, Route::getRoutes()->getByName($n)->middleware(), true))->values()->all();
        $this->cek(! $tanpa, 'Semua halaman akun memakai penjaga AkunWeb (akun lembaga aktif)', implode(', ', $tanpa));
        if ($this->gagal) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfig = [config('cache.default'), config('cache.limiter'), config('broadcasting.default'), config('queue.default')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array', 'broadcasting.default' => 'null', 'queue.default' => 'sync']);
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));
        app()->instance(\App\Http\Middleware\VerifyCsrfToken::class, new class(app(), app('encrypter')) extends \App\Http\Middleware\VerifyCsrfToken {
            public function handle($request, \Closure $next)
            {
                return $next($request);
            }
        });

        DB::beginTransaction();
        try {
            $this->skenario();
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            $this->catatLampiran();
            DB::rollBack();
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1], 'broadcasting.default' => $konfig[2], 'queue.default' => $konfig[3]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach (array_unique(array_filter($this->berkas)) as $f) {
                if (File::exists(public_path($f))) {
                    File::delete(public_path($f));
                }
            }
            foreach (array_unique(array_filter($this->berkasDisk)) as $f) {
                Storage::disk('public')->delete($f);
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_merge(array_filter(array_unique($this->berkas), fn ($f) => $f && File::exists(public_path($f))),
            array_filter(array_unique($this->berkasDisk), fn ($f) => $f && Storage::disk('public')->exists($f)));
        $this->cek(! $sisa, 'Foto profil & lampiran uji sudah dihapus', implode(', ', $sisa));

        return $this->ringkasan();
    }

    /** id lembaga uji, untuk mencatat lampiran chat / tiket sebelum rollback */
    private array $idUji = ['pesan' => [], 'tiket' => []];

    private function catatLampiran(): void
    {
        try {
            foreach (ChatMessageAttachment::whereIn('message_id', $this->idUji['pesan'] ?: [0])->pluck('file_path') as $p) {
                $this->berkasDisk[] = (string) $p;
            }
            foreach (SupportTicketReply::whereIn('ticket_id', $this->idUji['tiket'] ?: [0])->whereNotNull('attachment')->pluck('attachment') as $p) {
                $this->berkasDisk[] = (string) $p;
            }
        } catch (Throwable) {
        }
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 09:00', config('app.timezone')));
        $plan = SubscriptionPlan::create(['name' => 'UJI C6 Bulanan', 'slug' => 'uji-c6-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C6', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250]);
        $pt = $this->lembaga('UJI C6 PT Satu', 'company');
        $lain = $this->lembaga('UJI C6 PT Lain', 'company');
        foreach ([$pt, $lain] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $hr = $this->buatUser($pt->id, 'hr', 'HR C6');
        $andi = $this->buatUser($pt->id, 'employee', 'Andi C6');
        $budi = $this->buatUser($pt->id, 'employee', 'Budi C6');
        $asing = $this->buatUser($lain->id, 'employee', 'Orang PT Lain C6');

        // ---------- 1. Profil & password ----------
        $this->line('<comment>-- 1. Profil & password --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/akun/profil');
        [$k2] = $this->web($andi, 'PUT', '/akun/profil', ['name' => 'Andi C6 Baru', 'email' => 'andi-baru-c6@uji.test', 'phone' => '081234567890'], ['image' => $this->gambar('andi.png')]);
        $a = $andi->fresh();
        $this->berkas[] = (string) $a->image_url;
        [$k3] = $this->web($andi, 'PUT', '/akun/profil', ['name' => 'Andi', 'email' => $budi->email]);
        $g3 = $this->kunciGalat();
        $this->cek($k1 === 200 && str_contains($h1, 'Andi C6') && str_contains($h1, 'Ganti password') && $k2 === 302 && $a->name === 'Andi C6 Baru'
            && $a->email === 'andi-baru-c6@uji.test' && $a->phone === '081234567890' && str_starts_with((string) $a->image_url, 'image/profile/') && File::exists(public_path($a->image_url))
            && $k3 === 302 && in_array('email', $g3, true) && $andi->fresh()->email === 'andi-baru-c6@uji.test',
            '1.1 Karyawan membuka profil di web, mengubah nama / email / HP / foto (API yang sama dengan aplikasi); email milik orang lain ditolak', "{$k1}/{$k2}/{$k3} {$this->galatTerakhir}");
        [$k1] = $this->web($andi, 'POST', '/akun/password', ['current_password' => 'salah-sekali', 'new_password' => 'baru-c6-123', 'new_password_confirmation' => 'baru-c6-123']);
        $g1 = (string) app('session.store')->get('error');
        [$k2] = $this->web($andi, 'POST', '/akun/password', ['current_password' => 'rahasia-uji-c6', 'new_password' => 'baru-c6-123', 'new_password_confirmation' => 'beda']);
        $g2 = $this->kunciGalat();
        [$k3] = $this->web($andi, 'POST', '/akun/password', ['current_password' => 'rahasia-uji-c6', 'new_password' => 'baru-c6-123', 'new_password_confirmation' => 'baru-c6-123']);
        $this->cek($k1 === 302 && str_contains($g1, 'Password lama tidak sesuai') && $k2 === 302 && in_array('new_password', $g2, true) && $k3 === 302
            && Hash::check('baru-c6-123', $andi->fresh()->password),
            '1.2 Ganti password: password lama salah & ulangi beda ditolak; benar = password baru berlaku', "{$k1}/{$k2}/{$k3} {$g1}");

        // ---------- 2. Notifikasi ----------
        $this->line('<comment>-- 2. Notifikasi --</comment>');
        $n1 = AppNotification::create(['company_id' => $pt->id, 'user_id' => $andi->id, 'type' => 'info', 'category' => 'attendance', 'title' => 'UJI C6 Pengingat absen', 'body' => 'Jangan lupa absen']);
        $n2 = AppNotification::create(['company_id' => $pt->id, 'user_id' => $andi->id, 'type' => 'info', 'category' => 'approval', 'title' => 'UJI C6 Izin disetujui', 'body' => 'Izin Anda disetujui']);
        $nB = AppNotification::create(['company_id' => $pt->id, 'user_id' => $budi->id, 'type' => 'info', 'category' => 'attendance', 'title' => 'UJI C6 Rahasia Budi', 'body' => 'x']);
        [$k1, $h1] = $this->web($andi, 'GET', '/notifikasi');
        [$k2, $hA] = $this->web($andi, 'GET', '/aplikasi');
        [$k3] = $this->web($andi, 'POST', '/notifikasi/' . $n1->id . '/buka');
        $dibaca = $n1->fresh()->read_at !== null;
        [$k4] = $this->web($andi, 'POST', '/notifikasi/' . $nB->id . '/buka');
        [$k5] = $this->web($andi, 'POST', '/notifikasi/baca-semua');
        $semua = AppNotification::where('user_id', $andi->id)->whereNull('read_at')->count() === 0 && $nB->fresh()->read_at === null;
        [$k6] = $this->web($andi, 'DELETE', '/notifikasi/' . $n2->id);
        $this->cek($k1 === 200 && str_contains($h1, 'UJI C6 Pengingat absen') && str_contains($h1, 'UJI C6 Izin disetujui') && ! str_contains($h1, 'UJI C6 Rahasia Budi')
            && $k2 === 200 && str_contains($hA, route('akun.chat')) && str_contains($hA, route('akun.notifications'))
            && $k3 === 302 && $dibaca && $k4 === 404 && $k5 === 302 && $semua && $k6 === 302 && ! AppNotification::whereKey($n2->id)->exists(),
            '2.1 Notifikasi: hanya milik sendiri; buka = dibaca; notifikasi orang lain 404; tandai semua dibaca; hapus; halaman "aplikasi HP" karyawan punya tautan chat & notifikasi',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}");
        AppNotification::create(['company_id' => $pt->id, 'user_id' => $hr->id, 'type' => 'info', 'category' => 'approval', 'title' => 'UJI C6 untuk HR', 'body' => 'x']);
        [$k1, $h1] = $this->web($hr, 'GET', '/hr');
        $this->cek($k1 === 200 && str_contains($h1, route('akun.notifications')) && str_contains($h1, route('akun.profile')) && str_contains($h1, 'Profil Saya'),
            '2.2 Header web HR punya ikon chat & notifikasi (angka belum dibaca) dan menu Profil Saya / Bantuan', "{$k1} {$this->galatTerakhir}");

        // ---------- 3. Chat ----------
        $this->line('<comment>-- 3. Chat --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/chat/baru');
        [$k2, , $l2] = $this->web($andi, 'POST', '/chat/baru', ['target_user_id' => $budi->id]);
        $conv = ChatConversation::where(fn ($q) => $q->where('user_one_id', $andi->id)->orWhere('user_two_id', $andi->id))->first();
        [$k3] = $this->web($andi, 'POST', '/chat/baru', ['target_user_id' => $asing->id]);
        $g3 = (string) app('session.store')->get('error');
        $this->cek($k1 === 200 && str_contains($h1, 'Budi C6') && str_contains($h1, 'HR C6') && ! str_contains($h1, 'Orang PT Lain C6') && $k2 === 302 && $conv
            && str_ends_with($l2, '/chat/' . $conv->id) && $k3 === 302 && $g3 !== '',
            '3.1 Chat baru: daftar rekan satu perusahaan saja; buka percakapan dengan Budi; orang perusahaan lain ditolak', "{$k1}/{$k2}/{$k3} {$l2} {$this->galatTerakhir}");

        [$k1] = $this->web($andi, 'POST', '/chat/' . $conv->id, ['body' => 'Halo Budi, uji C6']);
        [$k2] = $this->web($andi, 'POST', '/chat/' . $conv->id, ['body' => 'ini fotonya'], ['files' => [$this->gambar('foto-chat.png')]]);
        [$k3] = $this->web($andi, 'POST', '/chat/' . $conv->id, ['body' => '']);
        $g3 = (string) app('session.store')->get('error');
        $pesan = ChatMessage::where('conversation_id', $conv->id)->orderBy('id')->get();
        $this->idUji['pesan'] = $pesan->pluck('id')->all();
        $this->catatLampiran();
        [$k4, $h4] = $this->web($budi, 'GET', '/chat');
        [$k5, $h5] = $this->web($budi, 'GET', '/chat/' . $conv->id);
        $dibacaBudi = ChatMessage::where('conversation_id', $conv->id)->whereHas('reads', fn ($q) => $q->where('user_id', $budi->id))->count();
        [$k6, $j6, , , $t6] = $this->web($budi, 'GET', '/chat/' . $conv->id . '/pesan', [], [], 'application/json');
        $poll = json_decode($j6, true) ?: [];
        $this->cek($k1 === 302 && $k2 === 302 && $pesan->count() === 2 && $pesan[0]->body === 'Halo Budi, uji C6' && $pesan[1]->type === 'image'
            && ChatMessageAttachment::where('message_id', $pesan[1]->id)->exists() && $k3 === 302 && str_contains($g3, 'tidak boleh kosong')
            && $k4 === 200 && str_contains($h4, 'Andi C6') && $k5 === 200 && str_contains($h5, 'Halo Budi, uji C6') && $dibacaBudi === 2
            && $k6 === 200 && ! empty($poll['ok']) && str_contains((string) ($poll['html'] ?? ''), 'Halo Budi, uji C6') && ! empty($poll['kunci']),
            '3.2 Kirim teks & foto (lampiran tersimpan), pesan kosong ditolak; Budi melihat daftar & isi chat (otomatis dibaca); pesan baru terbaca lewat muat otomatis',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6} dibaca={$dibacaBudi} {$g3} {$this->galatTerakhir}");

        [$k1] = $this->web($andi, 'PUT', '/chat/pesan/' . $pesan[0]->id, ['body' => 'Halo Budi (diedit)', 'percakapan' => $conv->id]);
        [$k2] = $this->web($budi, 'PUT', '/chat/pesan/' . $pesan[0]->id, ['body' => 'Budi mengubah pesan Andi', 'percakapan' => $conv->id]);
        [$k3] = $this->web($andi, 'DELETE', '/chat/pesan/' . $pesan[1]->id, ['semua' => '1', 'percakapan' => $conv->id]);
        [$k4] = $this->web($asing, 'GET', '/chat/' . $conv->id);
        $this->cek($k1 === 302 && $pesan[0]->fresh()->body === 'Halo Budi (diedit)' && $pesan[0]->fresh()->edited_at !== null && $k2 === 302
            && $pesan[0]->fresh()->body === 'Halo Budi (diedit)' && $k3 === 302 && $pesan[1]->fresh()->deleted_for_everyone_at !== null && $k4 === 404,
            '3.3 Edit pesan sendiri; Budi tidak bisa mengubah pesan Andi; hapus untuk semua; orang perusahaan lain tidak bisa membuka percakapan (404)', "{$k1}/{$k2}/{$k3}/{$k4}");

        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(30)]);
        [$k1] = $this->web($andi, 'GET', '/chat');
        [$k2] = $this->web($andi, 'GET', '/akun/profil');
        [$k3] = $this->web($andi, 'GET', '/bantuan');
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'active', 'expires_at' => now()->addDays(30)]);
        $this->cek($k1 === 402 && $k2 === 200 && $k3 === 200, '3.4 Langganan habis: chat terkunci (402) seperti API; profil, notifikasi & bantuan tetap terbuka', "{$k1}/{$k2}/{$k3}");

        // ---------- 4. Bantuan ----------
        $this->line('<comment>-- 4. Bantuan (artikel, kebijakan, tiket) --</comment>');
        $art = HelpArticle::create(['category' => 'UJI C6 Absensi', 'title' => 'UJI C6 Cara absen dari HP', 'content' => '<p>Buka aplikasi lalu tekan <b>Absen</b>.</p><script>alert(1)</script><a href="javascript:alert(2)" onclick="x()">tautan</a>',
            'sort_order' => 1, 'is_published' => true, 'view_count' => 0, 'created_by' => $hr->id]);
        $draf = HelpArticle::create(['category' => 'UJI C6 Absensi', 'title' => 'UJI C6 Draf rahasia', 'content' => 'belum terbit', 'sort_order' => 2, 'is_published' => false, 'view_count' => 0, 'created_by' => $hr->id]);
        $jenisPol = (string) array_key_first(HelpCenterFormat::POLICY_TYPES); // kolom type berupa enum: pakai jenis yang dikenal
        $pol = AppPolicy::forceCreate(['type' => $jenisPol, 'title' => 'UJI C6 Kebijakan Uji', 'content' => 'Isi kebijakan uji C6', 'version' => '9.9', 'is_active' => true, 'published_at' => now()->addYears(5)]);
        [$k1, $h1] = $this->web($andi, 'GET', '/bantuan?kategori=UJI%20C6%20Absensi');
        [$k2, $h2] = $this->web($andi, 'GET', '/bantuan/artikel/' . $art->id);
        $isi2 = Str::between($h2, 'isi-artikel">', 'Diperbarui'); // hanya isi artikel (header web punya onclick untuk tombol keluar)
        [$k3] = $this->web($andi, 'GET', '/bantuan/artikel/' . $draf->id);
        [$k4, $h4] = $this->web($andi, 'GET', '/bantuan/kebijakan/' . $jenisPol);
        [$k5, $h5] = $this->web($andi, 'GET', '/bantuan?q=' . urlencode('Cara absen dari HP'));
        $this->cek($k1 === 200 && str_contains($h1, 'UJI C6 Cara absen dari HP') && ! str_contains($h1, 'UJI C6 Draf rahasia') && str_contains($h1, route('akun.help.policy', $jenisPol))
            && $k2 === 200 && str_contains($isi2, '<b>Absen</b>') && ! str_contains($isi2, '<script') && ! str_contains($isi2, 'javascript:') && ! str_contains($isi2, 'onclick')
            && (int) $art->fresh()->view_count === 1 && $k3 === 404 && $k4 === 200 && str_contains($h4, 'Isi kebijakan uji C6') && $k5 === 200 && str_contains($h5, 'UJI C6 Cara absen dari HP'),
            '4.1 Artikel bantuan terbit saja (draf 404), cari & kategori, isi dibersihkan dari script; jumlah dibaca bertambah; kebijakan tampil',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5} daftar=" . (int) str_contains($h1, 'UJI C6 Cara absen dari HP') . ' draf=' . (int) str_contains($h1, 'UJI C6 Draf rahasia')
            . ' linkPol=' . (int) str_contains($h1, route('akun.help.policy', $jenisPol)) . ' isi=' . mb_substr(trim(strip_tags($isi2, '<b><a>')), 0, 120)
            . ' dibaca=' . (int) $art->fresh()->view_count . ' pol=' . (int) str_contains($h4, 'Isi kebijakan uji C6') . ' cari=' . (int) str_contains($h5, 'UJI C6 Cara absen dari HP'));

        $kat = array_key_first(HelpCenterFormat::TICKET_CATEGORIES);
        [$k1, , $l1] = $this->web($andi, 'POST', '/bantuan/tiket', ['subject' => 'UJI C6 tidak bisa absen', 'message' => 'Tombol absen tidak muncul di HP saya.', 'category' => $kat, 'priority' => 'high']);
        $t = SupportTicket::where('user_id', $andi->id)->latest('id')->first();
        $this->idUji['tiket'] = $t ? [$t->id] : [];
        [$k2, $h2] = $this->web($andi, 'GET', '/bantuan/tiket');
        [$k3, $h3] = $this->web($andi, 'GET', '/bantuan/tiket/' . ($t?->id ?? 0));
        [$k4] = $this->web($andi, 'POST', '/bantuan/tiket/' . ($t?->id ?? 0) . '/balas', ['message' => 'Ini tangkapan layarnya'], ['lampiran' => $this->gambar('layar.png')]);
        $this->catatLampiran();
        [$k5] = $this->web($budi, 'GET', '/bantuan/tiket/' . ($t?->id ?? 0));
        [$k6] = $this->web($andi, 'POST', '/bantuan/tiket', ['subject' => 'x', 'message' => 'pendek']);
        $g6 = $this->kunciGalat();
        $balas = $t ? SupportTicketReply::where('ticket_id', $t->id)->first() : null;
        $this->cek($k1 === 302 && $t && $t->status === 'open' && $t->priority === 'high' && str_ends_with($l1, '/bantuan/tiket/' . $t->id) && $k2 === 200 && str_contains($h2, 'UJI C6 tidak bisa absen')
            && $k3 === 200 && str_contains($h3, 'Tombol absen tidak muncul') && $k4 === 302 && $balas && $balas->attachment && Storage::disk('public')->exists($balas->attachment)
            && $k5 === 404 && $k6 === 302 && in_array('subject', $g6, true) && in_array('message', $g6, true),
            '4.2 Tiket bantuan dibuat (API yang sama), daftar & detail; balasan dengan gambar tersimpan; tiket orang lain 404; isian terlalu pendek ditolak',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6} {$this->galatTerakhir}");

        for ($i = 0; $i < 4; $i++) {
            $x = SupportTicket::create(['company_id' => $pt->id, 'user_id' => $andi->id, 'subject' => 'UJI C6 tiket ' . $i, 'message' => 'isi tiket uji C6', 'category' => $kat, 'priority' => 'medium', 'status' => 'open']);
            $this->idUji['tiket'][] = $x->id;
        }
        $jml = SupportTicket::where('user_id', $andi->id)->count();
        [$k1] = $this->web($andi, 'POST', '/bantuan/tiket', ['subject' => 'UJI C6 tiket keenam', 'message' => 'Seharusnya ditolak karena 5 aktif.', 'category' => $kat, 'priority' => 'low']);
        $g1 = (string) app('session.store')->get('error');
        $t->forceFill(['status' => 'closed'])->save();
        [$k2] = $this->web($andi, 'POST', '/bantuan/tiket/' . $t->id . '/balas', ['message' => 'balas tiket tutup']);
        $g2 = (string) app('session.store')->get('error');
        $this->cek($k1 === 302 && str_contains($g1, 'belum selesai') && SupportTicket::where('user_id', $andi->id)->count() === $jml && $k2 === 302 && str_contains($g2, 'sudah ditutup'),
            '4.3 Batas 5 tiket aktif (tiket ke-6 ditolak); tiket yang ditutup tidak bisa dibalas', "{$k1}/{$k2} {$g1} | {$g2}");

        // ---------- 5. Akses ----------
        $this->line('<comment>-- 5. Akses --</comment>');
        $ustadz = $this->buatUser($this->lembaga('UJI C6 TPQ', 'pesantren')->id, 'ustadz', 'Ustadz C6');
        $super = User::where('role', 'superadmin')->first();
        [$k1] = $this->web(null, 'GET', '/akun/profil');
        [$k2] = $this->web($ustadz, 'GET', '/akun/profil');
        [$k3] = $this->web($ustadz, 'GET', '/chat');
        [$k4] = $this->web($super, 'GET', '/notifikasi');
        $pt->forceFill(['is_active' => false])->save();
        [$k5] = $this->web($hr, 'GET', '/akun/profil');
        $pt->forceFill(['is_active' => true])->save();
        $this->cek($k1 === 302 && $k2 === 200 && $k3 === 402 && ($super === null || $k4 === 302) && in_array($k5, [302, 403], true),
            '5.1 Tanpa login ke halaman login; ustadz (peran lain) bisa membuka profil, chat terkunci karena TPQ belum berlangganan; superadmin dialihkan; lembaga nonaktif 403',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");
    }

    private function gambar(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c6');
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function berkasTeks(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c6');
        file_put_contents($p, 'ini bukan gambar');

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c6-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C6',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c6-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c6'),
        ])->save();

        return $u->fresh();
    }

    /** @return array{0: int, 1: string, 2: string, 3: ?int, 4: string} status, isi, alamat redirect, id pengguna, content-type */
    private function web(?User $u, string $metode, string $url, array $isi = [], array $files = [], string $terima = 'text/html'): array
    {
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');
        app('session.store')->flush();
        if ($u) {
            app('auth')->guard('web')->setUser($u->fresh());
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $files,
            ['HTTP_ACCEPT' => $terima, 'REMOTE_ADDR' => '10.9.8.6', 'HTTP_REFERER' => url('/akun/profil')]));
        $masuk = app('auth')->guard('web')->id();
        if ($res->getStatusCode() >= 500) {
            $ex = $res->exception ?? null;
            $this->galatTerakhir = $ex ? (class_basename($ex) . ': ' . mb_substr($ex->getMessage(), 0, 300) . ' @ ' . basename($ex->getFile()) . ':' . $ex->getLine()) : 'error 500';
        }
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $isiRes = $res instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? (string) file_get_contents($res->getFile()->getPathname()) : (string) $res->getContent();

        return [$res->getStatusCode(), $isiRes, (string) $res->headers->get('Location', ''), $masuk ? (int) $masuk : null, (string) $res->headers->get('Content-Type', '')];
    }

    /** @return array<int, string> */
    private function kunciGalat(): array
    {
        $e = app('session.store')->get('errors');

        return $e ? array_keys($e->getBag('default')->toArray()) : [];
    }

    private function hitungData(): array
    {
        $hasil = [];
        foreach (self::HITUNG as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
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
