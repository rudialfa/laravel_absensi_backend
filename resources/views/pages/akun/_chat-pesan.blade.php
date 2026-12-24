@php $tglSebelum = null; @endphp
@forelse ($pesan as $m)
    @if (($m['date_label'] ?? null) && $m['date_label'] !== $tglSebelum)
        <div class="text-center my-2"><span class="badge badge-light">{{ $m['date_label'] }}</span></div>
        @php $tglSebelum = $m['date_label']; @endphp
    @endif
    <div class="d-flex mb-2 {{ $m['is_mine'] ? 'justify-content-end' : '' }}" id="pesan-{{ $m['id'] }}">
        <div class="p-2 rounded {{ $m['is_mine'] ? 'bg-primary text-white' : 'bg-white border' }}" style="max-width:75%">
            @if (! empty($m['reply_to']))
                <div class="small border-left pl-2 mb-1" style="opacity:.8">{{ $m['reply_to']['sender'] ?? '' }}: {{ \Illuminate\Support\Str::limit((string) ($m['reply_to']['body'] ?? '…'), 60) }}</div>
            @endif
            @if ($m['is_deleted'])
                <i class="small">🚫 Pesan ini dihapus</i>
            @else
                @foreach ($m['attachments'] ?? [] as $a)
                    @if (($a['type'] ?? '') === 'video')
                        <video src="{{ $a['file_url'] }}" controls style="max-width:260px;max-height:220px" class="d-block mb-1 rounded"></video>
                    @else
                        <a href="{{ $a['file_url'] }}" target="_blank"><img src="{{ $a['file_url'] }}" alt="Lampiran" style="max-width:260px;max-height:220px" class="d-block mb-1 rounded"></a>
                    @endif
                @endforeach
                @if ($m['body'] !== null && $m['body'] !== '')<div style="white-space:pre-wrap;word-break:break-word">{{ $m['body'] }}</div>@endif
            @endif
            <div class="small text-right" style="opacity:.75">
                {{ $m['time'] ?? '' }} @if ($m['is_edited'] && ! $m['is_deleted'])· diedit @endif
                @if ($m['is_mine'] && ! $m['is_deleted'])
                    {!! $m['is_read'] ? '<i class="fas fa-check-double" title="Dibaca"></i>' : '<i class="fas fa-check" title="Terkirim"></i>' !!}
                    <a href="#" class="text-white ml-1 aksi-pesan" data-id="{{ $m['id'] }}" data-body="{{ $m['body'] }}" data-teks="{{ $m['type'] === 'text' ? 1 : 0 }}" title="Edit / hapus"><i class="fas fa-ellipsis-h"></i></a>
                @endif
            </div>
        </div>
    </div>
@empty
    <div class="text-center text-muted py-5">Belum ada pesan. Sapa duluan!</div>
@endforelse
