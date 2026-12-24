{{-- C10: buat / lihat / edit laporan bulanan santri. $r = data API (null = baru) --}}
@extends('layouts.tenant')
@section('title', $r ? 'Laporan ' . ($r['period_label'] ?? '') : 'Buat Laporan Bulanan')
@php
    $bisa = ! $r || in_array($r['status'] ?? '', ['draft', 'rejected'], true);
    $kolom = ['target' => 'Target', 'achievement' => 'Pencapaian', 'problem' => 'Permasalahan', 'solution' => 'Penyelesaian'];
@endphp
@section('header-action')
    <a href="{{ route('santri.web.bulanan') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Kembali</a>
@endsection
@section('main')
    <div class="card" style="max-width:820px">
        <div class="card-header"><h4>{{ $r ? ($r['period_label'] ?? '') : 'Laporan baru' }}</h4>@if ($r)<div class="card-header-action">@include('pages.santri._status', ['s' => $r['status'] ?? 'draft'])</div>@endif</div>
        <div class="card-body">
            @if ($r && ! empty($r['approval_note']))
                <div class="alert alert-{{ ($r['status'] ?? '') === 'approved' ? 'success' : 'warning' }} small">Catatan ustadz{{ ! empty($r['approver']['name']) ? ' (' . $r['approver']['name'] . ')' : '' }}: {{ $r['approval_note'] }}</div>
            @endif
            @if ($r && ($r['status'] ?? '') === 'approved')<p>Nilai: <b>{{ $r['score'] ?? 0 }}</b></p>@endif
            @if ($bisa)
                <form method="POST" action="{{ $r ? route('santri.web.bulanan.update', $r['id']) : route('santri.web.bulanan.store') }}">
                    @csrf
                    @if (! $r)
                        <div class="form-group" style="max-width:240px"><label>Bulan laporan</label><input type="month" name="bulan" class="form-control" value="{{ old('bulan', $bulan) }}" max="{{ now()->format('Y-m') }}" required></div>
                    @endif
                    @foreach ($kolom as $k => $v)
                        <div class="form-group"><label>{{ $v }}</label><textarea name="{{ $k }}" class="form-control" rows="4" maxlength="5000" required>{{ old($k, $r[$k] ?? '') }}</textarea></div>
                    @endforeach
                    <button class="btn btn-light" name="submit" value="0"><i class="fas fa-save"></i> Simpan draft</button>
                    <button class="btn btn-primary" name="submit" value="1" onclick="return confirm('Kirim laporan ke ustadz? Setelah dikirim tidak bisa diedit sampai ustadz menolak.')"><i class="fas fa-paper-plane"></i> Simpan & kirim ke ustadz</button>
                </form>
                @if ($r && ($r['status'] ?? '') === 'draft')
                    <form method="POST" action="{{ route('santri.web.bulanan.destroy', $r['id']) }}" class="mt-3" onsubmit="return confirm('Hapus draft laporan ini?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light text-danger"><i class="fas fa-trash"></i> Hapus draft</button></form>
                @endif
            @else
                @foreach ($kolom as $k => $v)<div class="small text-muted">{{ $v }}</div><p class="wrap">{{ $r[$k] ?? '' }}</p>@endforeach
                @if (! empty($r['attachment_url']))<a href="{{ $r['attachment_url'] }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> Lampiran</a>@endif
            @endif
        </div>
    </div>
@endsection
