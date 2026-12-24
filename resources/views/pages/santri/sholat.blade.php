{{-- C10: jadwal sholat hari ini (kota lembaga) --}}
@extends('layouts.tenant')
@section('title', 'Jadwal Sholat')
@php $nama = ['fajr' => 'Subuh', 'dzuhur' => 'Dzuhur', 'ashar' => 'Ashar', 'maghrib' => 'Maghrib', 'isya' => 'Isya']; $w = (array) ($d['waktu'] ?? []); @endphp
@section('main')
    @if (! $ok)
        <div class="alert alert-light">{{ $pesan }}</div>
    @else
        <div class="card" style="max-width:480px">
            <div class="card-header"><h4>{{ $d['city'] ?? '' }} · {{ \Illuminate\Support\Carbon::parse($d['date'] ?? now())->format('d/m/Y') }}</h4></div>
            <div class="card-body p-0"><table class="table mb-0">
                @foreach ($nama as $k => $v)<tr class="{{ ($d['berikutnya'] ?? '') === $k ? 'table-primary font-weight-bold' : '' }}"><td>{{ $v }}</td><td class="text-right">{{ $w[$k] ?? '–' }}</td></tr>@endforeach
            </table></div>
        </div>
    @endif
@endsection
