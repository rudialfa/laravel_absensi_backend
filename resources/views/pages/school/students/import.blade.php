@extends('layouts.tenant')
@section('title', 'Impor Siswa dari Excel')
@section('header-action')
    <a href="{{ route('school.web.students.index') }}" class="btn btn-outline-secondary">&laquo; Daftar siswa</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>1. Siapkan file</h4></div>
                <div class="card-body">
                    <p>Unduh template, isi satu baris per siswa, lalu simpan sebagai <b>.xlsx</b> atau <b>.csv</b>.
                        File ekspor Dapodik juga bisa langsung dipakai (kolom NIPD, Rombel Saat Ini, dan lainnya dikenali).</p>
                    <a href="{{ route('school.web.students.template') }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh template</a>
                    <ul class="small text-muted mt-3 mb-0 pl-3">
                        <li>Wajib untuk siswa baru: <b>nis</b>, <b>nama</b>, <b>jk</b> (L/P).</li>
                        <li>NIS yang sudah ada = data siswa itu diperbarui; kolom yang kosong tidak mengubah apa pun.</li>
                        <li><b>kelas</b> diisi nama kelas tahun ajaran aktif (misalnya 7A). <b>uid_kartu</b> memasang kartu RFID.</li>
                        <li><b>nama_wali</b> + <b>hp_wali</b> + <b>hubungan_wali</b> (ayah/ibu/wali/...) menghubungkan wali murid.</li>
                        <li>Kolom NIK & No. KK harus berformat <b>Teks</b> di Excel supaya 16 digitnya tidak berubah.</li>
                        <li>File "Unduh Excel" di daftar siswa memakai kolom yang sama, jadi bisa diubah lalu diimpor lagi.</li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>2. Periksa, lalu simpan</h4></div>
                <div class="card-body">
                    @if ($ubah)
                        <form method="POST" action="{{ route('school.web.students.import.run') }}" enctype="multipart/form-data">
                            @csrf
                            <div class="form-group">
                                <input type="file" name="file" class="form-control @error('file') is-invalid @enderror" accept=".xlsx,.csv" required>
                                @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <small class="text-muted">Maksimal 5 MB. Semua baris diperiksa dulu: kalau ada satu saja kesalahan, tidak ada data yang disimpan.</small>
                            </div>
                            <button name="simpan" value="0" class="btn btn-outline-primary"><i class="fas fa-search"></i> Periksa saja</button>
                            <button name="simpan" value="1" class="btn btn-primary" onclick="return confirm('Periksa lalu simpan semua baris bila tidak ada kesalahan?')"><i class="fas fa-save"></i> Periksa &amp; simpan</button>
                        </form>
                    @else
                        <p class="text-muted mb-0">Hanya admin sekolah yang bisa mengimpor data siswa.</p>
                    @endif

                    @if ($hasil)
                        <hr>
                        <h6>Hasil {{ $hasil['simpan'] ? 'impor' : 'pemeriksaan' }} {{ $hasil['nama'] }}</h6>
                        @if ($hasil['ok'])
                            <div class="alert alert-{{ $hasil['disimpan'] ? 'success' : 'info' }} mb-2">
                                {{ $hasil['disimpan'] ? 'Tersimpan.' : 'Tidak ada kesalahan. Belum disimpan: pilih file yang sama lalu tekan "Periksa & simpan".' }}
                            </div>
                        @else
                            <div class="alert alert-danger mb-2">{{ $hasil['pesan'] }}</div>
                        @endif
                        <table class="table table-sm mb-2" style="max-width:420px">
                            <tr><th>Baris data</th><td>{{ $hasil['total'] }}</td></tr>
                            <tr><th>Siswa baru</th><td>{{ $hasil['baru'] }}</td></tr>
                            <tr><th>Siswa yang sudah ada (diperbarui)</th><td>{{ $hasil['sudah'] }}</td></tr>
                            @if ($hasil['disimpan'])
                                <tr><th>Kelas diatur</th><td>{{ $hasil['kelas'] }}</td></tr>
                                <tr><th>Kartu dipasang</th><td>{{ $hasil['kartu'] }}</td></tr>
                                <tr><th>Wali dihubungkan</th><td>{{ $hasil['wali'] }}</td></tr>
                            @endif
                        </table>
                        @if ($hasil['errors'])
                            <div class="small font-weight-bold text-danger mb-1">{{ count($hasil['errors']) }} kesalahan{{ count($hasil['errors']) >= 300 ? ' (300 pertama)' : '' }}:</div>
                            <ul class="small text-danger pl-3 mb-0" style="max-height:360px;overflow:auto">
                                @foreach ($hasil['errors'] as $e)<li>{{ $e }}</li>@endforeach
                            </ul>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
