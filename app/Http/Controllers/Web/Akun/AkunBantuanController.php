<?php

namespace App\Http\Controllers\Web\Akun;

use App\Http\Controllers\Api\Public\HelpArticleController;
use App\Http\Controllers\Api\Public\SupportTicketController;
use App\Http\Controllers\Controller;
use App\Models\AppPolicy;
use App\Models\HelpArticle;
use App\Models\SupportTicket;
use App\Support\HelpCenterFormat;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/**
 * C6: pusat bantuan di web — artikel bantuan, kebijakan, tiket bantuan ke tim (dibalas superadmin).
 * Simpan tiket & balasan memakai SupportTicketController API yang sama dengan aplikasi HP (batas 5 tiket aktif, lampiran gambar).
 */
class AkunBantuanController extends Controller
{
    public const STATUS = ['open' => ['Terbuka', 'warning'], 'in_progress' => ['Diproses', 'info'], 'resolved' => ['Selesai', 'success'], 'closed' => ['Ditutup', 'secondary']];

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $kat = (string) $request->query('kategori', '');
        $artikel = HelpArticle::where('is_published', true)
            ->when($kat !== '', fn ($x) => $x->where('category', $kat))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('title', 'like', "%{$q}%")->orWhere('content', 'like', "%{$q}%")->orWhere('category', 'like', "%{$q}%")))
            ->orderBy('category')->orderBy('sort_order')->orderBy('id')->paginate(20)->withQueryString();

        return view('pages.akun.bantuan', [
            'artikel' => $artikel, 'q' => $q, 'kat' => $kat,
            'kategori' => HelpArticle::where('is_published', true)->distinct()->orderBy('category')->pluck('category'),
            'kebijakan' => AppPolicy::where('is_active', true)->get(['type', 'title'])->unique('type'),
            'tiketAktif' => SupportTicket::where('user_id', $request->user()->id)->whereIn('status', ['open', 'in_progress'])->count(),
        ]);
    }

    public function article(int $id)
    {
        $h = ApiBridge::json(fn () => app()->call([app(HelpArticleController::class), 'show'], ['id' => $id])); // view_count bertambah, sama dengan aplikasi
        abort_unless($h['ok'], 404);
        $a = HelpArticle::where('is_published', true)->findOrFail($id);

        return view('pages.akun.bantuan-artikel', [
            'a' => $a,
            'terkait' => HelpArticle::where('is_published', true)->where('category', $a->category)->where('id', '!=', $a->id)->orderBy('sort_order')->limit(5)->get(['id', 'title']),
        ]);
    }

    public function policy(string $type)
    {
        $p = AppPolicy::where('type', $type)->where('is_active', true)->latest('published_at')->first();
        abort_unless($p, 404);

        return view('pages.akun.bantuan-kebijakan', ['p' => $p]);
    }

    public function tickets(Request $request)
    {
        $tiket = SupportTicket::where('user_id', $request->user()->id)->withCount(['publicReplies as balasan'])
            ->orderByRaw("FIELD(status, 'in_progress', 'open', 'resolved', 'closed')")->latest('updated_at')->paginate(20);

        return view('pages.akun.tiket-list', ['tiket' => $tiket, 'status' => self::STATUS]);
    }

    public function ticketCreate()
    {
        return view('pages.akun.tiket-baru', ['kategori' => HelpCenterFormat::TICKET_CATEGORIES, 'prioritas' => HelpCenterFormat::TICKET_PRIORITIES]);
    }

    public function ticketStore(Request $request)
    {
        $h = ApiBridge::json(fn () => app()->call([app(SupportTicketController::class), 'store']));
        if (! $h['ok']) {
            return back()->withInput()->with('error', ApiBridge::pesan($h, 'Tiket gagal dikirim.'));
        }
        $t = SupportTicket::where('user_id', $request->user()->id)->latest('id')->first();

        return redirect()->route('akun.tickets.show', $t->id)->with('success', ApiBridge::pesan($h, 'Tiket terkirim.'));
    }

    public function ticketShow(Request $request, int $id)
    {
        $t = SupportTicket::where('user_id', $request->user()->id)->findOrFail($id);

        return view('pages.akun.tiket-detail', [
            't' => $t, 'nomor' => HelpCenterFormat::ticketNumber($t), 'status' => self::STATUS,
            'balasan' => $t->publicReplies()->with('user:id,name')->oldest()->get(),
            'kategori' => HelpCenterFormat::TICKET_CATEGORIES, 'prioritas' => HelpCenterFormat::TICKET_PRIORITIES,
        ]);
    }

    public function ticketReply(Request $request, int $id)
    {
        $request->validate([
            'message' => 'required_without:lampiran|nullable|string|max:5000',
            'lampiran' => 'nullable|image|mimes:jpg,jpeg,png|max:3072',
        ], ['message.required_without' => 'Tulis balasan atau lampirkan gambar.', 'lampiran.max' => 'Lampiran maksimal 3 MB.', 'lampiran.mimes' => 'Lampiran harus JPG atau PNG.']);
        $isi = ['message' => $request->input('message')];
        if ($f = $request->file('lampiran')) {
            $isi['attachment_base64'] = 'data:' . $f->getMimeType() . ';base64,' . base64_encode((string) file_get_contents($f->getRealPath()));
        }
        $request->replace($isi);
        $h = ApiBridge::json(fn () => app()->call([app(SupportTicketController::class), 'reply'], ['id' => $id]));
        abort_if(($h['code'] ?? 200) === 404, 404);

        return redirect()->route('akun.tickets.show', $id)->with($h['ok'] ? 'success' : 'error', ApiBridge::pesan($h, $h['ok'] ? 'Balasan terkirim.' : 'Balasan gagal dikirim.'));
    }
}
