{{-- H1: baris biaya hardware pada rincian tagihan (dipanggil dari invoices/show) --}}
@foreach (\App\Models\Hardware\InvoiceItem::where('invoice_id', $invoice->id)->orderBy('id')->get() as $hwItem)
    <tr>
        <td>
            {{ $hwItem->description }}
            @if ($hwItem->period_start)
                <div class="text-small text-muted">{{ $hwItem->period_start->format('d M Y') }} – {{ optional($hwItem->period_end)->format('d M Y') }}</div>
            @endif
        </td>
        <td class="text-right">{{ 'Rp ' . number_format((float) $hwItem->amount, 0, ',', '.') }}</td>
    </tr>
@endforeach
