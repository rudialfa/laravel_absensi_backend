<?php

namespace App\Http\Controllers\Web\Faktur;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SubscriptionInvoice;
use App\Support\Faktur;
use Illuminate\Http\Request;

/**
 * C13: faktur pembelian PDF (hanya tagihan LUNAS).
 *   - lembaga   : penanggung jawab billing, hanya tagihan lembaganya   GET /langganan/faktur/{id}
 *   - superadmin: semua tagihan                                         GET /superadmin/invoices/{id}/faktur
 *   - kop faktur: diatur superadmin                                     GET|PUT /superadmin/kop-faktur
 */
class FakturController extends Controller
{
    public function lembaga(Request $request, int $id)
    {
        $u = $request->user();
        abort_unless($u->company && $u->isBillingManager(), 403, 'Faktur hanya bisa diunduh penanggung jawab billing lembaga.');
        $inv = SubscriptionInvoice::where('company_id', $u->company_id)->findOrFail($id);
        if (! Faktur::bolehDiunduh($inv)) {
            return redirect()->route('langganan.index')->with('error', 'Faktur hanya tersedia untuk tagihan yang sudah lunas.');
        }

        return Faktur::unduh($inv);
    }

    public function superadmin(int $id)
    {
        $inv = SubscriptionInvoice::findOrFail($id);
        if (! Faktur::bolehDiunduh($inv)) {
            return redirect()->route('superadmin.invoices.show', $id)->with('error', 'Faktur hanya tersedia untuk tagihan yang sudah lunas.');
        }

        return Faktur::unduh($inv);
    }

    public function kop()
    {
        return view('pages.superadmin.faktur.kop', [
            'm'          => Faktur::mentah(),
            'kop'        => Faktur::kop(),
            'kolom'      => Faktur::KOLOM,
            'logoUrl'    => Faktur::logoUrl(),
            'logoKhusus' => Faktur::logoKhusus(),
            'contoh'     => SubscriptionInvoice::where('status', 'paid')->latest('paid_at')->value('id'),
        ]);
    }

    public function kopSimpan(Request $request)
    {
        $aturan = ['logo' => 'nullable|file|mimes:png,jpg,jpeg|max:2048', 'hapus_logo' => 'nullable|boolean'];
        $label = ['logo' => 'logo faktur'];
        foreach (Faktur::KOLOM as $k => [$nama, $maks]) {
            $aturan[$k] = ['nullable', 'string', 'max:' . $maks] + ($k === 'faktur_email' ? [3 => 'email'] : []);
            $label[$k] = strtolower($nama);
        }
        $data = $request->validate($aturan, [], $label);

        $berubah = Faktur::simpan($data, $request->file('logo'), $request->boolean('hapus_logo'));
        if (! $berubah) {
            return redirect()->route('superadmin.faktur.kop')->with('success', 'Tidak ada perubahan.');
        }
        AuditLog::record('update_kop_faktur', null, 'Kop faktur diperbarui: ' . implode(', ', $berubah), ['after' => array_intersect_key(Faktur::mentah(), array_flip($berubah))]);

        return redirect()->route('superadmin.faktur.kop')->with('success', 'Kop faktur disimpan. Berlaku untuk semua faktur yang diunduh sesudah ini.');
    }
}
