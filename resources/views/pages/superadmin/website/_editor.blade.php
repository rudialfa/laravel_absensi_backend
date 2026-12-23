{{-- B2: editor teks sederhana (tanpa pustaka luar). Pakai: <div class="ap-ed" data-name="..."> + textarea tersembunyi. Dimuat sekali per halaman. --}}
@once
@push('style')
<style>
    .ap-ed { border: 1px solid #e4e6fc; border-radius: 8px; background: #fff; }
    .ap-ed:focus-within { border-color: var(--brand-primary, #1E40AF); box-shadow: 0 0 0 3px rgba(var(--brand-primary-rgb, 30, 64, 175), .12); }
    .ap-ed-bar { display: flex; flex-wrap: wrap; gap: 2px; padding: 6px; border-bottom: 1px solid #eef0f6; background: #fafbfd; border-radius: 8px 8px 0 0; }
    .ap-ed-bar button { border: 0; background: transparent; width: 32px; height: 30px; border-radius: 6px; color: #4b5563; font-size: 13px; }
    .ap-ed-bar button:hover { background: #e9edf7; color: #111827; }
    .ap-ed-bar .sep { width: 1px; background: #e4e6fc; margin: 4px 4px; }
    .ap-ed-isi { min-height: 140px; padding: 12px 14px; outline: 0; line-height: 1.7; font-size: 14px; color: #1f2937; }
    .ap-ed-isi:empty:before { content: attr(data-placeholder); color: #9ca3af; }
    .ap-ed-isi p { margin: 0 0 .8em; }
    .ap-ed-isi h2 { font-size: 1.35rem; margin: .8em 0 .4em; } .ap-ed-isi h3 { font-size: 1.15rem; margin: .8em 0 .4em; }
    .ap-ed-isi blockquote { border-left: 3px solid var(--brand-primary, #1E40AF); padding-left: 12px; color: #4b5563; margin: .6em 0; }
    .ap-ed-isi a { color: var(--brand-primary, #1E40AF); text-decoration: underline; }
</style>
@endpush
@push('scripts')
<script>
window.ApEditor = (function () {
    var tombol = [
        ['bold', '<i class="fas fa-bold"></i>', 'Tebal'], ['italic', '<i class="fas fa-italic"></i>', 'Miring'], ['underline', '<i class="fas fa-underline"></i>', 'Garis bawah'], ['|'],
        ['h2', 'H2', 'Subjudul besar'], ['h3', 'H3', 'Subjudul kecil'], ['p', '<i class="fas fa-paragraph"></i>', 'Paragraf biasa'], ['|'],
        ['insertUnorderedList', '<i class="fas fa-list-ul"></i>', 'Daftar titik'], ['insertOrderedList', '<i class="fas fa-list-ol"></i>', 'Daftar nomor'],
        ['blockquote', '<i class="fas fa-quote-right"></i>', 'Kutipan'], ['|'],
        ['link', '<i class="fas fa-link"></i>', 'Tautan'], ['unlink', '<i class="fas fa-unlink"></i>', 'Hapus tautan'], ['removeFormat', '<i class="fas fa-remove-format"></i>', 'Hapus format']
    ];
    function pasang(wadah) {
        if (wadah.dataset.siap) return;
        wadah.dataset.siap = '1';
        var simpan = wadah.querySelector('textarea');
        var bar = document.createElement('div'); bar.className = 'ap-ed-bar';
        var isi = document.createElement('div'); isi.className = 'ap-ed-isi'; isi.contentEditable = 'true';
        isi.dataset.placeholder = wadah.dataset.placeholder || 'Tulis di sini...';
        isi.innerHTML = simpan.value;
        tombol.forEach(function (t) {
            if (t[0] === '|') { var s = document.createElement('span'); s.className = 'sep'; bar.appendChild(s); return; }
            var b = document.createElement('button'); b.type = 'button'; b.innerHTML = t[1]; b.title = t[2];
            b.addEventListener('mousedown', function (e) { e.preventDefault(); });
            b.addEventListener('click', function () {
                isi.focus();
                try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}
                if (t[0] === 'h2' || t[0] === 'h3' || t[0] === 'p' || t[0] === 'blockquote') document.execCommand('formatBlock', false, '<' + t[0] + '>');
                else if (t[0] === 'link') {
                    var u = prompt('Alamat tautan (https://...):', 'https://');
                    if (u && /^(https?:\/\/|mailto:|tel:|\/)/i.test(u)) document.execCommand('createLink', false, u);
                } else document.execCommand(t[0], false, null);
                tulis();
            });
            bar.appendChild(b);
        });
        function tulis() { simpan.value = isi.innerHTML.trim() === '<br>' ? '' : isi.innerHTML; }
        isi.addEventListener('input', tulis);
        isi.addEventListener('blur', tulis);
        isi.addEventListener('focus', function () { try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {} });
        // tempel sebagai teks biasa supaya format dari Word / web tidak ikut
        isi.addEventListener('paste', function (e) {
            e.preventDefault();
            var t = (e.clipboardData || window.clipboardData).getData('text/plain');
            var html = t.split(/\n{2,}/).map(function (p) {
                return '<p>' + p.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>') + '</p>';
            }).join('');
            document.execCommand('insertHTML', false, html);
            tulis();
        });
        wadah.insertBefore(bar, simpan);
        wadah.insertBefore(isi, simpan);
        wadah.apIsi = isi;
        wadah.apTulis = tulis;
    }
    function pasangSemua(akar) { (akar || document).querySelectorAll('.ap-ed').forEach(pasang); }
    document.addEventListener('DOMContentLoaded', function () { pasangSemua(); });
    return { pasang: pasang, pasangSemua: pasangSemua };
})();
</script>
@endpush
@endonce
