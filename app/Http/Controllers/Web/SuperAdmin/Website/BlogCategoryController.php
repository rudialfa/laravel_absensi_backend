<?php

namespace App\Http\Controllers\Web\SuperAdmin\Website;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Website\BlogCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** B2: Website > Kategori Blog. */
class BlogCategoryController extends Controller
{
    public function index()
    {
        return view('pages.superadmin.website.categories.index', [
            'kategori' => BlogCategory::withCount('posts')->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->periksa($request);
        $data['slug'] = BlogCategory::slugUnik($data['slug'] ?: $data['name']);
        $k = BlogCategory::create($data);
        AuditLog::record('create_blog_category', $k, "Kategori blog \"{$k->name}\" dibuat");

        return redirect()->route('superadmin.website.categories.index')->with('success', "Kategori \"{$k->name}\" ditambahkan.");
    }

    public function update(Request $request, BlogCategory $category)
    {
        $data = $this->periksa($request, $category);
        $data['slug'] = BlogCategory::slugUnik($data['slug'] ?: $data['name'], $category->id);
        $category->fill($data);
        if ($category->isDirty()) {
            $berubah = array_keys($category->getDirty());
            $category->save();
            AuditLog::record('update_blog_category', $category, "Kategori blog \"{$category->name}\" diubah: " . implode(', ', $berubah));
        }

        return redirect()->route('superadmin.website.categories.index')->with('success', "Kategori \"{$category->name}\" disimpan.");
    }

    public function destroy(BlogCategory $category)
    {
        $nama = $category->name;
        $jumlah = $category->posts()->count();
        $category->posts()->update(['blog_category_id' => null]);
        $category->delete();
        AuditLog::record('delete_blog_category', null, "Kategori blog \"{$nama}\" dihapus ({$jumlah} artikel jadi tanpa kategori)");

        return redirect()->route('superadmin.website.categories.index')
            ->with('success', "Kategori \"{$nama}\" dihapus." . ($jumlah ? " {$jumlah} artikel sekarang tanpa kategori." : ''));
    }

    private function periksa(Request $request, ?BlogCategory $k = null): array
    {
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:80', Rule::unique('blog_categories', 'name')->ignore($k?->id)],
            'slug'        => 'nullable|string|max:100',
            'description' => 'nullable|string|max:255',
            'sort_order'  => 'nullable|integer|min:0|max:9999',
        ], ['name.unique' => 'Nama kategori sudah dipakai.'], ['name' => 'nama kategori', 'description' => 'keterangan', 'sort_order' => 'urutan']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['slug'] = trim((string) ($data['slug'] ?? ''));

        return $data;
    }
}
