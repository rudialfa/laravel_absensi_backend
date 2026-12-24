{{-- C6: ruang chat (pesan baru dimuat otomatis tiap 5 detik) --}}
@extends('layouts.tenant')
@section('title', $lawan['name'] ?? 'Chat')
@section('header-action')<a href="{{ route('akun.chat') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left"></i> Semua chat</a>@endsection
@section('main')
    <div class="card">
        <div class="card-body" id="kotakPesan" style="height:60vh;overflow-y:auto;background:#f4f6f9">
            @if (($meta['last_page'] ?? 1) > ($meta['current_page'] ?? 1))
                <div class="text-center mb-2"><a href="{{ route('akun.chat.room', ['id' => $id, 'page' => ($meta['current_page'] ?? 1) + 1]) }}" class="btn btn-sm btn-light">Muat pesan lebih lama</a></div>
            @endif
            <div id="daftarPesan">@include('pages.akun._chat-pesan', ['pesan' => $pesan, 'id' => $id])</div>
        </div>
        <div class="card-footer">
            <form method="POST" action="{{ route('akun.chat.send', $id) }}" enctype="multipart/form-data" id="formKirim">
                @csrf
                <div class="input-group">
                    <div class="input-group-prepend">
                        <label class="btn btn-light mb-0" title="Lampirkan gambar / video"><i class="fas fa-paperclip"></i>
                            <input type="file" name="files[]" accept="image/*,video/*" multiple hidden id="lampiran"></label>
                    </div>
                    <textarea name="body" id="isiPesan" class="form-control" rows="1" maxlength="5000" placeholder="Tulis pesan… (Enter kirim, Shift+Enter baris baru)"></textarea>
                    <div class="input-group-append"><button class="btn btn-primary"><i class="fas fa-paper-plane"></i></button></div>
                </div>
                <small id="namaLampiran" class="text-muted"></small>
            </form>
        </div>
    </div>
    <div class="modal fade" id="modalAksi" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Pesan saya</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
        <div class="modal-body">
            <form method="POST" id="formEdit" class="mb-3">@csrf @method('PUT')<input type="hidden" name="percakapan" value="{{ $id }}">
                <label class="small">Edit (maks. 15 menit setelah dikirim)</label>
                <textarea name="body" class="form-control mb-2" rows="3" maxlength="5000" required></textarea>
                <button class="btn btn-primary btn-sm">Simpan edit</button></form>
            <form method="POST" id="formHapus" class="d-inline">@csrf @method('DELETE')<input type="hidden" name="percakapan" value="{{ $id }}">
                <button class="btn btn-outline-danger btn-sm">Hapus dari chat saya</button></form>
            <form method="POST" id="formHapusSemua" class="d-inline">@csrf @method('DELETE')<input type="hidden" name="percakapan" value="{{ $id }}"><input type="hidden" name="semua" value="1">
                <button class="btn btn-danger btn-sm">Hapus untuk semua (maks. 1 jam)</button></form>
        </div>
    </div></div></div>
@endsection
@push('scripts')
    <script>
        (function () {
            var kotak = document.getElementById('kotakPesan'), daftar = document.getElementById('daftarPesan');
            var bawah = function () { kotak.scrollTop = kotak.scrollHeight; };
            bawah();
            var isi = document.getElementById('isiPesan');
            isi.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); document.getElementById('formKirim').submit(); } });
            document.getElementById('lampiran').addEventListener('change', function () {
                document.getElementById('namaLampiran').textContent = Array.prototype.map.call(this.files, function (f) { return f.name; }).join(', ');
            });
            var urlDasar = @json(url('chat/pesan'));
            document.addEventListener('click', function (e) {
                var a = e.target.closest('.aksi-pesan');
                if (!a) { return; }
                e.preventDefault();
                var id = a.getAttribute('data-id');
                ['formEdit', 'formHapus', 'formHapusSemua'].forEach(function (f) { document.getElementById(f).action = urlDasar + '/' + id; });
                var fe = document.getElementById('formEdit');
                fe.style.display = a.getAttribute('data-teks') === '1' ? '' : 'none';
                fe.querySelector('textarea').value = a.getAttribute('data-body') || '';
                $('#modalAksi').modal('show');
            });
            @if (($meta['current_page'] ?? 1) == 1)
            var kunci = null;
            setInterval(function () {
                if (document.hidden) { return; }
                fetch(@json(route('akun.chat.poll', $id)), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (j) {
                        if (!j || !j.ok) { return; }
                        if (kunci !== null && j.kunci !== kunci) {
                            var diBawah = kotak.scrollHeight - kotak.scrollTop - kotak.clientHeight < 80;
                            daftar.innerHTML = j.html;
                            if (diBawah) { bawah(); }
                        }
                        kunci = j.kunci;
                    }).catch(function () {});
            }, 5000);
            @endif
        })();
    </script>
@endpush
