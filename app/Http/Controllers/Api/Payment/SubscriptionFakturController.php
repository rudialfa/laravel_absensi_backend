<?php

namespace App\Http\Controllers\Api\Payment;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionInvoice;
use App\Support\Faktur;
use Illuminate\Http\Request;

/** C13: GET /api/v1/subscriptions/invoices/{id}/faktur - PDF faktur tagihan LUNAS untuk aplikasi HP (penanggung jawab billing). */
class SubscriptionFakturController extends Controller
{
    public function __invoke(Request $request, int $id)
    {
        $u = $request->user();
        if (! $u->company || ! $u->isBillingManager()) {
            return response()->json(['success' => false, 'message' => 'Faktur hanya bisa diunduh penanggung jawab billing lembaga.'], 403);
        }
        $inv = SubscriptionInvoice::where('company_id', $u->company_id)->find($id);
        if (! $inv) {
            return response()->json(['success' => false, 'message' => 'Tagihan tidak ditemukan.'], 404);
        }
        if (! Faktur::bolehDiunduh($inv)) {
            return response()->json(['success' => false, 'message' => 'Faktur hanya tersedia untuk tagihan yang sudah lunas.'], 422);
        }

        return Faktur::unduh($inv);
    }
}
