{{-- C8: isi laporan hari ini. Butuh $r (data API) --}}
<div class="small text-muted">Target pagi</div>
<p class="wrap">{{ $r['target'] ?? '' }}@if (! empty($r['attachment_url'])) <a href="{{ $r['attachment_url'] }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> lampiran</a> @endif</p>
@if (($r['achievement'] ?? null) === null)
    @if (! empty($r['can_update']))
        <details class="mb-3"><summary class="small text-primary">Ubah target</summary>
            <form method="POST" action="{{ route('karyawan.harian.update', $r['id']) }}" class="mt-2">
                @csrf<input type="hidden" name="mode" value="target">
                <textarea name="target" class="form-control mb-2" rows="3" minlength="3" maxlength="5000" required>{{ $r['target'] ?? '' }}</textarea>
                <button class="btn btn-sm btn-light">Simpan target</button>
            </form>
        </details>
        <hr>
        <h6>Pencapaian sore</h6>
        @include('pages.karyawan.c8._harian-sore', ['id' => (int) $r['id']])
    @endif
@else
    <div class="small text-muted">Pencapaian sore</div>
    <p class="wrap mb-1">{{ $r['achievement'] }}</p>
    <span class="badge badge-{{ ! empty($r['is_achieved']) ? 'success' : 'danger' }}">{{ ! empty($r['is_achieved']) ? 'Target tercapai' : 'Target tidak tercapai' }}</span>
    @if (! empty($r['reason_not_achieved']))<div class="small text-muted mt-1">Alasan: {{ $r['reason_not_achieved'] }}</div>@endif
    @if (! empty($r['can_update']))
        <details class="mt-3"><summary class="small text-primary">Perbaiki pencapaian</summary>
            @include('pages.karyawan.c8._harian-sore', ['id' => (int) $r['id'], 'lama' => $r])
        </details>
    @endif
@endif
