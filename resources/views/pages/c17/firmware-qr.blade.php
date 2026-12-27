{{-- C17: firmware alat scan QR (ESP32-CAM), channel qr-cam. Dipakai di /superadmin/absen-scan. --}}
@php($fwQr = \App\Models\School\Firmware::where('channel', \App\Http\Controllers\Api\Company\Scan\ScanFirmwareController::CHANNEL)->orderByDesc('build')->limit(20)->get())
<div class="card" id="firmware-qr">
    <div class="card-header"><h4>Firmware alat QR (update jarak jauh)</h4></div>
    <form method="POST" action="{{ route('superadmin.scan.firmware.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-4">
                    <label>File .bin (hasil Export Compiled Binary)</label>
                    <input type="file" name="file" class="form-control" accept=".bin" required>
                </div>
                <div class="form-group col-md-2">
                    <label>Build</label>
                    <input type="number" name="build" class="form-control" min="1" required value="{{ old('build') }}" placeholder="FW_BUILD">
                </div>
                <div class="form-group col-md-2">
                    <label>Versi</label>
                    <input type="text" name="version" class="form-control" maxlength="30" required value="{{ old('version') }}" placeholder="FW_VERSION">
                </div>
                <div class="form-group col-md-4">
                    <label>Catatan</label>
                    <input type="text" name="notes" class="form-control" maxlength="500" value="{{ old('notes') }}">
                </div>
            </div>
            <label class="mb-0"><input type="checkbox" name="activate" value="1"> Langsung aktifkan (semua alat QR akan memperbarui diri)</label>
            <small class="text-muted d-block mt-1">Build harus sama persis dengan FW_BUILD di sketch. Maksimal {{ \App\Services\School\FirmwareService::MAX_KB }} KB.
                Uji dulu di satu alat lewat USB sebelum diaktifkan untuk semua.</small>
        </div>
        <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-upload"></i> Unggah firmware</button></div>
    </form>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-striped mb-0">
                <thead><tr><th>Build</th><th>Versi</th><th>Ukuran</th><th>MD5</th><th>Diunggah</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($fwQr as $f)
                        <tr>
                            <td>{{ $f->build }}</td>
                            <td>{{ $f->version }}</td>
                            <td>{{ number_format($f->size / 1024, 0, ',', '.') }} KB</td>
                            <td><code>{{ substr($f->md5, 0, 8) }}</code></td>
                            <td class="small">{{ $f->created_at?->format('d M Y H:i') }}{{ $f->notes ? ' · ' . $f->notes : '' }}</td>
                            <td>@if ($f->is_active)<span class="badge badge-success">aktif</span>@else<span class="badge badge-secondary">tidak aktif</span>@endif</td>
                            <td class="text-nowrap">
                                @unless ($f->is_active)
                                    <form method="POST" action="{{ route('superadmin.scan.firmware.activate', $f->id) }}" class="d-inline" onsubmit="return confirm('Aktifkan build {{ $f->build }} untuk semua alat QR?')">@csrf <button class="btn btn-sm btn-outline-primary">Aktifkan</button></form>
                                    <form method="POST" action="{{ route('superadmin.scan.firmware.destroy', $f->id) }}" class="d-inline" onsubmit="return confirm('Hapus build {{ $f->build }}?')">@csrf @method('DELETE') <button class="btn btn-sm btn-light">Hapus</button></form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">Belum ada firmware alat QR.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
