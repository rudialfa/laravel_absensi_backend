{{-- C8: lencana status pengajuan. Butuh $s --}}
@php $warna = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'canceled' => 'secondary', 'draft' => 'light', 'submitted' => 'info']; @endphp
<span class="badge badge-{{ $warna[$s] ?? 'light' }}">{{ (\App\Http\Controllers\Web\Karyawan\KaryawanPengajuanController::STATUS + ['draft' => 'Draft', 'submitted' => 'Menunggu review HR'])[$s] ?? $s }}</span>
