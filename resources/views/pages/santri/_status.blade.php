{{-- C10: lencana status. Butuh $s --}}
@php $peta = ['pending' => ['warning', 'Menunggu ustadz'], 'approved' => ['success', 'Disetujui'], 'rejected' => ['danger', 'Ditolak'], 'draft' => ['light', 'Draft'], 'submitted' => ['info', 'Menunggu review ustadz'], 'canceled' => ['secondary', 'Dibatalkan']]; @endphp
<span class="badge badge-{{ $peta[$s][0] ?? 'light' }}">{{ $peta[$s][1] ?? $s }}</span>
