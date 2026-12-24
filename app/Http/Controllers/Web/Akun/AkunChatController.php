<?php

namespace App\Http\Controllers\Web\Akun;

use App\Http\Controllers\Api\ChatMessage\ChatController;
use App\Http\Controllers\Controller;
use App\Support\Web\ApiBridge;
use App\Support\Web\Langganan;
use Illuminate\Http\Request;

/**
 * C6: chat di web — memakai ChatController API yang SAMA dengan aplikasi HP (pesan, gambar / video, edit 15 menit,
 * hapus untuk semua 1 jam, tanda dibaca, notifikasi HP ke lawan bicara). Pesan baru dimuat otomatis tiap 5 detik.
 * Chat dikunci bila langganan lembaga habis (sama dengan API).
 */
class AkunChatController extends Controller
{
    private function api(string $metode, array $arg = []): array
    {
        return ApiBridge::json(fn () => app()->call([app(ChatController::class), $metode], $arg));
    }

    private function terkunci(Request $request)
    {
        $c = $request->user()->company;
        if ($c && in_array($c->type, Langganan::JENIS, true) && ! Langganan::aktif($c)) {
            return response()->view('pages.tenant.locked', [
                'judul' => 'Langganan berakhir',
                'pesan' => 'Chat ' . $c->name . ' terkunci karena langganan sudah berakhir. Data tetap aman; penanggung jawab lembaga bisa memperpanjang lewat menu Langganan.',
            ], 402);
        }

        return null;
    }

    public function index(Request $request)
    {
        if ($t = $this->terkunci($request)) {
            return $t;
        }
        $h = $this->api('conversations');

        return view('pages.akun.chat-list', ['daftar' => $h['body']['data'] ?? []]);
    }

    public function baru(Request $request)
    {
        if ($t = $this->terkunci($request)) {
            return $t;
        }
        $request->merge(['search' => trim((string) $request->query('q', ''))]);

        return view('pages.akun.chat-new', ['orang' => $this->api('listUsers')['body']['data'] ?? [], 'q' => $request->query('q', '')]);
    }

    public function buka(Request $request)
    {
        if ($t = $this->terkunci($request)) {
            return $t;
        }
        $request->validate(['target_user_id' => 'required|integer']);
        $h = $this->api('openConversation');
        $id = (int) ($h['body']['data']['conversation_id'] ?? 0);

        return $h['ok'] && $id ? redirect()->route('akun.chat.room', $id)
            : redirect()->route('akun.chat.new')->with('error', ApiBridge::pesan($h, 'Percakapan tidak bisa dibuka.'));
    }

    public function room(Request $request, int $id)
    {
        if ($t = $this->terkunci($request)) {
            return $t;
        }
        $percakapan = collect($this->api('conversations')['body']['data'] ?? [])->firstWhere('id', $id);
        $h = $this->api('messages', ['conversationId' => $id]); // sekaligus menandai pesan lawan bicara sudah dibaca
        abort_unless($h['ok'], 404);

        return view('pages.akun.chat-room', [
            'id' => $id, 'pesan' => $h['body']['data'] ?? [], 'meta' => $h['body']['meta'] ?? [],
            'lawan' => $percakapan['other_user'] ?? $this->lawanDari($h['body']['data'] ?? [], $request->user()->id),
        ]);
    }

    public function poll(Request $request, int $id)
    {
        if ($this->terkunci($request)) {
            return response()->json(['ok' => false], 402);
        }
        $request->query->remove('page');
        $h = $this->api('messages', ['conversationId' => $id]);
        if (! $h['ok']) {
            return response()->json(['ok' => false], 404);
        }
        $pesan = $h['body']['data'] ?? [];

        return response()->json([
            'ok' => true,
            'kunci' => md5(json_encode(array_map(fn ($m) => [$m['id'], $m['body'], $m['is_read'], $m['is_deleted'], $m['is_edited']], $pesan))),
            'html' => view('pages.akun._chat-pesan', ['pesan' => $pesan, 'id' => $id])->render(),
        ]);
    }

    public function send(Request $request, int $id)
    {
        if ($t = $this->terkunci($request)) {
            return $t;
        }
        $request->validate([
            'body' => 'nullable|string|max:5000',
            'files' => 'nullable|array|max:10',
            'files.*' => 'file|max:102400|mimes:jpg,jpeg,png,gif,webp,mp4,mov,avi,mkv,3gp',
        ], ['files.*.mimes' => 'Lampiran harus gambar atau video.', 'files.*.max' => 'Ukuran lampiran maksimal 100 MB.']);
        $h = $this->api('sendMessage', ['conversationId' => $id]);
        if ($request->expectsJson()) {
            return response()->json(['ok' => $h['ok'], 'pesan' => ApiBridge::pesan($h, $h['ok'] ? 'Terkirim.' : 'Pesan gagal dikirim.')], $h['ok'] ? 200 : 422);
        }

        return redirect()->route('akun.chat.room', $id)->with($h['ok'] ? 'success' : 'error', $h['ok'] ? null : $this->galat($h, 'Pesan gagal dikirim.'));
    }

    public function edit(Request $request, int $id)
    {
        $request->validate(['body' => 'required|string|max:5000']);
        $h = $this->api('editMessage', ['messageId' => $id]);
        $conv = (int) ($h['body']['data']['conversation_id'] ?? $request->input('percakapan'));

        return redirect()->route('akun.chat.room', $conv)->with($h['ok'] ? 'success' : 'error', $h['ok'] ? 'Pesan diedit.' : $this->galat($h, 'Pesan gagal diedit.'));
    }

    public function hapus(Request $request, int $id)
    {
        $request->merge(['delete_for_everyone' => $request->boolean('semua')]);
        $h = $this->api('deleteMessage', ['messageId' => $id]);

        return redirect()->route('akun.chat.room', (int) $request->input('percakapan'))
            ->with($h['ok'] ? 'success' : 'error', ApiBridge::pesan($h, $h['ok'] ? 'Pesan dihapus.' : 'Pesan gagal dihapus.'));
    }

    private function galat(array $h, string $bawaan): string
    {
        $e = $h['body']['errors'] ?? null;

        return is_array($e) && $e ? (string) collect($e)->flatten()->first() : ApiBridge::pesan($h, $bawaan);
    }

    private function lawanDari(array $pesan, int $saya): ?array
    {
        foreach ($pesan as $m) {
            if (! ($m['is_mine'] ?? false) && ! empty($m['sender'])) {
                return $m['sender'];
            }
        }

        return null;
    }
}
