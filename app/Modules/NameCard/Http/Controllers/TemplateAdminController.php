<?php

namespace App\Modules\NameCard\Http\Controllers;

use App\Modules\NameCard\Models\CardDesign;
use App\Modules\NameCard\Models\CardTemplate;
use App\Modules\NameCard\Support\BlankDesign;
use App\Modules\NameCard\Support\CardStorage;
use App\Modules\NameCard\Support\DesignValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** H2: kelola template kartu nama (superadmin). Desain pelanggan adalah salinan, jadi aman saat template diubah / dihapus. */
class TemplateAdminController
{
    public function index()
    {
        $templates = CardTemplate::orderBy('sort')->orderBy('id')->get();
        $active = $templates->where('is_active', true);

        return view('namecard::admin', [
            'templates' => $templates,
            'used' => CardDesign::selectRaw('card_template_id, count(*) as n')->whereNotNull('card_template_id')
                ->groupBy('card_template_id')->pluck('n', 'card_template_id'),
            // Template yang terbuka per paket: Gratis = tier free, Basic = tier basic (di luar gratis), Premium = semua.
            'counts' => [
                'free' => $active->where('tier', 'free')->count(),
                'basic' => $active->where('tier', 'basic')->count(),
                'premium' => $active->count(),
            ],
            'sample' => self::sample(),
        ]);
    }

    /** Template baru: kosong, atau salinan template lain. Nonaktif sampai superadmin menerbitkannya. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'tier' => ['required', Rule::in(CardTemplate::TIERS)],
            'source' => ['required', 'string'],
        ]);

        $design = in_array($data['source'], ['portrait', 'landscape'], true)
            ? BlankDesign::make($data['source'] === 'landscape')
            : CardTemplate::findOrFail((int) $data['source'])->design;

        $template = CardTemplate::create([
            'slug' => Str::limit(Str::slug($data['name']), 45, '').'-'.Str::lower(Str::random(6)),
            'name' => $data['name'],
            'tier' => $data['tier'],
            'design' => $design,
            'is_active' => false,
            'sort' => (int) CardTemplate::max('sort') + 1,
        ]);

        return redirect()->route('namecard.admin.edit', $template->id);
    }

    public function edit(int $template)
    {
        $t = CardTemplate::findOrFail($template);

        return view('namecard::editor', [
            'title' => $t->name,
            'design' => $t->design,
            'sample' => self::sample(),
            'mode' => 'bebas',
            'urls' => [
                'back' => route('namecard.admin.index'),
                'save' => route('namecard.admin.design', $t->id),
                'upload' => route('namecard.admin.upload'),
                'print' => null,
                'packages' => null,
            ],
        ]);
    }

    /** Simpan dari editor. */
    public function design(Request $request, int $template, DesignValidator $validator)
    {
        $t = CardTemplate::findOrFail($template);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'design' => ['required', 'array']]);
        $t->update(['name' => $data['name'], 'design' => $clean = $validator->clean($data['design'])]);

        return response()->json(['data' => ['id' => $t->id, 'design' => $clean]]);
    }

    /** Simpan nama, paket, urutan, dan status terbit. */
    public function update(Request $request, int $template)
    {
        $t = CardTemplate::findOrFail($template);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'tier' => ['required', Rule::in(CardTemplate::TIERS)],
            'sort' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
        $t->update($data + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('namecard.admin.index')->with('template_ok', "Template {$t->name} disimpan.");
    }

    /** Desain milik perusahaan adalah salinan, jadi tidak ikut terhapus. */
    public function destroy(int $template)
    {
        $t = CardTemplate::findOrFail($template);
        $t->delete();

        return redirect()->route('namecard.admin.index')->with('template_ok', "Template {$t->name} dihapus.");
    }

    public function upload(Request $request)
    {
        $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048']]);
        $path = $request->file('image')->store('name-card/templates', config('namecard.disk'));

        return response()->json(['data' => ['url' => CardStorage::url($path)]], 201);
    }

    private static function sample(): array
    {
        return [
            'company' => ['name' => 'PT Contoh Sejahtera', 'address' => 'Jl. Contoh No. 12, Kota Contoh', 'phone' => '(000) 000-0000', 'email' => 'info@contoh.example', 'website' => 'contoh.example'],
            'employee' => ['name' => 'Nama Karyawan', 'code' => 'EMP001', 'position' => 'Jabatan', 'department' => 'Departemen', 'phone' => '0800-0000-0000'],
            'token' => 'C0NT0HC0NT0HC0NT',
        ];
    }
}