{{-- C8: form pencapaian sore. Butuh $id; opsional $lama --}}
@php $lama = $lama ?? []; $capai = array_key_exists('is_achieved', $lama) ? (! empty($lama['is_achieved']) ? '1' : '0') : '1'; @endphp
<form method="POST" action="{{ route('karyawan.harian.update', $id) }}" enctype="multipart/form-data" class="mt-2">
    @csrf<input type="hidden" name="mode" value="sore">
    <div class="form-group"><textarea name="achievement" class="form-control" rows="3" minlength="3" maxlength="5000" placeholder="Apa yang sudah dikerjakan hari ini" required>{{ $lama['achievement'] ?? '' }}</textarea></div>
    <div class="form-group mb-2">
        <label class="mr-3"><input type="radio" name="is_achieved" value="1" @checked($capai === '1')> Target tercapai</label>
        <label><input type="radio" name="is_achieved" value="0" @checked($capai === '0')> Tidak tercapai</label>
    </div>
    <div class="form-group"><input name="reason_not_achieved" class="form-control" maxlength="2000" placeholder="Alasan bila tidak tercapai" value="{{ $lama['reason_not_achieved'] ?? '' }}"></div>
    <div class="form-group"><input type="file" name="attachment" accept="image/jpeg,image/png" class="form-control-file"></div>
    <button class="btn btn-primary btn-block"><i class="fas fa-save"></i> Simpan pencapaian</button>
</form>
