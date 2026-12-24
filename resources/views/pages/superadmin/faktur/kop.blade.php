@extends('layouts.app')

@section('title', 'Kop Faktur')

@section('main')
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <div class="section-header-back">
                <a href="{{ route('superadmin.invoices.index') }}" class="btn btn-icon"><i class="fas fa-arrow-left"></i></a>
            </div>
            <h1>Kop Faktur</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                <div class="breadcrumb-item"><a href="{{ route('superadmin.invoices.index') }}">Invoice</a></div>
                <div class="breadcrumb-item">Kop Faktur</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            <p class="text-muted">Kop ini dicetak di <b>faktur pembelian PDF</b> (hanya tagihan lunas) yang diunduh lembaga dari web / aplikasi HP dan oleh superadmin.
                Kolom yang kosong memakai <b>Identitas Aplikasi</b> (nama, logo, email & WhatsApp dukungan) atau tidak dicetak. Perubahan berlaku untuk semua faktur yang diunduh sesudahnya.</p>

            <div class="row">
                <div class="col-lg-7">
                    <form method="POST" action="{{ route('superadmin.faktur.kop.update') }}" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="card">
                            <div class="card-header"><h4>Isi kop</h4></div>
                            <div class="card-body">
                                @foreach ($kolom as $k => [$label, $maks])
                                    <div class="form-group">
                                        <label for="{{ $k }}">{{ $label }}</label>
                                        @if (in_array($k, ['faktur_alamat', 'faktur_catatan'], true))
                                            <textarea id="{{ $k }}" name="{{ $k }}" class="form-control @error($k) is-invalid @enderror" maxlength="{{ $maks }}" style="height: 80px">{{ old($k, $m[$k] ?? '') }}</textarea>
                                        @else
                                            <input id="{{ $k }}" type="{{ $k === 'faktur_email' ? 'email' : 'text' }}" name="{{ $k }}" class="form-control @error($k) is-invalid @enderror" maxlength="{{ $maks }}" value="{{ old($k, $m[$k] ?? '') }}"
                                                placeholder="{{ ['faktur_nama' => $kop['nama'], 'faktur_telepon' => \App\Support\Brand::supportWhatsapp(), 'faktur_email' => \App\Support\Brand::supportEmail(), 'faktur_npwp' => 'contoh 01.234.567.8-901.000'][$k] ?? '' }}">
                                        @endif
                                        @error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        @if ($k === 'faktur_nama')<small class="text-muted">Kosong = nama dari Identitas Aplikasi ({{ \App\Support\Brand::name() }}).</small>@endif
                                        @if ($k === 'faktur_catatan')<small class="text-muted">Contoh: info rekening, kebijakan pengembalian, atau ucapan terima kasih.</small>@endif
                                    </div>
                                @endforeach

                                <div class="form-group">
                                    <label>Logo faktur</label>
                                    <div class="d-flex align-items-center" style="gap: 14px">
                                        <div style="width: 120px; height: 64px; border: 1px dashed #cdd3d8; border-radius: 8px; display: flex; align-items: center; justify-content: center; background: #fafbfd">
                                            @if ($logoUrl)<img src="{{ $logoUrl }}" alt="" style="max-width: 90%; max-height: 80%">@else<span class="small text-muted">tanpa logo</span>@endif
                                        </div>
                                        <div class="flex-fill">
                                            <input type="file" name="logo" accept="image/png,image/jpeg" class="form-control-file @error('logo') is-invalid @enderror">
                                            @error('logo')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                            <small class="text-muted d-block">PNG / JPG maks 2 MB. {{ $logoKhusus ? 'Sekarang memakai logo khusus faktur.' : 'Kosong = logo dari Identitas Aplikasi (bila PNG / JPG).' }}</small>
                                            @if ($logoKhusus)
                                                <div class="custom-control custom-checkbox mt-1">
                                                    <input type="checkbox" class="custom-control-input" id="hapus_logo" name="hapus_logo" value="1">
                                                    <label class="custom-control-label small" for="hapus_logo">Hapus logo khusus, kembali ke logo Identitas Aplikasi</label>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer text-right">
                                <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="col-lg-5">
                    <div class="card">
                        <div class="card-header"><h4>Yang tercetak sekarang</h4></div>
                        <div class="card-body">
                            <div style="border-bottom: 2px solid #1E40AF; padding-bottom: 10px; display: flex; gap: 12px; align-items: center">
                                @if ($logoUrl)<img src="{{ $logoUrl }}" alt="" style="max-height: 46px; max-width: 120px">@endif
                                <div>
                                    <div style="font-weight: 700; color: #1E40AF; font-size: 16px">{{ $kop['nama'] }}</div>
                                    <div class="small text-muted" style="line-height: 1.45">
                                        @if ($kop['alamat']){!! nl2br(e($kop['alamat'])) !!}<br>@endif
                                        {{ implode('  ·  ', array_filter([$kop['telepon'] ? 'WA/Telp ' . $kop['telepon'] : null, $kop['email'], $kop['situs']])) }}
                                        @if ($kop['npwp'])<br>NPWP {{ $kop['npwp'] }}@endif
                                    </div>
                                </div>
                            </div>
                            @if ($kop['catatan'])<p class="small mt-3 mb-0">{!! nl2br(e($kop['catatan'])) !!}</p>@endif
                            @if ($contoh)
                                <a href="{{ route('superadmin.faktur.unduh', $contoh) }}" class="btn btn-outline-primary btn-block mt-3"><i class="fas fa-file-pdf"></i> Unduh contoh faktur (tagihan lunas terbaru)</a>
                            @else
                                <p class="small text-muted mt-3 mb-0">Belum ada tagihan lunas untuk contoh.</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
