@extends('layouts.tenant')
@section('title', $u->name)
@section('header-action')
    <a href="{{ route('school.web.staff.index') }}" class="btn btn-outline-secondary">&laquo; Guru &amp; staf</a>
    @if ($ubah)<a href="{{ route('school.web.staff.edit', $u->id) }}" class="btn btn-primary"><i class="fas fa-edit"></i> Ubah</a>@endif
@endsection
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\StaffController::class;
        $hari = \App\Models\School\ClassSchedule::HARI;
        $warnaKartu = ['aktif' => 'success', 'hilang' => 'danger', 'rusak' => 'warning', 'nonaktif' => 'light'];
    @endphp
    @if ($sandi)
        <div class="alert alert-warning">
            <div class="font-weight-bold">{{ $sandi['judul'] }} untuk {{ $sandi['email'] }} (hanya ditampilkan sekali):</div>
            <div style="font-size:1.6rem;letter-spacing:.15rem;font-family:monospace">{{ $sandi['sandi'] }}</div>
            <div class="small">Catat / berikan langsung ke pegawai. Minta pegawai mengganti password setelah login.</div>
        </div>
    @endif
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>{{ $C::PERAN[$u->role] ?? $u->role }}</h4>
                    <div class="card-header-action">{!! $u->is_active ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">nonaktif</span>' !!}</div></div>
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <tr><th style="width:40%">Email</th><td>{{ $u->email }}</td></tr>
                        <tr><th>No. HP</th><td>{{ $u->phone }}</td></tr>
                        <tr><th>Unit</th><td>{{ $s?->unit?->name ?? 'Semua unit' }}</td></tr>
                        <tr><th>Jabatan</th><td>{{ $s?->position }}</td></tr>
                        <tr><th>Status kepegawaian</th><td>{{ $s?->employment_status }}</td></tr>
                        <tr><th>NIP / NUPTK</th><td>{{ $s?->nip }}{{ $s?->nuptk ? ' / ' . $s->nuptk : '' }}</td></tr>
                        <tr><th>NIK</th><td>{{ \App\Support\School\Biodata::samarkan($s?->nik) }}</td></tr>
                        <tr><th>Jenis kelamin</th><td>{{ ['L' => 'Laki-laki', 'P' => 'Perempuan'][$s?->gender] ?? '' }}</td></tr>
                        <tr><th>Tempat, tanggal lahir</th><td>{{ $s?->birth_place }}{{ $s?->birth_date ? ', ' . $s->birth_date->format('d/m/Y') : '' }}</td></tr>
                        <tr><th>Agama / pendidikan</th><td>{{ ucfirst((string) $s?->religion) }}{{ $s?->education_level ? ' / ' . strtoupper($s->education_level) : '' }}</td></tr>
                        <tr><th>Mulai bertugas</th><td>{{ $s?->joined_at?->format('d/m/Y') }}</td></tr>
                    </table>
                </div>
                @if ($ubah && ! $diriSendiri)
                    <div class="card-footer">
                        @if ($u->is_active)
                            <form method="POST" action="{{ route('school.web.staff.reset-password', $u->id) }}" class="d-inline" onsubmit="return confirm('Buat password baru? Password lama & semua sesi login (aplikasi HP) langsung tidak berlaku.')">@csrf<button class="btn btn-warning btn-sm"><i class="fas fa-key"></i> Reset password</button></form>
                            <form method="POST" action="{{ route('school.web.staff.deactivate', $u->id) }}" class="d-inline" onsubmit="return confirm('Nonaktifkan {{ addslashes($u->name) }}? Ia tidak bisa login lagi.')">@csrf<button class="btn btn-outline-danger btn-sm">Nonaktifkan</button></form>
                        @else
                            <form method="POST" action="{{ route('school.web.staff.activate', $u->id) }}" class="d-inline">@csrf<button class="btn btn-success btn-sm">Aktifkan lagi</button></form>
                        @endif
                    </div>
                @endif
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Tugas</h4></div>
                <div class="card-body">
                    <p class="mb-1">Wali kelas: {{ $perwalian->pluck('name')->implode(', ') ?: '–' }}</p>
                    <p class="mb-1">Jam mengajar aktif semester ini: {{ $jamMengajar }} @if ($jamMengajar)<a href="{{ route('school.web.schedules.index', ['guru' => $u->id]) }}" class="small">lihat jadwal</a>@endif</p>
                    <p class="mb-1">Pembina kegiatan: {{ $kegiatan->pluck('name')->implode(', ') ?: '–' }}</p>
                    <p class="mb-0">Pengasuh asrama: {{ $asrama->pluck('name')->implode(', ') ?: '–' }}</p>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Absensi {{ $bulan->translatedFormat('F Y') }}</h4>
                    <div class="card-header-action"><a href="{{ route('school.web.staff-attendance.recap') }}" class="btn btn-sm btn-light">Rekap</a></div></div>
                <div class="card-body">
                    @foreach (['hadir' => 'success', 'terlambat' => 'warning', 'izin' => 'info', 'sakit' => 'primary', 'dinas' => 'primary', 'alpa' => 'danger'] as $st => $w)
                        <span class="badge badge-{{ $w }} mr-1 mb-1">{{ $st }} {{ $rekap[$st] ?? 0 }}</span>
                    @endforeach
                    <div class="small text-muted mt-1">Total terlambat {{ $telat }} menit.</div>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Kartu RFID</h4></div>
                <div class="card-body">
                    @forelse ($kartu as $k)
                        <div class="mb-1"><code>{{ $k->uid }}</code> <span class="badge badge-{{ $warnaKartu[$k->status] ?? 'light' }}">{{ $k->status }}</span>
                            <span class="small text-muted">{{ $k->issued_at?->format('d/m/Y') }}{{ $k->deactivated_reason ? ' · ' . $k->deactivated_reason : '' }}</span></div>
                    @empty
                        <p class="text-muted mb-2">Belum punya kartu. Tanpa kartu, absen pegawai hanya bisa diisi admin.</p>
                    @endforelse
                    @if ($ubah && $u->is_active)
                        <form method="POST" action="{{ route('school.web.staff.card', $u->id) }}" class="form-inline mt-2">
                            @csrf
                            <input type="text" name="uid" class="form-control form-control-sm mr-2" maxlength="32" required autocomplete="off" placeholder="Tempel kartu / UID">
                            <button class="btn btn-sm btn-primary">{{ $kartu->firstWhere('status', 'aktif') ? 'Ganti kartu' : 'Pasang kartu' }}</button>
                        </form>
                        <small class="text-muted">Kartu lama otomatis nonaktif (diganti). Kartu hilang / rusak dinonaktifkan dari menu Kartu RFID.</small>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card" id="jadwal-kerja">
        <div class="card-header"><h4>Jadwal kerja</h4></div>
        <form method="POST" action="{{ route('school.web.staff.schedule', $u->id) }}">
            @csrf @method('PUT')
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Hari</th><th>Masuk kerja</th><th>Jam masuk</th><th>Terlambat sesudah</th><th>Pulang paling awal</th><th>Jam pulang</th></tr></thead>
                    <tbody>
                    @foreach ($hari as $n => $nama)
                        @php $j = $jadwalKerja->get($n); @endphp
                        <tr>
                            <td>{{ $nama }}</td>
                            <td>@if ($ubah)<input type="checkbox" name="hari[{{ $n }}][masuk]" value="1" @checked($j)>@else{{ $j ? 'ya' : '' }}@endif</td>
                            @foreach (\App\Models\School\StaffSchedule::JAM as $kol)
                                <td>@if ($ubah)<input type="time" name="hari[{{ $n }}][{{ $kol }}]" class="form-control form-control-sm" style="width:120px" value="{{ $j?->{$kol} ? substr($j->{$kol}, 0, 5) : '' }}">@else{{ $j?->{$kol} ? substr($j->{$kol}, 0, 5) : '' }}@endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer">
                <small class="text-muted d-block mb-2">{{ $jadwalKerja->isEmpty() ? 'Belum ada jadwal pribadi: pegawai memakai jam pegawai bawaan unit (menu Jam Sekolah & Libur).' : 'Pegawai hanya wajib masuk di hari yang dicentang. Jam kosong = memakai jam bawaan unit.' }}
                    Kosongkan semua centang lalu simpan untuk kembali ke jam bawaan.</small>
                @if ($ubah)<button class="btn btn-primary">Simpan jadwal kerja</button>@endif
            </div>
        </form>
    </div>
@endsection
