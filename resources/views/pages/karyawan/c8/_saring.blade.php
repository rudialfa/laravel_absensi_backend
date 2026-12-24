{{-- C8: saring status. Butuh $pilihan = [kunci => label] --}}
<div class="mb-3">
    <a href="{{ url()->current() }}" class="btn btn-sm {{ request('status') ? 'btn-light' : 'btn-primary' }}">Semua</a>
    @foreach ($pilihan as $k => $v)
        <a href="{{ url()->current() }}?status={{ $k }}" class="btn btn-sm {{ request('status') === $k ? 'btn-primary' : 'btn-light' }}">{{ $v }}</a>
    @endforeach
</div>
