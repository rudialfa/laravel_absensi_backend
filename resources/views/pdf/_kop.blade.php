{{-- C3: kop surat lembaga. Pakai: @include('pdf._kop') atau @include('pdf._kop', ['kop' => $kop]).
     sembunyikanLogoLama = true: logo & nama lembaga di kepala lama disembunyikan supaya tidak dobel. --}}
@php
    $kopLembaga = $kop ?? \App\Support\Pdf\Kop::untuk($company ?? ($user->company ?? ($santri->company ?? null)));
@endphp
@if (! empty($kopLembaga['nama']))
    <table class="kop-lembaga" style="width:100%; border-collapse:collapse; margin:0 0 10px 0; border:none; border-bottom:3px double #222;">
        <tr>
            @if (! empty($kopLembaga['logo']))
                <td style="width:62px; padding:0 10px 6px 0; vertical-align:middle; border:none; background:none;">
                    <img src="{{ $kopLembaga['logo'] }}" style="max-width:58px; max-height:58px;" alt="Logo">
                </td>
            @endif
            <td style="vertical-align:middle; padding:0 0 6px 0; border:none; background:none; text-align:{{ empty($kopLembaga['logo']) ? 'center' : 'left' }};">
                <div style="font-size:15px; font-weight:bold; text-transform:uppercase; color:#111; letter-spacing:0.3px;">{{ $kopLembaga['nama'] }}</div>
                @if (! empty($kopLembaga['alamat']))<div style="font-size:9px; color:#333; margin-top:2px;">{{ $kopLembaga['alamat'] }}</div>@endif
                @if (! empty($kopLembaga['kontak']))<div style="font-size:9px; color:#333;">{{ $kopLembaga['kontak'] }}</div>@endif
            </td>
        </tr>
    </table>
    @if (! empty($sembunyikanLogoLama))
        <style>.header img.logo { display: none; } .header .company-name { display: none; }</style>
    @endif
@endif
