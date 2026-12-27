{{-- C9: kartu nama digital karyawan (desain dari HR, QR sama dengan aplikasi HP) --}}
@extends('layouts.tenant')
@section('title', 'Kartu Nama')
@section('main')
    @if (! $ok)
        <div class="alert alert-light">{{ $pesan ?: 'Kartu nama tidak tersedia.' }}</div>
    @else
        <div class="row">
            <div class="col-lg-7">
                @if (! empty($d['design']))
                    <div class="card"><div class="card-body text-center">
                        <div class="mb-2"><button type="button" class="btn btn-sm btn-primary" data-sisi="front">Depan</button> <button type="button" class="btn btn-sm btn-light" data-sisi="back">Belakang</button></div>
                        <div id="kartu" style="max-width:520px;margin:0 auto"></div>
                        <style>#kartu svg, #qr svg { width: 100%; height: auto; display: block; } #kartu svg { box-shadow: 0 2px 10px rgba(0,0,0,.15); border-radius: 6px; }</style>
                    </div></div>
                @else
                    <div class="alert alert-light">HR belum membuat desain kartu nama. QR absen Anda tetap bisa dipakai.</div>
                @endif
            </div>
            <div class="col-lg-5">
                <div class="card"><div class="card-header"><h4>QR saya</h4></div><div class="card-body text-center">
                    <div id="qr" style="max-width:260px;margin:0 auto"></div>
                    <code class="d-block mt-2" id="kodeQr">{{ $d['qr'] ?? '' }}</code>
                    <p class="small text-muted mt-2 mb-0" id="ketQr">Tunjukkan QR ini di stasiun scan kantor. Jangan dibagikan; bila kartu hilang, minta HR mengganti QR.</p>
                </div></div>
            </div>
        </div>
    @endif
@endsection
@if ($ok)
    @push('scripts')
        <script src="{{ asset('vendor/namecard/qrcode.js') }}"></script>
        <script src="{{ asset('vendor/namecard/render.js') }}"></script>
        <script>
            (function () {
                var d = @json($d);
                if (!d.qr || !window.qrcode) { return; }
                var gambarQr = function (isi) {
                    var q = window.qrcode(0, 'Q'); q.addData(isi, 'Alphanumeric'); q.make();
                    document.getElementById('qr').innerHTML = q.createSvgTag({ cellSize: 6, margin: 24, scalable: true });
                    var kode = document.getElementById('kodeQr'); if (kode) { kode.textContent = isi; }
                };
                gambarQr(d.qr);
                // C17: QR dinamis (berganti tiap 30 detik), dihitung di browser dari rahasia kartu
                var dq = d.qr_dynamic;
                if (dq && dq.secret && window.crypto && window.crypto.subtle && window.TextEncoder) {
                    var selisih = (dq.server_time || 0) - Math.floor(Date.now() / 1000);
                    var bita = new Uint8Array(dq.secret.match(/../g).map(function (h) { return parseInt(h, 16); }));
                    window.crypto.subtle.importKey('raw', bita, { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']).then(function (kunci) {
                        var putar = function () {
                            var langkah = Math.floor((Date.now() / 1000 + selisih) / dq.period);
                            window.crypto.subtle.sign('HMAC', kunci, new TextEncoder().encode(dq.card_id + '.' + langkah)).then(function (sig) {
                                var b = new Uint8Array(sig), t = '';
                                for (var i = 0; i < dq.length; i++) { t += dq.alphabet.charAt(b[i] % 32); }
                                gambarQr(dq.prefix + '-' + dq.card_id + '-' + langkah + '-' + t);
                            });
                        };
                        putar();
                        setInterval(putar, 5000);
                    });
                    var ket = document.getElementById('ketQr'); if (ket) { ket.textContent = 'QR berganti otomatis tiap 30 detik. Tunjukkan ke stasiun scan kantor.'; }
                }
                var wadah = document.getElementById('kartu');
                if (!wadah || !d.design || !window.NameCard) { return; }
                var gambar = function (sisi) {
                    wadah.replaceChildren(NameCard.render(d.design, sisi, { company: d.company, employee: d.employee, token: d.qr }));
                    document.querySelectorAll('[data-sisi]').forEach(function (b) { b.className = 'btn btn-sm ' + (b.getAttribute('data-sisi') === sisi ? 'btn-primary' : 'btn-light'); });
                };
                document.querySelectorAll('[data-sisi]').forEach(function (b) { b.addEventListener('click', function () { gambar(b.getAttribute('data-sisi')); }); });
                gambar('front');
            })();
        </script>
    @endpush
@endif
