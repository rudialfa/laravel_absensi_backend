{{-- W9a: lencana nilai ngaji. Butuh $m (MutabaahYaumiyah) --}}
<span class="badge badge-{{ \App\Http\Controllers\Web\Pondok\PondokMutabaahController::NILAI_WARNA[$m->warna_keterangan] ?? 'light' }}">{{ $m->keterangan }}</span>
<span class="small text-muted">{{ $m->is_lanjut ? 'lanjut' : 'ulang' }}</span>
