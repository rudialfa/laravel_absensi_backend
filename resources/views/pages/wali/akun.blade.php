{{-- C11: akun wali (profil, anak terhubung, ganti password) --}}
@extends('pages.wali._layout')
@section('title', 'Akun Saya')
@section('main')
    <div class="row">
        <div class="col-lg-6">
            <div class="card"><div class="card-header"><h4>Profil</h4></div><div class="card-body">
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted">Nama</td><td>{{ $u->name }}</td></tr>
                    <tr><td class="text-muted">Nomor HP</td><td>{{ $u->phone }}</td></tr>
                    <tr><td class="text-muted">Sesi aplikasi HP</td><td>{{ $sesiHp }}</td></tr>
                </table>
                <p class="text-muted small mt-3 mb-0">Nama & nomor HP dicatat oleh sekolah. Hubungi sekolah kalau ada yang perlu diubah.</p>
            </div></div>
            <div class="card"><div class="card-header"><h4>Anak terhubung</h4></div><div class="card-body p-0">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Sekolah</th><th>Hubungan</th></tr></thead>
                    @forelse ($anak as $a)
                        <tr><td><a href="{{ route('wali.web.child', $a['id']) }}">{{ $a['name'] }}</a></td><td class="wrap small">{{ $a['school']['name'] ?? '' }}</td><td>{{ ucfirst((string) $a['relationship']) }}@if ($a['is_primary']) <span class="badge badge-light">utama</span>@endif</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-3">Belum ada.</td></tr>
                    @endforelse
                </table>
                <div class="p-3 small text-muted">Anak di sekolah lain? Minta kode aktivasi ke sekolah itu, lalu <a href="{{ route('wali.web.activate.form') }}">aktivasi</a> dengan password akun ini (buka di jendela penyamaran atau keluar dulu).</div>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="card"><div class="card-header"><h4>Ganti password</h4></div><div class="card-body">
                <form method="POST" action="{{ route('wali.web.account.password') }}">
                    @csrf
                    <div class="form-group"><label>Password lama</label><input type="password" name="current_password" class="form-control" required></div>
                    <div class="form-group"><label>Password baru <small class="text-muted">(minimal 8 karakter)</small></label><input type="password" name="password" class="form-control" required></div>
                    <div class="form-group"><label>Ulangi password baru</label><input type="password" name="password_confirmation" class="form-control" required></div>
                    <div class="form-group"><div class="custom-checkbox custom-control">
                        <input type="checkbox" name="logout_other_devices" value="1" class="custom-control-input" id="keluarHp">
                        <label class="custom-control-label" for="keluarHp">Keluarkan juga semua HP yang sedang masuk ke akun ini</label></div></div>
                    <button class="btn btn-primary btn-block">Simpan password</button>
                </form>
            </div></div>
        </div>
    </div>
@endsection
