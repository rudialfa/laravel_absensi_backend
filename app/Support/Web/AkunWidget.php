<?php

namespace App\Support\Web;

use App\Models\AppNotification;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;

/** C6: angka kecil di header web (notifikasi belum dibaca, chat belum dibaca). Tidak pernah membuat halaman gagal. */
class AkunWidget
{
    public static function notifBelum(?User $u): int
    {
        try {
            return $u ? AppNotification::where('user_id', $u->id)->whereNull('read_at')->count() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function chatBelum(?User $u): int
    {
        try {
            if (! $u) {
                return 0;
            }
            $percakapan = ChatConversation::where(fn ($q) => $q->where('user_one_id', $u->id)->orWhere('user_two_id', $u->id))->select('id');

            return ChatMessage::whereIn('conversation_id', $percakapan)->where('sender_id', '!=', $u->id)->whereNull('deleted_for_everyone_at')
                ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $u->id))->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Isi artikel / kebijakan dari superadmin: tag aman saja, atribut on*= & javascript: dibuang. */
    public static function isiAman(?string $html): string
    {
        $html = (string) $html;
        if ($html === strip_tags($html)) {
            return nl2br(e($html));
        }
        $html = strip_tags($html, '<p><br><b><strong><i><em><u><ul><ol><li><a><h2><h3><h4><h5><blockquote><code><pre><hr><table><thead><tbody><tr><th><td><img><span>');
        $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = preg_replace('/(href|src)\s*=\s*(["\']?)\s*(javascript|data|vbscript):[^"\'\s>]*\2/i', '$1="#"', $html);

        return preg_replace('/\sstyle\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $html);
    }
}
