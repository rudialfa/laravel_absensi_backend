{{-- C11: lencana status (absen / izin / izin asrama). Butuh $s --}}
@php $peta = ['hadir' => ['success', 'Hadir'], 'terlambat' => ['warning', 'Terlambat'], 'izin' => ['info', 'Izin'], 'sakit' => ['primary', 'Sakit'], 'alpa' => ['danger', 'Alpa'],
    'menunggu' => ['warning', 'Menunggu'], 'disetujui' => ['success', 'Disetujui'], 'ditolak' => ['danger', 'Ditolak'], 'dibatalkan' => ['secondary', 'Dibatalkan'],
    'keluar' => ['info', 'Sedang keluar'], 'selesai' => ['light', 'Selesai']]; @endphp
<span class="badge badge-{{ $peta[$s][0] ?? 'light' }}">{{ $peta[$s][1] ?? $s }}</span>
