{{-- C11: kepala halaman anak + tab. Butuh $a, $aktif --}}
<div class="card mb-3"><div class="card-body py-3 d-flex flex-wrap align-items-center">
    <div class="mr-auto">
        <h5 class="mb-0">{{ $a['name'] }}</h5>
        <div class="text-muted small">{{ $a['school']['name'] ?? '' }}@if ($a['class']) &middot; Kelas {{ $a['class'] }}@endif @if ($a['nis']) &middot; NIS {{ $a['nis'] }}@endif @if ($a['relationship']) &middot; Anda: {{ ucfirst($a['relationship']) }}@endif</div>
    </div>
    <ul class="nav nav-pills mt-2 mt-md-0">
        <li class="nav-item"><a class="nav-link {{ $aktif === 'hadir' ? 'active' : '' }}" href="{{ route('wali.web.child', $a['id']) }}">Kehadiran</a></li>
        <li class="nav-item"><a class="nav-link {{ $aktif === 'poin' ? 'active' : '' }}" href="{{ route('wali.web.child.points', $a['id']) }}">Poin</a></li>
        <li class="nav-item"><a class="nav-link {{ $aktif === 'izin' ? 'active' : '' }}" href="{{ route('wali.web.child.leaves', $a['id']) }}">Izin</a></li>
        @if ($a['is_boarding'])
            <li class="nav-item"><a class="nav-link {{ $aktif === 'asrama' ? 'active' : '' }}" href="{{ route('wali.web.child.boarding', $a['id']) }}">Izin Asrama</a></li>
        @endif
    </ul>
</div></div>
@if (! empty($kunci))
    <div class="alert alert-warning"><i class="fas fa-lock"></i> {{ $kunci }}</div>
@endif
