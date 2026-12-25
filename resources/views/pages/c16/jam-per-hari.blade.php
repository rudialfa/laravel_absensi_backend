{{-- C16: jam kerja per hari (Senin-Minggu). Dipakai di web HR (Lokasi & Jam Absen) dan web pondok (Pengaturan). --}}
@php($jk = \App\Support\JamKerja::daftar($c))
<div class="card" id="jam-per-hari">
    <div class="card-header"><h4>Jam kerja per hari</h4></div>
    <form method="POST" action="{{ $aksi }}">@csrf @method('PUT')
        <div class="card-body">
            <p class="text-muted small mb-3">
                Atur bila jamnya berbeda di hari tertentu, misalnya Sabtu 08:00-12:00, supaya pulang jam 12 tidak dihitung pulang cepat.
                Jam yang sama dengan jam bawaan ({{ $jk['default_time_in'] ?? '--:--' }}-{{ $jk['default_time_out'] ?? '--:--' }}) otomatis mengikuti jam bawaan.
                @if ($c->type === 'company') Karyawan yang punya shift khusus / grup shift (termasuk shift malam) tetap memakai jam shift-nya. @endif
            </p>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Hari</th><th class="text-center">Hari kerja</th><th>Jam masuk</th><th>Jam pulang</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($jk['days'] as $h)
                            @php($n = $h['day'])
                            <tr>
                                <td class="align-middle font-weight-bold">{{ $h['label'] }}</td>
                                <td class="text-center align-middle">
                                    <div class="custom-control custom-checkbox d-inline-block">
                                        <input type="checkbox" class="custom-control-input" id="jk{{ $n }}" name="kerja[]" value="{{ $n }}" @checked(old('kerja') ? in_array((string) $n, (array) old('kerja'), true) : $h['is_work_day'])>
                                        <label class="custom-control-label" for="jk{{ $n }}"></label>
                                    </div>
                                </td>
                                <td><input type="time" name="masuk[{{ $n }}]" class="form-control form-control-sm" value="{{ old("masuk.$n", $h['time_in']) }}"></td>
                                <td><input type="time" name="pulang[{{ $n }}]" class="form-control form-control-sm" value="{{ old("pulang.$n", $h['time_out']) }}"></td>
                                <td class="align-middle">@if ($h['custom'])<span class="badge badge-info">khusus</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <small class="text-muted d-block mt-2">Hari tanpa centang = libur (tidak dihitung tidak hadir). Berlaku untuk absen sesudah disimpan; absen yang sudah tercatat tidak diubah.</small>
        </div>
        <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan jam per hari</button></div>
    </form>
</div>
