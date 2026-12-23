@extends('layouts.tenant')
@section('title', $m ? 'Ubah catatan ngaji' : 'Catat ngaji')
@php
    $M = \App\Models\MutabaahYaumiyah::class;
    $nilai = old('keterangan', $m?->keterangan);
    $lanjutAwal = old('lanjut', $m ? ($m->is_lanjut === \App\Models\MutabaahYaumiyah::hitungIsLanjut((string) $m->keterangan) ? '' : ($m->is_lanjut ? '1' : '0')) : '');
@endphp
@section('header-action')
    <a href="{{ route('pondok.web.mutabaah.index', ['tanggal' => $tgl]) }}" class="btn btn-outline-secondary">&laquo; Mutaba'ah</a>
@endsection
@section('main')
    <form method="POST" action="{{ $m ? route('pondok.web.mutabaah.update', $m->id) : route('pondok.web.mutabaah.store') }}" style="max-width:760px">
        @csrf @if ($m) @method('PUT') @endif
        <div class="card">
            <div class="card-body">
                @if ($m)
                    <p><b>{{ $m->santri?->name }}</b> &middot; {{ $m->tanggal->translatedFormat('l, d F Y') }} <span class="small text-muted">(santri & tanggal tidak bisa diubah)</span></p>
                @else
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Santri <span class="text-danger">*</span></label>
                            <select name="santri_id" class="form-control @error('santri_id') is-invalid @enderror" required onchange="if (this.value) location.href='{{ route('pondok.web.mutabaah.create') }}?santri=' + this.value + '&tanggal={{ $tgl }}&sesi={{ $sesi }}'">
                                <option value="">Pilih santri</option>
                                @foreach ($santriList as $s)<option value="{{ $s->id }}" @selected((int) old('santri_id', $santriId) === $s->id)>{{ $s->name }}{{ $s->department ? ' · ' . $s->department : '' }}</option>@endforeach
                            </select>@error('santri_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="form-group col-md-3"><label>Tanggal</label><input type="date" name="tanggal" class="form-control" required max="{{ now()->toDateString() }}" value="{{ old('tanggal', $tgl) }}"></div>
                        <div class="form-group col-md-3"><label>Sesi</label><select name="sesi" class="form-control">
                            @foreach ($M::SEMUA_SESI as $s)<option value="{{ $s }}" @selected(old('sesi', $sesi) === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
                    </div>
                    @if ($posisi)
                        <div class="alert alert-light py-2">Terakhir: <b>{{ $posisi['terakhir']->label_posisi }}</b> ({{ $posisi['terakhir']->keterangan }}, {{ $posisi['terakhir']->is_lanjut ? 'lanjut' : 'ulang' }},
                            {{ $posisi['terakhir']->tanggal->format('d/m/Y') }} {{ $posisi['terakhir']->label_sesi }}). Form diisi dengan posisi berikutnya.</div>
                    @elseif ($santriId)
                        <div class="alert alert-light py-2">Santri ini belum punya catatan ngaji.</div>
                    @endif
                @endif
                @if ($m)<input type="hidden" name="sesi" value="{{ $m->sesi }}">@endif
                <div class="form-row">
                    <div class="form-group col-md-3"><label>Kitab</label><select name="kitab" class="form-control">
                        @foreach ($M::SEMUA_KITAB as $k)<option value="{{ $k }}" @selected(old('kitab', $m?->kitab ?? $posisi['kitab'] ?? 'iqro') === $k)>{{ ucfirst($k) }}</option>@endforeach</select></div>
                    <div class="form-group col-md-3"><label>Jilid</label><input type="number" name="jilid" class="form-control @error('jilid') is-invalid @enderror" min="1" max="7" required value="{{ old('jilid', $m?->jilid ?? $posisi['jilid'] ?? 1) }}">@error('jilid')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-group col-md-3"><label>Halaman dari</label><input type="number" name="halaman_dari" class="form-control @error('halaman_dari') is-invalid @enderror" min="1" required value="{{ old('halaman_dari', $m?->halaman_dari ?? $posisi['halaman_dari'] ?? 1) }}">@error('halaman_dari')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-group col-md-3"><label>sampai</label><input type="number" name="halaman_sampai" class="form-control @error('halaman_sampai') is-invalid @enderror" min="1" value="{{ old('halaman_sampai', $m?->halaman_sampai) }}">@error('halaman_sampai')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Nilai <span class="text-danger">*</span></label><select name="keterangan" class="form-control @error('keterangan') is-invalid @enderror" required>
                        <option value="">Pilih nilai</option>
                        @foreach ($M::SEMUA_NILAI as $n)<option value="{{ $n }}" @selected($nilai === $n)>{{ $n }} ({{ in_array($n, $M::NILAI_LANJUT, true) ? 'lanjut' : 'ulang' }})</option>@endforeach</select>
                        @error('keterangan')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-group col-md-4"><label>Lanjut / ulang</label><select name="lanjut" class="form-control">
                        <option value="" @selected($lanjutAwal === '')>Otomatis dari nilai</option><option value="1" @selected($lanjutAwal === '1')>Lanjut halaman</option><option value="0" @selected($lanjutAwal === '0')>Ulang halaman ini</option></select></div>
                </div>
                <div class="form-group mb-0"><label>Catatan</label><textarea name="catatan" class="form-control" rows="2" maxlength="500" style="height:auto">{{ old('catatan', $m?->catatan) }}</textarea></div>
            </div>
            <div class="card-footer text-right">
                @unless ($m)<button name="lagi" value="1" class="btn btn-outline-primary">Simpan &amp; catat santri lain</button>@endunless
                <button class="btn btn-primary">Simpan</button>
            </div>
        </div>
    </form>
@endsection
