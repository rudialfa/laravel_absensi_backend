<?php

namespace App\Http\Controllers\Web\Akun;

use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/** C6: kotak masuk notifikasi di web — data & aksi sama dengan aplikasi HP (NotificationController). */
class AkunNotifikasiController extends Controller
{
    public function index(Request $request)
    {
        $q = AppNotification::where('user_id', $request->user()->id)
            ->when($request->query('kategori'), fn ($q, $k) => $q->where('category', $k))
            ->when($request->boolean('belum'), fn ($q) => $q->whereNull('read_at'));
        $daftar = $q->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString();
        $kategori = AppNotification::where('user_id', $request->user()->id)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');

        return view('pages.akun.notifikasi', ['daftar' => $daftar, 'kategori' => $kategori]);
    }

    public function open(Request $request, int $id)
    {
        $h = ApiBridge::json(fn () => app()->call([app(NotificationController::class), 'markRead'], ['id' => $id]));
        $n = (array) ($h['body']['data'] ?? []);
        $conv = (int) (((array) ($n['data'] ?? []))['conversation_id'] ?? 0);
        if (($n['category'] ?? '') === 'chat' && $conv > 0) {
            return redirect()->route('akun.chat.room', $conv);
        }

        return redirect()->route('akun.notifications');
    }

    public function readAll(Request $request)
    {
        $h = ApiBridge::json(fn () => app()->call([app(NotificationController::class), 'markAllRead']));

        return back()->with('success', ApiBridge::pesan($h, 'Semua notifikasi ditandai dibaca.'));
    }

    public function destroy(int $id)
    {
        ApiBridge::json(fn () => app()->call([app(NotificationController::class), 'destroy'], ['id' => $id]));

        return back()->with('success', 'Notifikasi dihapus.');
    }
}
