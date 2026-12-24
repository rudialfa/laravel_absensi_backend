<?php

namespace App\Console\Commands;

use App\Events\NewChatMessage;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Company;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap C1: chat tetap berhasil walaupun server real-time (reverb) mati.
 *
 *   php artisan company:test-c1        (target: "Gagal: 0")
 *
 * Siaran real-time sengaja dibuat GAGAL selama uji. Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC1 extends Command
{
    protected $signature = 'company:test-c1';

    protected $description = 'Tahap C1: uji chat saat reverb mati (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'chat_conversations', 'chat_messages', 'chat_message_reads', 'app_notifications', 'jobs', 'audit_logs'];

    private int $lulus = 0;
    private int $panggilNotif = 0;
    private bool $notifGagal = false;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C1: chat saat reverb mati ===');
        $this->line('Siaran real-time sengaja dibuat gagal. Semua data uji dibatalkan di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $kode = (string) @file_get_contents(app_path('Http/Controllers/Api/ChatMessage/ChatController.php'));
        $this->cek(str_contains($kode, 'function siarkan(') && !preg_match('/^\s*broadcast\(/m', $kode), 'ChatController memakai siaran aman (tidak ada broadcast() langsung)');
        $this->cek(!str_contains($kode, "'Gagal mengirim pesan: ' . \$e->getMessage()"), 'Pesan error tidak lagi membocorkan detail server');
        $rute = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();
        $this->cek(in_array('api/chat/conversations/{id}/messages', $rute, true) && in_array('api/chat/messages/{id}', $rute, true), 'Route chat terdaftar');
        $this->cek(Schema::hasTable('chat_messages') && Schema::hasTable('chat_message_reads'), 'Tabel chat ada');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $asli = [config('broadcasting.default'), config('cache.default'), config('cache.limiter')];
        $langganan = \App\Http\Middleware\CheckSubscription::class;
        $adaLangganan = class_exists($langganan);

        $mgr = app(BroadcastManager::class);
        $mgr->extend('gagal_uji_c1', fn () => new class extends Broadcaster {
            public function auth($request) { return true; }
            public function validAuthenticationResponse($request, $result) { return true; }
            public function broadcast(array $channels, $event, array $payload = []) { throw new BroadcastException('Pusher error: error code: 502 (uji C1)'); }
        });
        config(['broadcasting.connections.gagal_uji_c1' => ['driver' => 'gagal_uji_c1'], 'broadcasting.default' => 'gagal_uji_c1',
            'cache.default' => 'array', 'cache.limiter' => 'array']);
        if ($adaLangganan) {
            // langganan bukan bagian uji ini: lewati pemeriksaannya hanya selama uji
            app()->instance($langganan, new class { public function handle($r, $n, ...$x) { return $n($r); } });
        }

        // notifikasi HP tidak dikirim sungguhan selama uji (dicatat saja; bisa dibuat gagal)
        $notifKelas = \App\Services\NotificationService::class;
        $palsuNotif = class_exists(\Mockery::class) && class_exists($notifKelas);
        if ($palsuNotif) {
            $m = \Mockery::mock($notifKelas)->shouldIgnoreMissing();
            $m->shouldReceive('sendLater')->andReturnUsing(function () {
                $this->panggilNotif++;
                if ($this->notifGagal) {
                    throw new \RuntimeException('FCM mati (uji C1)');
                }

                return null;
            });
            app()->instance($notifKelas, $m);
        } else {
            $this->line('  (Mockery tidak ada: uji notifikasi gagal dilewati)');
        }

        DB::beginTransaction();
        try {
            $this->skenario($palsuNotif);
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::rollBack();
            app('auth')->forgetGuards();
            config(['broadcasting.default' => $asli[0], 'cache.default' => $asli[1], 'cache.limiter' => $asli[2]]);
            if (method_exists($mgr, 'purge')) {
                $mgr->purge('gagal_uji_c1');
            }
            if ($adaLangganan) {
                app()->forgetInstance($langganan);
            }
            if ($palsuNotif) {
                app()->forgetInstance($notifKelas);
                \Mockery::close();
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    private function skenario(bool $palsuNotif): void
    {
        $c = $this->lembaga('UJI C1 PT Chat');
        $a = $this->buatUser($c->id, 'employee', 'Karyawan A C1');
        $b = $this->buatUser($c->id, 'employee', 'Karyawan B C1');
        $lain = $this->buatUser($this->lembaga('UJI C1 PT Lain')->id, 'employee', 'Karyawan PT Lain C1');

        $this->line('<comment>-- 1. Reverb dibuat mati --</comment>');
        $conv = ChatConversation::getOrCreate($c->id, $a->id, $b->id);
        $kontrol = ChatMessage::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'body' => 'kontrol']);
        $gagalSiar = false;
        try {
            $p = broadcast(new NewChatMessage($kontrol));
            unset($p);
        } catch (Throwable $e) {
            $gagalSiar = str_contains($e->getMessage(), 'uji C1');
        }
        $this->cek($gagalSiar, 'Kontrol: siaran langsung memang gagal (sama seperti error 502 di server)');
        $kontrol->delete();

        $this->line('<comment>-- 2. Chat tetap jalan --</comment>');
        [$k, $j] = $this->http($a, 'POST', '/api/chat/conversations', ['target_user_id' => $b->id]);
        $this->cek($k === 200 && (int) ($j['data']['conversation_id'] ?? 0) === $conv->id, 'Buka percakapan', "HTTP {$k}");

        [$k, $j] = $this->http($a, 'POST', "/api/chat/conversations/{$conv->id}/messages", ['body' => 'Halo uji C1']);
        $idPesan = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['success'] ?? false) === true, 'Kirim pesan berhasil (201) walau reverb mati', "HTTP {$k} " . ($j['message'] ?? ''));
        $this->cek(ChatMessage::where('conversation_id', $conv->id)->where('body', 'Halo uji C1')->count() === 1, 'Pesan tersimpan tepat 1 kali');
        $this->cek((int) ChatConversation::find($conv->id)->last_message_id === $idPesan, 'Pesan terakhir di daftar chat ikut diperbarui');

        [$k, $j] = $this->http($b, 'GET', "/api/chat/conversations/{$conv->id}/messages");
        $badan = collect($j['data'] ?? [])->pluck('body')->all();
        $this->cek($k === 200 && in_array('Halo uji C1', $badan, true), 'Lawan bicara bisa membuka chat & melihat pesan (sebelumnya error 500)', "HTTP {$k}");
        $this->cek(DB::table('chat_message_reads')->where('message_id', $idPesan)->where('user_id', $b->id)->exists(), 'Tanda sudah dibaca tetap tersimpan');

        [$k, $j] = $this->http($a, 'POST', "/api/chat/conversations/{$conv->id}/read");
        $this->cek($k === 200, 'Tandai dibaca (manual) berhasil', "HTTP {$k}");

        [$k, $j] = $this->http($a, 'GET', '/api/chat/conversations');
        $baris = collect($j['data'] ?? [])->firstWhere('id', $conv->id);
        $this->cek($k === 200 && $baris && ($baris['last_message']['body'] ?? null) === 'Halo uji C1', 'Daftar chat menampilkan pesan terakhir', "HTTP {$k}");

        [$k, $j] = $this->http($a, 'PUT', "/api/chat/messages/{$idPesan}", ['body' => 'Halo uji C1 (diedit)']);
        $this->cek($k === 200 && ChatMessage::find($idPesan)->body === 'Halo uji C1 (diedit)', 'Edit pesan berhasil', "HTTP {$k}");

        [$k, $j] = $this->http($a, 'DELETE', "/api/chat/messages/{$idPesan}", ['delete_for_everyone' => true]);
        $this->cek($k === 200 && ChatMessage::find($idPesan)->deleted_for_everyone_at !== null, 'Hapus untuk semua berhasil walau reverb mati', "HTTP {$k}");

        if ($palsuNotif) {
            $this->cek($this->panggilNotif >= 1, 'Notifikasi HP ke lawan bicara tetap dipanggil', "dipanggil {$this->panggilNotif}x");
            $this->notifGagal = true;
            [$k, $j] = $this->http($a, 'POST', "/api/chat/conversations/{$conv->id}/messages", ['body' => 'Notif mati C1']);
            $this->notifGagal = false;
            $this->cek($k === 201 && ChatMessage::where('body', 'Notif mati C1')->count() === 1, 'Kirim pesan tetap berhasil walau notifikasi HP gagal', "HTTP {$k} " . ($j['message'] ?? ''));
        }

        $this->line('<comment>-- 3. Keamanan tetap --</comment>');
        [$k] = $this->http($lain, 'POST', "/api/chat/conversations/{$conv->id}/messages", ['body' => 'menyusup']);
        $this->cek($k === 404 && !ChatMessage::where('body', 'menyusup')->exists(), 'Karyawan perusahaan lain tidak bisa mengirim ke percakapan ini', "HTTP {$k}");
        [$k] = $this->http($a, 'POST', "/api/chat/conversations/{$conv->id}/messages", ['body' => '']);
        $this->cek($k === 422, 'Pesan kosong ditolak (422)', "HTTP {$k}");
        [$k] = $this->http(null, 'POST', "/api/chat/conversations/{$conv->id}/messages", ['body' => 'tanpa login']);
        $this->cek($k === 401, 'Tanpa login ditolak (401)', "HTTP {$k}");
    }

    private function lembaga(string $nama): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c1-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C1',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => 'company', 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c1-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c1'),
        ])->save();

        return $u->fresh();
    }

    /** @return array{0: int, 1: array} */
    private function http(?User $u, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.5'];
        if ($u) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . ($this->token[$u->id] ??= $u->createToken('uji-c1')->plainTextToken);
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [], $server));
        Cache::store('array')->flush();
        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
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
