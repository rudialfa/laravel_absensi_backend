{{-- B3: kartu paket harga. $daftar = paket dari SitePages::paket(), $aktif = tampil langsung, $id = id grup (tab) --}}
<div class="ws-kisi ws-paket-grup {{ ! empty($aktif) ? 'on' : '' }}" @isset($id) id="{{ $id }}" role="tabpanel" @endisset
    style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr))">
    @foreach ($daftar as $p)
        <div class="ws-paket {{ $p['populer'] ? 'pop' : '' }}">
            @if ($p['populer'])<span class="lencana">Paling dipilih</span>@endif
            <h3>{{ $p['nama'] }}</h3>
            @if ($p['gratis'])
                <div class="harga">Gratis</div>
                <div class="periode">coba {{ $p['hari'] }} hari</div>
                <div class="setara"></div>
            @else
                <div class="harga">{{ \App\Support\Web\SitePages::rupiah($p['harga']) }}</div>
                <div class="periode">{{ \App\Support\Web\SitePages::periode($p['hari']) }}</div>
                <div class="setara">
                    @if ($p['hemat']){{ $p['hemat'] }}@elseif ($p['per_bulan'])setara {{ \App\Support\Web\SitePages::rupiah($p['per_bulan']) }} / bulan @endif
                </div>
            @endif
            <p class="d">
                {{ $p['deskripsi'] ?: ($p['gratis'] ? 'Coba semua fitur tanpa biaya. Tidak perlu kartu kredit.' : 'Semua fitur sesuai jenis lembaga, aplikasi Android & dashboard web.') }}
                @if ($p['maks_siswa'])<br><b>Maksimal {{ number_format($p['maks_siswa'], 0, ',', '.') }} siswa aktif.</b>@endif
            </p>
            <a class="ws-btn {{ $p['populer'] ? 'ws-btn-utama' : 'ws-btn-garis' }}" href="{{ $p['gratis'] ? route('web.download') : route('web.contact') . '?keperluan=harga' }}"
                @if ($p['gratis']) target="_blank" rel="noopener" @endif>{{ $p['gratis'] ? 'Mulai coba gratis' : 'Pilih paket ini' }}</a>
        </div>
    @endforeach
</div>
