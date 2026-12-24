{{-- C8: buat / lihat / edit laporan bulanan. $r = data API (null = baru), $bulan = 'Y-m' untuk laporan baru --}}
@extends('layouts.tenant')
@section('title', $r ? 'Laporan ' . ($r['period_label'] ?? '') : 'Buat Laporan Bulanan')
@php
    $bisa = ! $r || ! empty($r['can_edit']);
    $kolom = ['target' => 'Target', 'achievement' => 'Pencapaian', 'problem' => 'Permasalahan', 'solution' => 'Penyelesaian'];
@endphp
@section('header-action')
    <a href="{{ route('karyawan.bulanan') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Kembali</a>
@endsection
@section('main')
    <div class="card" style="max-width:820px">
        <div class="card-header">
            <h4>{{ $r ? ($r['period_label'] ?? '') : 'Laporan baru' }}</h4>
            @if ($r)<div class="card-header-action">@include('pages.karyawan.c8._status', ['s' => $r['status'] ?? 'draft'])</div>@endif
        </div>
        <div class="card-body">
            @if ($r && ! empty($r['approval_note']))
                <div class="alert alert-{{ ($r['status'] ?? '') === 'approved' ? 'success' : 'warning' }} small">Catatan HR{{ ! empty($r['approved_by']['name']) ? ' (' . $r['approved_by']['name'] . ')' : '' }}: {{ $r['approval_note'] }}</div>
            @endif
            @if ($r && ($r['status'] ?? '') === 'approved')
                <p>Nilai: <b>{{ $r['score'] ?? 0 }}</b></p>
            @endif
            @if ($bisa)
                <form method="POST" action="{{ $r ? route('karyawan.bulanan.update', $r['id']) : route('karyawan.bulanan.store') }}" enctype="multipart/form-data">
                    @csrf
                    @if (! $r)
                        <div class="form-group" style="max-width:240px"><label>Bulan laporan</label><input type="month" name="bulan" class="form-control" value="{{ old('bulan', $bulan) }}" max="{{ now()->format('Y-m') }}" required></div>
                    @endif
                    @foreach ($kolom as $k => $v)
                        <div class="form-group"><label>{{ $v }}</label><textarea name="{{ $k }}" class="form-control" rows="4" maxlength="5000" required>{{ old($k, $r[$k] ?? '') }}</textarea></div>
                    @endforeach
                    <div class="form-group"><label>Lampiran <small class="text-muted">(JPG/PNG/PDF, maks 5 MB, opsional)</small></label><input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf" class="form-control-file">
                        @if ($r && ! empty($r['attachment_url']))
                            <div class="small mt-1"><a href="{{ $r['attachment_url'] }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> lampiran sekarang</a>
                                <label class="ml-3 mb-0"><input type="checkbox" name="remove_attachment" value="1"> hapus lampiran</label></div>
                        @endif
                    </div>
                    <button class="btn btn-light" name="submit" value="0"><i class="fas fa-save"></i> Simpan draft</button>
                    <button class="btn btn-primary" name="submit" value="1" onclick="return confirm('Kirim laporan ke HR? Setelah dikirim tidak bisa diedit sampai HR menolak.')"><i class="fas fa-paper-plane"></i> Simpan & kirim ke HR</button>
                </form>
                @if ($r && ! empty($r['can_delete']))
                    <form method="POST" action="{{ route('karyawan.bulanan.destroy', $r['id']) }}" class="mt-3" onsubmit="return confirm('Hapus draft laporan ini?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light text-danger"><i class="fas fa-trash"></i> Hapus draft</button></form>
                @endif
            @else
                @foreach ($kolom as $k => $v)
                    <div class="small text-muted">{{ $v }}</div><p class="wrap">{{ $r[$k] ?? '' }}</p>
                @endforeach
                @if (! empty($r['attachment_url']))<a href="{{ $r['attachment_url'] }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> Lampiran</a>@endif
                @if (! empty($r['submitted_at']))<p class="small text-muted mt-3 mb-0">Dikirim {{ $r['submitted_at'] }}</p>@endif
            @endif
        </div>
    </div>
@endsection
