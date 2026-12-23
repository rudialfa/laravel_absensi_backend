<?php

namespace App\Http\Controllers\Web\SuperAdmin\Website;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Website\ContactMessage;
use App\Support\Web\ContactInbox;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** B2: Website > Pesan Masuk (formulir kontak website). */
class ContactMessageController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $cari = trim((string) $request->query('q', ''));
        $pesan = ContactMessage::query()
            ->when($status && isset(ContactMessage::STATUS[$status]), fn ($q) => $q->where('status', $status))
            ->when(! $status, fn ($q) => $q->where('status', '!=', 'spam'))
            ->when($cari !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$cari}%")->orWhere('email', 'like', "%{$cari}%")
                ->orWhere('phone', 'like', "%{$cari}%")->orWhere('organization', 'like', "%{$cari}%")))
            ->latest('id')->paginate(25)->withQueryString();

        return view('pages.superadmin.website.messages.index', [
            'pesan'  => $pesan,
            'status' => $status,
            'cari'   => $cari,
            'hitung' => ContactMessage::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all(),
            'emailAdmin' => ContactInbox::emailAdmin(),
        ]);
    }

    public function show(ContactMessage $message)
    {
        if ($message->status === 'baru') {
            $message->forceFill(['status' => 'dibaca'])->save();
        }

        return view('pages.superadmin.website.messages.show', ['p' => $message->load('handler:id,name')]);
    }

    public function update(Request $request, ContactMessage $message)
    {
        $data = $request->validate([
            'status'     => ['required', Rule::in(array_keys(ContactMessage::STATUS))],
            'admin_note' => 'nullable|string|max:2000',
        ], [], ['admin_note' => 'catatan']);

        $message->fill($data);
        if (! $message->isDirty()) {
            return redirect()->route('superadmin.website.messages.show', $message)->with('success', 'Tidak ada perubahan.');
        }
        if ($message->isDirty('status') && in_array($data['status'], ['dibalas', 'selesai'], true)) {
            $message->handled_by = auth()->id();
            $message->handled_at = now();
        }
        $message->save();
        AuditLog::record('update_contact_message', null, "Pesan website #{$message->id} dari {$message->name}: " . ContactMessage::STATUS[$message->status]);

        return redirect()->route('superadmin.website.messages.show', $message)->with('success', 'Pesan diperbarui.');
    }

    public function destroy(ContactMessage $message)
    {
        $nama = $message->name;
        $id = $message->id;
        $message->delete();
        AuditLog::record('delete_contact_message', null, "Pesan website #{$id} dari {$nama} dihapus");

        return redirect()->route('superadmin.website.messages.index')->with('success', 'Pesan dihapus.');
    }
}
