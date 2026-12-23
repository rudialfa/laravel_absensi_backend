{{-- B3: pita ajakan di bawah halaman --}}
<section class="ws-bagian" style="padding-top:20px">
    <div class="ws-wrap">
        <div class="ws-ajak ws-anim">
            <div>
                <h2>{{ $judul ?? \App\Support\Web\SiteContent::nilai('beranda', 'cta_title') }}</h2>
                <p>{{ $isi ?? \App\Support\Web\SiteContent::nilai('beranda', 'cta_subtitle') }}</p>
            </div>
            <div class="aksi">
                <a class="ws-btn ws-btn-terang" href="{{ route('web.download') }}" target="_blank" rel="noopener">{!! \App\Support\Web\Ikon::svg('putar') !!} Unduh aplikasi</a>
                @php($waAjak = \App\Support\Web\SitePages::kontak()['wa_url'])
                @if ($waAjak)
                    <a class="ws-btn ws-btn-hantu" href="{{ $waAjak }}" target="_blank" rel="noopener">{!! \App\Support\Web\Ikon::svg('chat') !!} Chat WhatsApp</a>
                @else
                    <a class="ws-btn ws-btn-hantu" href="{{ route('web.contact') }}">Hubungi kami</a>
                @endif
            </div>
        </div>
    </div>
</section>
