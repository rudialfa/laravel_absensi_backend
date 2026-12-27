<?php

namespace App\Modules\NameCard\Http\Controllers;

use App\Modules\NameCard\Contracts\CardData;
use App\Modules\NameCard\Models\CardDesign;
use App\Modules\NameCard\Services\NameCardBilling;
use App\Modules\NameCard\Services\QrCardService;
use App\Modules\NameCard\Services\TemplateAccess;
use App\Modules\NameCard\Services\UserCardData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API kartu nama untuk aplikasi HP (company). Middleware: auth:sanctum + context:company.
 * Sengaja tanpa middleware langganan: kartu & QR tetap bisa dilihat walau langganan berhenti.
 */
class NameCardApiController
{
    /** GET /api/company/name-card/saya : desain, data, dan isi QR kartu milik pengguna yang login. */
    public function me(Request $request, CardData $data, QrCardService $cards): JsonResponse
    {
        $u = $request->user();
        if (! in_array($u->role, config('namecard.employee_roles', ['employee', 'hr']), true) || ! $u->is_active) {
            return response()->json(['status' => false, 'message' => 'Kartu nama hanya untuk karyawan perusahaan.'], 403);
        }

        $companyId = (int) $u->company_id;
        $design = CardDesign::where('company_id', $companyId)->orderByDesc('in_app')->orderByDesc('updated_at')->first()?->design;
        if ($design) {
            foreach ($design['sides'] as &$side) {
                foreach ($side['els'] as &$el) {
                    if ($el['t'] === 'image') {
                        $el['src'] = url($el['src']);
                    }
                }
            }
            unset($side, $el);
        }

        $company = $data->company($companyId);
        $company['logo'] = $company['logo'] ? url($company['logo']) : null;
        $employee = UserCardData::employee($u);
        $employee['photo'] = $employee['photo'] ? url($employee['photo']) : null;

        return response()->json([
            'status' => true,
            'message' => $design ? 'Kartu nama' : 'HR belum membuat desain kartu nama',
            'data' => [
                'qr' => ($kartuQr = $cards->forEmployee($companyId, (int) $u->id))->token,
                'qr_dynamic' => \App\Services\CompanyScan\QrDinamis::info($kartuQr), // C17: QR berganti tiap 30 detik
                'design' => $design,
                'company' => $company,
                'employee' => $employee,
            ],
        ]);
    }

    /** GET /api/company/name-card/paket : paket kartu nama perusahaan (khusus HR). */
    public function package(Request $request, TemplateAccess $access, NameCardBilling $billing): JsonResponse
    {
        $u = $request->user();
        if (! in_array($u->role, config('namecard.manager_roles', ['hr']), true)) {
            return response()->json(['status' => false, 'message' => 'Khusus HR.'], 403);
        }

        $companyId = (int) $u->company_id;
        $paket = $access->packageOf($companyId);
        $pending = $billing->tertunda($companyId);

        return response()->json([
            'status' => true,
            'data' => [
                'package' => $paket,
                'package_name' => config("namecard.packages.{$paket}.name"),
                'mode' => $access->mode($companyId),
                'prices' => $access->prices(),
                'upgrade' => ['basic' => $access->priceFor($companyId, 'basic'), 'premium' => $access->priceFor($companyId, 'premium')],
                'pending_invoice' => $pending ? [
                    'invoice_number' => $pending->invoice_number,
                    'package' => $billing->paketDari($pending),
                    'total_amount' => (float) $pending->total_amount,
                    'due_at' => $pending->due_at->toIso8601String(),
                ] : null,
                'web_url' => route('namecard.index'),
            ],
        ]);
    }
}
