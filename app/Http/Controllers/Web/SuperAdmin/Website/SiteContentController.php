<?php

namespace App\Http\Controllers\Web\SuperAdmin\Website;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Website\BlogPost;
use App\Models\Website\ContactMessage;
use App\Support\Web\SiteContent;
use App\Support\Web\SiteContentSchema;
use Illuminate\Http\Request;

/** B2: Website > Konten Website - isi halaman website per bagian. */
class SiteContentController extends Controller
{
    public function index()
    {
        return view('pages.superadmin.website.content.index', [
            'bagian'   => SiteContentSchema::bagian(),
            'diubah'   => SiteContent::terakhirDiubah(),
            'artikel'  => ['terbit' => BlogPost::terbit()->count(), 'draf' => BlogPost::where('status', 'draft')->count()],
            'pesanBaru' => ContactMessage::where('status', 'baru')->count(),
        ]);
    }

    public function edit(string $bagian)
    {
        $daftar = SiteContentSchema::bagian();
        abort_unless(isset($daftar[$bagian]), 404);

        return view('pages.superadmin.website.content.edit', [
            'kunci'   => $bagian,
            'judul'   => $daftar[$bagian][0],
            'ikon'    => $daftar[$bagian][1],
            'skema'   => $daftar[$bagian][2],
            'isi'     => SiteContent::get($bagian),
            'simpan'  => SiteContent::tersimpan()[$bagian] ?? [],
            'bawaan'  => SiteContentSchema::bawaan()[$bagian],
            'semua'   => $daftar,
        ]);
    }

    public function update(Request $request, string $bagian)
    {
        $daftar = SiteContentSchema::bagian();
        abort_unless(isset($daftar[$bagian]), 404);

        $berkas = [];
        foreach ($daftar[$bagian][2] as $k => $d) {
            if ($d[0] === 'image' && $request->hasFile("gambar.{$k}")) {
                $berkas[$k] = $request->file("gambar.{$k}");
            }
        }
        $isi = SiteContent::rapikan($bagian, (array) $request->input('f', []), $berkas, array_map('strval', (array) $request->input('hapus', [])));
        $berubah = SiteContent::simpan($bagian, $isi, auth()->id());

        if (! $berubah) {
            return redirect()->route('superadmin.website.content.edit', $bagian)->with('success', 'Tidak ada perubahan.');
        }
        AuditLog::record('update_website_content', null, "Konten website \"{$daftar[$bagian][0]}\" diubah: " . implode(', ', $berubah), [
            'section' => $bagian, 'changed' => $berubah,
        ]);

        return redirect()->route('superadmin.website.content.edit', $bagian)->with('success', 'Konten "' . $daftar[$bagian][0] . '" disimpan dan langsung tampil di website.');
    }

    public function reset(string $bagian)
    {
        $daftar = SiteContentSchema::bagian();
        abort_unless(isset($daftar[$bagian]), 404);

        if (SiteContent::reset($bagian)) {
            AuditLog::record('reset_website_content', null, "Konten website \"{$daftar[$bagian][0]}\" dikembalikan ke isi bawaan", ['section' => $bagian]);

            return redirect()->route('superadmin.website.content.edit', $bagian)->with('success', 'Isi dikembalikan ke bawaan.');
        }

        return redirect()->route('superadmin.website.content.edit', $bagian)->with('success', 'Bagian ini sudah memakai isi bawaan.');
    }
}
