{{-- W1: navigasi halaman sederhana. Butuh $hal = ['sekarang','akhir','total'] --}}
@if ($hal['akhir'] > 1)
    <nav class="d-flex justify-content-between align-items-center mt-3 no-print">
        <small class="text-muted">Halaman {{ $hal['sekarang'] }} dari {{ $hal['akhir'] }} &middot; {{ $hal['total'] }} data</small>
        <ul class="pagination mb-0">
            <li class="page-item {{ $hal['sekarang'] <= 1 ? 'disabled' : '' }}">
                <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $hal['sekarang'] - 1]) }}">&laquo; Sebelumnya</a>
            </li>
            <li class="page-item {{ $hal['sekarang'] >= $hal['akhir'] ? 'disabled' : '' }}">
                <a class="page-link" href="{{ request()->fullUrlWithQuery(['page' => $hal['sekarang'] + 1]) }}">Berikutnya &raquo;</a>
            </li>
        </ul>
    </nav>
@endif
