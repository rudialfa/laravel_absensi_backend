{{-- C5: hari kerja & notifikasi otomatis (web HR) --}}
@extends('layouts.tenant')
@section('title', 'Hari Kerja & Notifikasi')
@php
    $hariLabel = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
    $kerja = array_map('intval', (array) old('work_days', $s['work_days'] ?? []));
    $notif = (array) ($s['notification'] ?? []);
@endphp
@section('main')
    <form method="POST" action="{{ route('hr.settings.notifications.update') }}">
        @csrf @method('PUT')
        <div class="card">
            <div class="card-header"><h4>Hari kerja</h4></div>
            <div class="card-body">
                @foreach ($hariLabel as $n => $l)
                    <div class="custom-control custom-checkbox custom-control-inline">
                        <input type="checkbox" class="custom-control-input" id="hari{{ $n }}" name="work_days[]" value="{{ $n }}" @checked(in_array($n, $kerja, true))>
                        <label class="custom-control-label" for="hari{{ $n }}">{{ $l }}</label>
                    </div>
                @endforeach
                <div class="small text-muted mt-2">Hari di luar hari kerja tidak dihitung "tanpa keterangan" di rekap. Jam masuk / pulang bawaan: {{ substr((string) ($s['time_in'] ?? ''), 0, 5) ?: '–' }} – {{ substr((string) ($s['time_out'] ?? ''), 0, 5) ?: '–' }} (<a href="{{ route('hr.settings.attendance') }}">ubah</a>).</div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h4>Notifikasi otomatis</h4></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th style="width:70px">Aktif</th><th>Notifikasi</th><th style="width:220px">Waktu</th></tr></thead>
                    <tbody>
                    @foreach ($label as $k => [$judul, $ket])
                        @php $v = (array) ($notif[$k] ?? []); @endphp
                        <tr>
                            <td class="align-middle">
                                <div class="custom-control custom-switch">
                                    <input type="hidden" name="notif[{{ $k }}][x]" value="1">
                                    <input type="checkbox" class="custom-control-input" id="n_{{ $k }}" name="notif[{{ $k }}][enabled]" value="1" @checked(! empty($v['enabled']))>
                                    <label class="custom-control-label" for="n_{{ $k }}"></label>
                                </div>
                            </td>
                            <td class="align-middle"><b>{{ $judul }}</b><div class="small text-muted">{{ $ket }}</div></td>
                            <td class="align-middle">
                                @if (array_key_exists('minutes_before', $v))
                                    <div class="input-group input-group-sm"><input type="number" min="0" max="180" name="notif[{{ $k }}][minutes_before]" class="form-control" value="{{ $v['minutes_before'] }}"><div class="input-group-append"><span class="input-group-text">menit sebelum</span></div></div>
                                @elseif (array_key_exists('minutes_after', $v))
                                    <div class="input-group input-group-sm"><input type="number" min="0" max="240" name="notif[{{ $k }}][minutes_after]" class="form-control" value="{{ $v['minutes_after'] }}"><div class="input-group-append"><span class="input-group-text">menit sesudah</span></div></div>
                                @elseif (array_key_exists('time', $v))
                                    <input type="time" name="notif[{{ $k }}][time]" class="form-control form-control-sm" value="{{ substr((string) $v['time'], 0, 5) }}">
                                @else
                                    <span class="text-muted small">langsung</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between">
                <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
            </div>
        </div>
    </form>
    <form method="POST" action="{{ route('hr.settings.notifications.reset') }}" onsubmit="return confirm('Kembalikan hari kerja & semua notifikasi ke bawaan?')">
        @csrf
        <button class="btn btn-link text-danger p-0"><i class="fas fa-undo"></i> Kembalikan ke bawaan</button>
    </form>
@endsection
