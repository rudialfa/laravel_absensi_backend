<?php

namespace App\Modules\NameCard\Http\Controllers;

use App\Models\Company;
use App\Modules\NameCard\Contracts\CardData;
use App\Modules\NameCard\Models\CardDesign;
use App\Modules\NameCard\Models\CardTemplate;
use App\Modules\NameCard\Services\NameCardBilling;
use App\Modules\NameCard\Services\QrCardService;
use App\Modules\NameCard\Services\TemplateAccess;
use App\Modules\NameCard\Support\BlankDesign;
use App\Modules\NameCard\Support\CardStorage;
use App\Modules\NameCard\Support\DesignValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kartu nama perusahaan: galeri template, desain, editor, cetak, ganti QR.
 * HR mengelola perusahaannya sendiri sesuai paket. Superadmin memilih perusahaan dan bebas desain.
 */
class NameCardController
{
    public function __construct(
        private CardData $data,
        private TemplateAccess $access,
        private QrCardService $qr,
        private DesignValidator $validator,
    ) {}

    public function companies(Request $request)
    {
        abort_unless(self::isSuperAdmin($request), 403);

        return view('namecard::companies', ['companies' => $this->data->companies()]);
    }

    public function selectCompany(Request $request)
    {
        abort_unless(self::isSuperAdmin($request), 403);
        $data = $request->validate(['company_id' => ['required', 'integer', Rule::in(array_keys($this->data->companies()))]]);
        $request->session()->put('namecard.company_id', (int) $data['company_id']);

        return redirect()->route('namecard.index');
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);
        $superAdmin = self::isSuperAdmin($request);
        $package = $this->access->packageOf($companyId);

        return view('namecard::index', [
            'designs' => CardDesign::where('company_id', $companyId)->latest('updated_at')->get(),
            'templates' => CardTemplate::where('is_active', true)->orderBy('sort')->orderBy('id')->get(),
            'package' => $package,
            'open' => $superAdmin ? 'premium' : $package,
            'mode' => $this->mode($request, $companyId),
            'superAdmin' => $superAdmin,
            'access' => $this->access,
            'sample' => $this->sample($companyId),
            'pending' => $superAdmin ? null : app(NameCardBilling::class)->tertunda($companyId),
            'employeeCount' => count($this->data->employees($companyId)),
        ]);
    }

    /** Desain baru: salinan template, atau kartu kosong (khusus Premium). */
    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'template_id' => ['required_without:blank', 'nullable', 'integer'],
            'blank' => ['nullable', 'in:portrait,landscape'],
        ]);

        if (! empty($data['blank'])) {
            abort_unless($this->mode($request, $companyId) === 'bebas', 403, 'Desain dari kartu kosong tersedia di paket Premium.');
            $design = CardDesign::create([
                'company_id' => $companyId, 'name' => 'Desain baru', 'design' => BlankDesign::make($data['blank'] === 'landscape'),
            ]);

            return redirect()->route('namecard.edit', $design->id);
        }

        $template = CardTemplate::where('is_active', true)->findOrFail($data['template_id']);
        abort_unless(self::isSuperAdmin($request) || $this->access->canUse($companyId, $template), 403, 'Template ini tidak termasuk paket Anda.');

        $design = CardDesign::create([
            'company_id' => $companyId, 'card_template_id' => $template->id, 'name' => $template->name, 'design' => $template->design,
            'in_app' => ! CardDesign::where('company_id', $companyId)->exists(),
        ]);

        return redirect()->route('namecard.edit', $design->id);
    }

    public function edit(Request $request, int $design)
    {
        $companyId = $this->companyId($request);
        $model = $this->design($companyId, $design);

        return view('namecard::editor', [
            'title' => $model->name,
            'design' => $model->design,
            'sample' => $this->sample($companyId),
            'mode' => $this->mode($request, $companyId),
            'urls' => [
                'back' => route('namecard.index'),
                'save' => route('namecard.update', $model->id),
                'upload' => route('namecard.upload'),
                'print' => route('namecard.print', $model->id),
                'packages' => self::isSuperAdmin($request) ? null : route('namecard.packages'),
            ],
        ]);
    }

    public function update(Request $request, int $design)
    {
        $companyId = $this->companyId($request);
        $model = $this->design($companyId, $design);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'design' => ['required', 'array']]);

        $baru = match ($this->mode($request, $companyId)) {
            'bebas' => $this->validator->clean($data['design']),
            'isi' => $this->validator->mergeContent($model->design, $data['design']),
            default => $this->validator->mergeColors($model->design, $data['design']),
        };
        $model->update(['name' => $data['name'], 'design' => $baru]);

        return response()->json(['data' => ['id' => $model->id, 'design' => $baru, 'updated_at' => $model->updated_at->toIso8601String()]]);
    }

    /** Desain yang tampil di aplikasi HP karyawan. Satu per perusahaan. */
    public function useInApp(Request $request, int $design)
    {
        $companyId = $this->companyId($request);
        $model = $this->design($companyId, $design);

        DB::transaction(function () use ($companyId, $model) {
            CardDesign::where('company_id', $companyId)->where('in_app', true)->toBase()->update(['in_app' => false]);
            CardDesign::whereKey($model->id)->toBase()->update(['in_app' => true]);
        });

        return redirect()->route('namecard.index')->with('nc_ok', "Desain {$model->name} sekarang tampil di aplikasi HP karyawan.");
    }

    public function destroy(Request $request, int $design)
    {
        $model = $this->design($this->companyId($request), $design);
        $model->delete();

        return redirect()->route('namecard.index')->with('nc_ok', "Desain {$model->name} dihapus.");
    }

    public function upload(Request $request)
    {
        $companyId = $this->companyId($request);
        abort_if($this->mode($request, $companyId) === 'warna', 403, 'Unggah gambar tersedia di paket Basic dan Premium.');
        $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048']]);

        $path = $request->file('image')->store("name-card/{$companyId}", config('namecard.disk'));

        return response()->json(['data' => ['url' => CardStorage::url($path)]], 201);
    }

    public function print(Request $request, int $design)
    {
        $companyId = $this->companyId($request);
        $model = $this->design($companyId, $design);

        $employees = array_map(
            fn ($e) => $e + ['token' => $this->qr->forEmployee($companyId, $e['id'])->token],
            $this->data->employees($companyId),
        );

        return view('namecard::print', ['design' => $model, 'company' => $this->data->company($companyId), 'employees' => $employees]);
    }

    /** Kartu hilang: QR lama langsung tidak berlaku, QR baru dibuat. */
    public function replaceQr(Request $request, int $employee)
    {
        $companyId = $this->companyId($request);
        abort_unless($this->data->ownsEmployee($companyId, $employee), 404);

        return response()->json(['data' => ['token' => $this->qr->replace($companyId, $employee)->token]]);
    }

    // =================================================================

    public static function isSuperAdmin(Request $request): bool
    {
        $u = $request->user();

        return $u && $u->role === 'superadmin' && $u->company_id === null;
    }

    private function mode(Request $request, int $companyId): string
    {
        return self::isSuperAdmin($request) ? 'bebas' : $this->access->mode($companyId);
    }

    /** HR selalu perusahaannya sendiri. Superadmin memilih perusahaan dulu. */
    private function companyId(Request $request): int
    {
        if (self::isSuperAdmin($request)) {
            $id = (int) $request->session()->get('namecard.company_id');
            if ($id && Company::whereKey($id)->where('type', 'company')->exists()) {
                return $id;
            }
            abort($request->expectsJson()
                ? response()->json(['message' => 'Pilih perusahaan dulu.'], 409)
                : redirect()->route('namecard.companies'));
        }

        return self::companyOfManager($request) ?? abort(403, 'Halaman kartu nama khusus HR perusahaan.');
    }

    /** company_id milik HR perusahaan aktif (type company), atau null. */
    public static function companyOfManager(Request $request): ?int
    {
        $u = $request->user();
        if (! $u || ! $u->company_id || ! in_array($u->role, config('namecard.manager_roles', ['hr']), true)) {
            return null;
        }
        $c = $u->company;

        return $c && $c->type === 'company' && $c->is_active ? (int) $c->id : null;
    }

    private function design(int $companyId, int $id): CardDesign
    {
        return CardDesign::where('company_id', $companyId)->findOrFail($id);
    }

    /** Data contoh untuk pratinjau. Token contoh bukan QR yang sah. */
    private function sample(int $companyId): array
    {
        return [
            'company' => $this->data->company($companyId),
            'employee' => $this->data->employees($companyId)[0] ?? [
                'name' => 'Nama Karyawan', 'code' => null, 'position' => 'Jabatan', 'department' => 'Departemen',
            ],
            'token' => 'C0NT0HC0NT0HC0NT',
        ];
    }
}
