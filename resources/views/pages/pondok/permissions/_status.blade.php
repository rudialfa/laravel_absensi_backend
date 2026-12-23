{{-- W9a: lencana status izin santri. Butuh $v (null = menunggu, true = disetujui, false = ditolak) --}}
@if ($v === null)<span class="badge badge-warning">menunggu</span>@elseif ($v)<span class="badge badge-success">disetujui</span>@else<span class="badge badge-danger">ditolak</span>@endif
