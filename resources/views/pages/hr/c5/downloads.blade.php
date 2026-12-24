{{-- C5: unduhan PDF berkop (web HR) --}}
@extends('layouts.tenant')
@section('title', 'Unduhan PDF')
@php
    $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $tahunIni = (int) now()->year;
@endphp
@section('main')
    <p class="text-muted small">Semua unduhan berbentuk PDF dengan kop perusahaan. Absensi, rekap bulanan, data karyawan, laporan kerja, KPI, payroll & pinjaman diunduh dari halamannya masing-masing.</p>
    <div class="row">
        @foreach ($jenis as $k => [$judul, $ket, , $isian, $status])
            <div class="col-md-6 col-xl-4 mb-3"><div class="card h-100 mb-0"><div class="card-body d-flex flex-column">
                <h6 class="mb-1"><i class="fas fa-file-pdf text-danger"></i> {{ $judul }}</h6>
                <div class="small text-muted mb-3">{{ $ket }}</div>
                <form method="GET" action="{{ route('hr.downloads.get', $k) }}" class="mt-auto">
                    <div class="form-row">
                        @if (in_array('bulan', $isian, true))
                            <div class="col"><select name="bulan" class="form-control form-control-sm mb-2">
                                @if ($k !== 'lembur')<option value="">Semua bulan</option>@endif
                                @foreach ($namaBulan as $n => $b)<option value="{{ $n }}" @selected($k === 'lembur' && $n === (int) now()->month)>{{ $b }}</option>@endforeach
                            </select></div>
                        @endif
                        @if (in_array('tahun', $isian, true))
                            <div class="col"><select name="tahun" class="form-control form-control-sm mb-2">
                                @for ($t = $tahunIni + 1; $t >= max(2020, $tahunIni - 5); $t--)<option value="{{ $t }}" @selected($t === $tahunIni)>{{ $t }}</option>@endfor
                            </select></div>
                        @endif
                        @if ($status)
                            <div class="col"><select name="status" class="form-control form-control-sm mb-2">
                                <option value="">Semua status</option>
                                @foreach ($status as $sv => $sl)<option value="{{ $sv }}">{{ $sl }}</option>@endforeach
                            </select></div>
                        @endif
                    </div>
                    <button class="btn btn-sm btn-danger btn-block"><i class="fas fa-file-pdf"></i> Unduh PDF</button>
                </form>
            </div></div></div>
        @endforeach
    </div>
@endsection
