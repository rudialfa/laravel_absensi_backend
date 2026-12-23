@extends('layouts.tenant')
@section('title', 'Impor Jadwal Pelajaran')
@section('header-action')
    <a href="{{ route('school.web.schedules.index', array_filter(['semester' => $semester?->id])) }}" class="btn btn-outline-secondary">&laquo; Jadwal</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>1. Siapkan file</h4></div>
                <div class="card-body">
                    <p>Unduh template, isi satu baris per jam pelajaran, lalu simpan sebagai <b>.xlsx</b> atau <b>.csv</b>.</p>
                    <a href="{{ route('school.web.schedules.template') }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh template</a>
                    <ul class="small text-muted mt-3 mb-0 pl-3">
                        <li>Wajib: <b>kelas</b>, <b>hari</b>, <b>mulai</b>, <b>selesai</b>, <b>mapel</b> (nama atau kode), <b>guru</b> (email akun atau nama persis).</li>
                        <li>Opsional: <b>jam_ke</b> (3 atau 1-2), <b>ruang</b>, <b>unit</b> (bila nama kelas sama di beberapa unit).</li>
                        <li>Kelas = nama kelas di tahun ajaran semester tujuan.</li>
                        <li>File "Unduh" di halaman jadwal memakai kolom yang sama, jadi bisa diubah lalu diimpor lagi.</li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>2. Periksa, lalu simpan</h4></div>
                <div class="card-body">
                    @if ($ubah)
                        <form method="POST" action="{{ route('school.web.schedules.import.run') }}" enctype="multipart/form-data">
                            @csrf
                            <div class="form-group">
                                <label>Semester tujuan</label>
                                <select name="semester_id" class="form-control">
                                    @foreach ($semesters as $sm)<option value="{{ $sm->id }}" @selected($semester?->id === $sm->id)>{{ $sm->academicYear?->name }} smt {{ $sm->number }} ({{ $sm->name }})</option>@endforeach
                                </select>
                            </div>
                            <div class="form-group">
                                <input type="file" name="file" class="form-control @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv" required>
                                @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <small class="text-muted">Maksimal 5 MB. Ada satu saja kesalahan (termasuk jadwal bentrok), tidak ada yang disimpan.</small>
                            </div>
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="buatMapel" name="buat_mapel" value="1">
                                <label class="custom-control-label" for="buatMapel">Buat mata pelajaran yang belum ada</label>
                            </div>
                            <div class="custom-control custom-checkbox mb-3">
                                <input type="checkbox" class="custom-control-input" id="ganti" name="ganti" value="1">
                                <label class="custom-control-label" for="ganti">Ganti jadwal lama: jadwal aktif kelas-kelas di file dinonaktifkan dulu (impor ulang)</label>
                            </div>
                            <button name="simpan" value="0" class="btn btn-outline-primary"><i class="fas fa-search"></i> Periksa saja</button>
                            <button name="simpan" value="1" class="btn btn-primary" onclick="return confirm('Periksa lalu simpan semua baris bila tidak ada kesalahan?')"><i class="fas fa-save"></i> Periksa &amp; simpan</button>
                        </form>
                    @else
                        <p class="text-muted mb-0">Hanya admin sekolah yang bisa mengimpor jadwal.</p>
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
                            <tr><th>Jadwal {{ $hasil['disimpan'] ? 'dibuat' : 'siap dibuat' }}</th><td>{{ $hasil['dibuat'] }}</td></tr>
                            <tr><th>Mapel baru</th><td>{{ $hasil['mapel_baru'] }}</td></tr>
                            <tr><th>Jadwal lama dinonaktifkan</th><td>{{ $hasil['dinonaktifkan'] }}</td></tr>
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
