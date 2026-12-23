@extends('layouts.tenant')
@section('title', 'Hari Libur Pondok')
@php $C = \App\Http\Controllers\Web\Pondok\PondokHolidayController::class; @endphp
@section('header-action')
    <a href="{{ route('pondok.web.holidays.pdf', ['tahun' => $tahun]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body pb-2">
                    <form class="form-inline" method="GET"><label class="mr-2">Tahun</label>
                        <input type="number" name="tahun" class="form-control mr-2" min="2020" max="2099" value="{{ $tahun }}" style="width:110px"><button class="btn btn-primary">Tampilkan</button></form>
                </div>
                <div class="card-body p-0">
                    <table class="table table-striped table-sm mb-0">
                        <thead><tr><th>Tanggal</th><th>Nama</th><th>Jenis</th><th>Keterangan</th><th></th></tr></thead>
                        @forelse ($rows as $h)
                            <tr><td>{{ $h->period_label }}</td><td class="font-weight-bold">{{ $h->name }}</td><td>{{ $C::JENIS[$h->type] ?? $h->type }}</td><td class="small wrap">{{ $h->note }}</td>
                                <td class="text-right"><a href="{{ route('pondok.web.holidays.edit', $h->id) }}" class="btn btn-sm btn-outline-primary">Ubah</a>
                                    <form method="POST" action="{{ route('pondok.web.holidays.destroy', $h->id) }}" class="d-inline" onsubmit="return confirm('Hapus hari libur ini?')">@csrf @method('DELETE')
                                        <button class="btn btn-sm btn-link text-danger">Hapus</button></form></td></tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada hari libur di tahun {{ $tahun }}.</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Tambah hari libur</h4></div>
                @include('pages.pondok.holidays._form', ['h' => null, 'aksi' => route('pondok.web.holidays.store')])
            </div>
            <small class="text-muted">Hari libur tidak dihitung "tidak hadir" di rekap absensi santri.</small>
        </div>
    </div>
@endsection
