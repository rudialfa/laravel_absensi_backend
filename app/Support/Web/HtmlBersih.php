<?php

namespace App\Support\Web;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * B2: pembersih HTML dari editor teks (konten website & blog).
 * Hanya tag format teks yang boleh; script, style, iframe, form, svg dibuang beserta isinya;
 * semua atribut dibuang kecuali href pada <a> (http, https, mailto, tel, atau alamat /...).
 */
class HtmlBersih
{
    private const BOLEH = ['p', 'br', 'strong', 'em', 'u', 's', 'ul', 'ol', 'li', 'a', 'h2', 'h3', 'h4', 'blockquote', 'code', 'pre'];
    private const GANTI = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's', 'div' => 'p', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4'];
    private const BUANG = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'button', 'select', 'option',
        'svg', 'math', 'link', 'meta', 'base', 'head', 'title', 'template', 'noscript', 'frame', 'frameset', 'applet', 'video', 'audio', 'canvas', 'img', 'picture', 'source'];

    public static function bersihkan(?string $html): ?string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return null;
        }
        $dom = new DOMDocument('1.0', 'UTF-8');
        $lama = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($lama);

        $akar = null;
        foreach ($dom->childNodes as $n) {
            if ($n instanceof DOMElement) {
                $akar = $n;
                break;
            }
        }
        if (! $akar) {
            return null;
        }
        $hasil = '';
        foreach ($akar->childNodes as $anak) {
            $hasil .= self::tulis($anak);
        }
        // paragraf kosong dibuang, spasi berlebih dirapikan
        $hasil = preg_replace('#<p>(\s|&nbsp;|<br>)*</p>#u', '', $hasil);
        $hasil = trim(preg_replace('/\s{3,}/u', '  ', $hasil));

        return $hasil === '' ? null : $hasil;
    }

    /** Teks polos (untuk ringkasan & meta description). */
    public static function teks(?string $html, int $batas = 0): string
    {
        $t = html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</li>', '</h2>', '</h3>', '</h4>'], ' ', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = trim(preg_replace('/\s+/u', ' ', $t));
        if ($batas > 0 && mb_strlen($t) > $batas) {
            $t = rtrim(mb_substr($t, 0, $batas - 1)) . '…';
        }

        return $t;
    }

    private static function tulis(DOMNode $n): string
    {
        if ($n->nodeType === XML_TEXT_NODE || $n->nodeType === XML_CDATA_SECTION_NODE) {
            return htmlspecialchars($n->nodeValue ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (! $n instanceof DOMElement) {
            return ''; // komentar, instruksi, dll
        }
        $tag = strtolower($n->tagName);
        if (in_array($tag, self::BUANG, true)) {
            return '';
        }
        $tag = self::GANTI[$tag] ?? $tag;

        $isi = '';
        foreach ($n->childNodes as $anak) {
            $isi .= self::tulis($anak);
        }
        if (! in_array($tag, self::BOLEH, true)) {
            return $isi; // tag lain (span, font, section, ...) dibuka, isinya dipertahankan
        }
        if ($tag === 'br') {
            return '<br>';
        }
        $atribut = '';
        if ($tag === 'a') {
            $href = trim((string) $n->getAttribute('href'));
            if (! self::hrefAman($href)) {
                return $isi;
            }
            $atribut = ' href="' . htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
            if (preg_match('#^https?://#i', $href)) {
                $atribut .= ' target="_blank" rel="noopener nofollow"';
            }
        }
        if ($tag === 'p' && trim(strip_tags($isi, '<br>')) === '') {
            return '';
        }

        return "<{$tag}{$atribut}>{$isi}</{$tag}>";
    }

    public static function hrefAman(string $href): bool
    {
        if ($href === '' || mb_strlen($href) > 500 || preg_match('/[\x00-\x1F\s]/', $href)) {
            return false;
        }

        return (bool) preg_match('#^(https?://[^\s"\'<>]+|mailto:[^\s"\'<>]+|tel:[0-9+\-() ]+|/(?!/)[^\s"\'<>]*|\#[\w\-]+)$#i', $href);
    }
}
