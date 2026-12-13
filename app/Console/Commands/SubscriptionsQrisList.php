<?php

namespace App\Console\Commands;

use App\Models\QrisPayment;
use Illuminate\Console\Command;

/**
 * S8b: daftar transaksi QRIS langganan terbaru (pengganti sementara halaman superadmin).
 *
 *   php artisan subscriptions:qris-list
 *   php artisan subscriptions:qris-list --status=pending --limit=50
 */
class SubscriptionsQrisList extends Command
{
    protected $signature = 'subscriptions:qris-list {--status= : pending | paid | expired | cancelled} {--limit=20}';

    protected $description = 'Daftar transaksi QRIS langganan terbaru';

    public function handle(): int
    {
        $daftar = QrisPayment::with(['company:id,name', 'invoice:id,invoice_number,status'])
            ->when($this->option('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        if ($daftar->isEmpty()) {
            $this->line('(belum ada transaksi QRIS)');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Order ID', 'Lembaga', 'Nominal', 'Status', 'Invoice', 'Berlaku s/d', 'Dibayar', 'Via'],
            $daftar->map(fn (QrisPayment $q) => [
                $q->id,
                $q->order_id,
                mb_substr((string) $q->company?->name, 0, 30),
                number_format((float) $q->amount, 0, ',', '.'),
                $q->status,
                ($q->invoice?->invoice_number ?? '-') . ' (' . ($q->invoice?->status ?? '-') . ')',
                $q->expired_at?->format('d/m H:i') ?? '-',
                $q->paid_at?->format('d/m H:i') ?? '-',
                $q->paid_via ?? '-',
            ])->all()
        );

        return self::SUCCESS;
    }
}
