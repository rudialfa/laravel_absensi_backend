{{-- W5: lencana status absensi. Butuh $st --}}
@php
    $warna = ['hadir' => 'success', 'terlambat' => 'warning', 'izin' => 'info', 'sakit' => 'primary', 'dinas' => 'primary', 'alpa' => 'danger',
        'belum_tercatat' => 'light', 'libur' => 'secondary', 'nanti' => 'light'];
    $label = ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'dinas' => 'Dinas', 'alpa' => 'Alpa',
        'belum_tercatat' => 'Belum tercatat', 'libur' => 'Libur', 'nanti' => '–'];
@endphp
<span class="badge badge-{{ $warna[$st] ?? 'light' }}">{{ $label[$st] ?? $st }}</span>
