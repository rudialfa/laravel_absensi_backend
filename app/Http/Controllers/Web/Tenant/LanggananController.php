<?php

namespace App\Http\Controllers\Web\Tenant;

use App\Http\Controllers\Api\Payment\SubscriptionController;
use App\Http\Controllers\Api\Payment\SubscriptionQrisController;
use App\Http\Controllers\Controller;
use App\Models\CompanySubscription;
use App\Models\SubscriptionPlan;
use App\Support\Web\ApiBridge;
use App\Support\Web\Langganan;
use App\Support\Web\TenantHome;
use Illuminate\Http\Request;

/**
 * C4: halaman Langganan & Tagihan di web — memakai controller API yang SAMA dengan aplikasi HP
 * (status, masa coba, pilih paket, Virtual Account, QRIS, cek pembayaran). Hanya penanggung jawab billing yang bisa membayar.
 */
class LanggananController extends Controller
{
    private function api(string $kelas, string $metode, array $isi = []): array
    {
        if ($isi) {
            request()->merge($isi);
        }

        return ApiBridge::json(fn () => app()->call([app($kelas), $metode]));
    }

    public function index(Request $request)
    {
        $u = $request->user();
        if ($u->role === 'superadmin') {
            return redirect()->route('superadmin.dashboard');
        }
        abort_unless($u->company, 403, 'Akun belum terhubung ke lembaga.');

        $status = $this->api(SubscriptionController::class, 'status')['body']['data'] ?? [];
        $penagih = (bool) ($status['is_billing_manager'] ?? Langganan::penagih($u));
        $paket = $penagih ? collect($this->api(SubscriptionController::class, 'plans')['body']['data'] ?? [])->where('is_free', false)->values() : collect();
        $riwayat = $penagih ? ($this->api(SubscriptionController::class, 'invoices')['body']['data']['data'] ?? []) : [];
        $bolehCoba = $penagih && ! CompanySubscription::where('company_id', $u->company_id)->where('has_used_trial', true)->exists()
            && SubscriptionPlan::where('is_free', true)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('company_type')->orWhere('company_type', $u->company->type))->exists();

        return view('pages.tenant.langganan', [
            'company' => $u->company, 'status' => $status, 'penagih' => $penagih, 'paket' => $paket, 'riwayat' => array_slice((array) $riwayat, 0, 10),
            'bolehCoba' => $bolehCoba, 'aktif' => (bool) ($status['is_active'] ?? false), 'tagihan' => $status['pending_invoice'] ?? null,
            'rumah' => TenantHome::rumah($u), 'bank' => Langganan::BANK,
        ]);
    }

    public function coba(Request $request)
    {
        $h = $this->api(SubscriptionController::class, 'startTrial');

        return $h['ok']
            ? redirect(TenantHome::rumah($request->user()))->with('success', 'Masa coba dimulai. Selamat memakai aplikasi!')
            : redirect()->route('langganan.index')->with('error', ApiBridge::pesan($h, 'Masa coba tidak bisa dimulai.'));
    }

    public function pilih(Request $request)
    {
        $d = $request->validate([
            'plan_slug' => 'required|string|max:255',
            'cara' => 'required|in:va,qris',
            'bank' => 'nullable|required_if:cara,va|in:' . implode(',', array_keys(Langganan::BANK)),
            'discount_code' => 'nullable|string|max:50',
        ], ['bank.required_if' => 'Pilih bank untuk Virtual Account.']);

        $h = $d['cara'] === 'qris' ? $this->api(SubscriptionQrisController::class, 'select') : $this->api(SubscriptionController::class, 'selectPlan');

        return redirect()->route('langganan.index')
            ->with($h['ok'] ? 'success' : 'error', ApiBridge::pesan($h, $h['ok'] ? 'Tagihan dibuat. Silakan bayar.' : 'Tagihan gagal dibuat.'));
    }

    public function qris(Request $request)
    {
        $h = $this->api(SubscriptionQrisController::class, 'pay', ['baru' => $request->boolean('baru')]);

        return redirect()->route('langganan.index')->with($h['ok'] ? 'success' : 'error', ApiBridge::pesan($h, $h['ok'] ? 'Kode QRIS siap.' : 'Kode QRIS gagal dibuat.'));
    }

    public function cek(Request $request)
    {
        $status = $this->api(SubscriptionController::class, 'status')['body']['data'] ?? [];
        $tagihan = $status['pending_invoice'] ?? null;
        if ($tagihan) {
            if (! empty($tagihan['qris'])) {
                $this->api(SubscriptionQrisController::class, 'check', ['invoice_number' => $tagihan['invoice_number']]);
            }
            if (! empty($tagihan['va'])) {
                $this->api(SubscriptionController::class, 'checkVa');
            }
        }

        $u = $request->user()->fresh();
        if (Langganan::aktif($u->company) && ! ($this->api(SubscriptionController::class, 'status')['body']['data']['pending_invoice'] ?? null)) {
            return redirect(TenantHome::rumah($u))->with('success', 'Pembayaran diterima. Langganan aktif.');
        }

        return redirect()->route('langganan.index')->with('info', 'Pembayaran belum masuk. Bila baru saja membayar, tunggu 1-2 menit lalu cek lagi.');
    }
}
