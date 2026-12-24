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
                    <p class="small text-muted mt-2 mb-0">Tunjukkan QR ini di stasiun scan kantor. Jangan dibagikan; bila kartu hilang, minta HR mengganti QR.</p>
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
                var q = window.qrcode(0, 'Q'); q.addData(d.qr, 'Alphanumeric'); q.make();
                document.getElementById('qr').innerHTML = q.createSvgTag({ cellSize: 6, margin: 24, scalable: true });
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
