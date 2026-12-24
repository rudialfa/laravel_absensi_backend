<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolRfidController as ApiKartu;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Models\School\RfidCard;
use App\Models\School\Student;
use App\Models\User;
use App\Support\Web\Spreadsheet;
use Illuminate\Http\Request;

/**
 * W4: kartu RFID siswa & pegawai - daftar, pasang cepat (NIS + tap kartu), nonaktifkan (hilang / rusak / nonaktif), Excel.
 * Kartu pegawai dipasang dari halaman guru & staf (tahap W8).
 */
class CardController extends Controller
{
    use PakaiApiSekolah;

    public const STATUS = ['aktif' => 'Aktif', 'hilang' => 'Hilang', 'rusak' => 'Rusak', 'nonaktif' => 'Nonaktif', 'semua' => 'Semua'];

    private function cari(Request $request)
    {
        $status = $request->query('status', 'aktif');
        $q = trim((string) $request->query('q', ''));
        $jenis = (string) $request->query('jenis', '');
        $uid = strtoupper(preg_replace('/[\s:\-]+/', '', $q));

        return RfidCard::query()
            ->with(['cardable' => fn ($m) => $m->morphWith([Student::class => ['currentClass:id,name']])])
            ->when($status !== 'semua', fn ($w) => $w->where('status', array_key_exists($status, self::STATUS) ? $status : 'aktif'))
            ->when($jenis === 'siswa', fn ($w) => $w->where('cardable_type', (new Student())->getMorphClass()))
            ->when($jenis === 'pegawai', fn ($w) => $w->where('cardable_type', (new User())->getMorphClass()))
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q, $uid) {
                if ($uid !== '' && ctype_xdigit($uid)) {
                    $x->where('uid', 'like', "%{$uid}%");
                }
                $x->orWhereHasMorph('cardable', [Student::class, User::class], fn ($p) => $p->where('name', 'like', "%{$q}%"));
                $x->orWhereHasMorph('cardable', [Student::class], fn ($p) => $p->where('nis', $q));
            }))
            ->orderByDesc('id');
    }

    public function index(Request $request)
    {
        return view('pages.school.cards.index', [
            'rows'       => $this->cari($request)->paginate(30)->withQueryString(),
            'aktif'      => RfidCard::whereNotNull('active_uid')->count(),
            'tanpaKartu' => Student::where('status', 'aktif')->whereDoesntHave('activeCard')->count(),
            'ubah'       => $this->bolehUbah($request),
        ]);
    }

    public function export(Request $request)
    {
        $rows = $this->cari($request)->get();

        return \App\Support\Pdf\PdfTabel::unduh('kartu_rfid_' . now()->format('Ymd'), 'Kartu RFID',
            ['UID', 'Status', 'Pemegang', 'Jenis', 'NIS / email', 'Kelas', 'Dipasang', 'Dinonaktifkan', 'Alasan'],
            $rows->map(fn (RfidCard $k) => [
                $k->uid, $k->status, $k->cardable?->name ?? '(terhapus)', $k->cardable instanceof Student ? 'siswa' : 'pegawai',
                $k->cardable instanceof Student ? $k->cardable->nis : (string) $k->cardable?->email,
                $k->cardable instanceof Student ? ($k->cardable->currentClass?->name ?? '') : '',
                $k->issued_at?->format('d/m/Y H:i') ?? '', $k->deactivated_at?->format('d/m/Y H:i') ?? '', (string) $k->deactivated_reason,
            ]));
    }

    /** Pasang cepat: ketik NIS, lalu tempel kartu ke pembaca USB (pembaca mengetik UID). */
    public function assign(Request $request)
    {
        $this->hanyaAdmin($request);
        $data = $request->validate(['nis' => 'required|string|max:30', 'uid' => 'required|string|max:32']);
        $s = Student::where('nis', trim($data['nis']))->first();
        if (! $s) {
            return back()->withInput()->with('error', "Siswa dengan NIS {$data['nis']} tidak ditemukan.");
        }
        $hasil = $this->api($request, ApiKartu::class, 'assignStudent', ['studentId' => $s->id]);
        if ($hasil['ok']) {
            return redirect()->route('school.web.cards.index')->with('success', $this->pesanApi($hasil, 'Kartu dipasang.') . ' (UID ' . ($hasil['body']['data']['uid'] ?? '') . ')');
        }

        return back()->withInput()->with('error', $this->pesanApi($hasil, 'Kartu gagal dipasang.'));
    }

    public function deactivate(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiKartu::class, 'deactivate', ['id' => $id]), url()->previous(route('school.web.cards.index')));
    }
}
