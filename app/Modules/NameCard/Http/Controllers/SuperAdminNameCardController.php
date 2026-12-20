<?php

namespace App\Modules\NameCard\Http\Controllers;

use App\Models\Company;
use App\Models\SubscriptionInvoice;
use App\Modules\NameCard\Models\CardDesign;
use App\Modules\NameCard\Models\CardPackage;
use App\Modules\NameCard\Models\CardPackagePrice;
use App\Modules\NameCard\Models\CardTemplate;
use App\Modules\NameCard\Models\EmployeeCard;
use App\Modules\NameCard\Services\NameCardBilling;
use App\Modules\NameCard\Services\TemplateAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** H2: halaman superadmin kartu nama: paket per perusahaan, harga paket, ringkasan penjualan. */
class SuperAdminNameCardController
{
    public function __construct(private TemplateAccess $access) {}

    public function index(Request $request)
    {
        $cari = trim((string) $request->query('q', ''));
        $paket = (string) $request->query('paket', '');

        $companies = Company::where('type', 'company')
            ->when($cari !== '', fn ($q) => $q->where('name', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $cari) . '%'))
            ->when(in_array($paket, ['basic', 'premium'], true), fn ($q) => $q->whereIn('id', CardPackage::where('package', $paket)->select('company_id')))
            ->when($paket === 'free', fn ($q) => $q->whereNotIn('id', CardPackage::select('company_id')))
            ->orderBy('name')->paginate(25)->withQueryString();

        $ids = $companies->pluck('id');
        $active = CardTemplate::where('is_active', true)->get();

        return view('namecard::superadmin.index', [
            'companies' => $companies,
            'packages' => CardPackage::with(['invoice', 'grantedBy'])->whereIn('company_id', $ids)->get()->keyBy('company_id'),
            'designs' => CardDesign::whereIn('company_id', $ids)->selectRaw('company_id, count(*) n')->groupBy('company_id')->pluck('n', 'company_id'),
            'cards' => EmployeeCard::whereIn('company_id', $ids)->where('active', 1)->selectRaw('company_id, count(*) n')->groupBy('company_id')->pluck('n', 'company_id'),
            'prices' => CardPackagePrice::whereIn('package', ['basic', 'premium'])->get()->keyBy('package'),
            'summary' => [
                'basic' => CardPackage::where('package', 'basic')->count(),
                'premium' => CardPackage::where('package', 'premium')->count(),
                'paid' => (float) SubscriptionInvoice::where('purpose', NameCardBilling::PURPOSE)->where('status', 'paid')->sum('total_amount'),
                'pending' => SubscriptionInvoice::where('purpose', NameCardBilling::PURPOSE)->where('status', 'pending')->count(),
            ],
            'templateCounts' => [
                'free' => $active->where('tier', 'free')->count(),
                'basic' => $active->where('tier', 'basic')->count(),
                'premium' => $active->count(),
            ],
            'cari' => $cari,
            'paket' => $paket,
        ]);
    }

    public function prices(Request $request)
    {
        $data = $request->validate([
            'basic_price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'premium_price' => ['required', 'integer', 'min:0', 'max:100000000'],
        ], [], ['basic_price' => 'harga Basic', 'premium_price' => 'harga Premium']);

        foreach (['basic', 'premium'] as $p) {
            CardPackagePrice::updateOrCreate(['package' => $p], ['price' => $data["{$p}_price"], 'is_active' => $request->boolean("{$p}_active")]);
        }

        return redirect()->route('superadmin.namecard.index')->with('success', 'Harga paket kartu nama disimpan. Tagihan yang sudah terbit tidak berubah.');
    }

    /** Atur paket perusahaan secara manual (hadiah, koreksi, atau kembali ke Gratis). Wajib catatan. */
    public function setPackage(Request $request, int $company)
    {
        $c = Company::where('type', 'company')->findOrFail($company);
        $data = $request->validate([
            'package' => ['required', Rule::in(TemplateAccess::PACKAGES)],
            'note' => ['required', 'string', 'max:255'],
        ], [], ['package' => 'paket', 'note' => 'catatan']);

        $this->access->set((int) $c->id, $data['package'], (int) $request->user()->id, $data['note']);

        return redirect()->back()->with('success', "Paket kartu nama {$c->name}: " . config("namecard.packages.{$data['package']}.name") . '.');
    }

    /** Buka editor kartu nama perusahaan ini sebagai superadmin. */
    public function open(Request $request, int $company)
    {
        $c = Company::where('type', 'company')->findOrFail($company);
        $request->session()->put('namecard.company_id', (int) $c->id);

        return redirect()->route('namecard.index');
    }
}
