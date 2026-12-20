<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyLeaveController;
use App\Http\Controllers\Api\HrCompany\HrCompanyOvertimeRequestController;
use App\Http\Controllers\Api\HrCompany\HrCompanyPermissionController;
use App\Http\Controllers\Controller;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/**
 * W1: persetujuan izin, cuti, lembur dari web HR.
 * Memanggil controller API yang SAMA dengan aplikasi HP: aturan, hitung ulang telat, dan notifikasi ke karyawan tetap satu sumber.
 */
class HrApprovalController extends Controller
{
    public const JENIS = [
        'izin' => ['api' => HrCompanyPermissionController::class, 'catatan' => 'note', 'judul' => 'Izin', 'route' => 'hr.permissions'],
        'cuti' => ['api' => HrCompanyLeaveController::class, 'catatan' => 'approval_note', 'judul' => 'Cuti', 'route' => 'hr.leaves'],
        'lembur' => ['api' => HrCompanyOvertimeRequestController::class, 'catatan' => 'approval_note', 'judul' => 'Lembur', 'route' => 'hr.overtimes'],
    ];

    public const STATUS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'canceled' => 'Dibatalkan'];

    public function index(Request $request)
    {
        $jenis = $this->jenis($request);
        $j = self::JENIS[$jenis];
        $request->query->set('per_page', 20);
        $hasil = ApiBridge::json(fn () => app()->call([app($j['api']), 'index']));
        abort_unless($hasil['ok'], $hasil['code'] ?: 500, ApiBridge::pesan($hasil));

        $hal = $hasil['body']['data'] ?? [];

        return view('pages.hr.approvals-index', [
            'jenis' => $jenis, 'j' => $j,
            'rows' => array_map(fn ($x) => self::rapikan($jenis, $x), $hal['data'] ?? []),
            'hal' => ['sekarang' => (int) ($hal['current_page'] ?? 1), 'akhir' => (int) ($hal['last_page'] ?? 1), 'total' => (int) ($hal['total'] ?? 0)],
            'counts' => $hasil['body']['counts'] ?? [],
        ]);
    }

    public function show(Request $request, int $id)
    {
        $jenis = $this->jenis($request);
        $j = self::JENIS[$jenis];
        $hasil = ApiBridge::json(fn () => app()->call([app($j['api']), 'show'], ['id' => $id]));
        abort_unless($hasil['ok'], $hasil['code'] ?: 404, ApiBridge::pesan($hasil, 'Data tidak ditemukan.'));
        $data = $hasil['body']['data'] ?? [];

        return view('pages.hr.approvals-show', ['jenis' => $jenis, 'j' => $j, 'r' => self::rapikan($jenis, $data), 'mentah' => $data]);
    }

    public function approve(Request $request, int $id)
    {
        return $this->putuskan($request, $this->jenis($request), $id, 'approve');
    }

    public function reject(Request $request, int $id)
    {
        return $this->putuskan($request, $this->jenis($request), $id, 'reject');
    }

    /**
     * Jenis (izin / cuti / lembur) diambil dari nilai bawaan route, BUKAN dari argumen method:
     * Laravel mengirim parameter route ke controller berurutan ({id} dulu, baru nilai bawaan).
     */
    private function jenis(Request $request): string
    {
        $j = (string) $request->route('jenis');
        abort_unless(isset(self::JENIS[$j]), 404);

        return $j;
    }

    private function putuskan(Request $request, string $jenis, int $id, string $aksi)
    {
        $j = self::JENIS[$jenis];
        $request->validate(['catatan' => $aksi === 'reject' ? ['required', 'string', 'min:3', 'max:500'] : ['nullable', 'string', 'max:500']],
            ['catatan.required' => 'Alasan penolakan wajib diisi.', 'catatan.min' => 'Alasan penolakan minimal 3 huruf.'], ['catatan' => 'catatan']);
        $request->merge([$j['catatan'] => $request->input('catatan')]);
        $hasil = ApiBridge::json(fn () => app()->call([app($j['api']), $aksi], ['id' => $id]));

        return redirect()->route($j['route'] . '.show', $id)
            ->with($hasil['ok'] ? 'success' : 'error', ApiBridge::pesan($hasil, $hasil['ok'] ? 'Tersimpan.' : 'Gagal diproses.'));
    }

    /** Bentuk seragam untuk tampilan dari 3 jenis data API. */
    public static function rapikan(string $jenis, array $x): array
    {
        $status = $x['status'] ?? 'pending';
        if ($jenis === 'izin') {
            $tgl = ($x['date_permission'] ?? '') . (! empty($x['end_date']) && $x['end_date'] !== ($x['date_permission'] ?? null) ? ' s/d ' . $x['end_date'] : '');
            $jam = ! empty($x['start_time']) ? ' · ' . $x['start_time'] . (! empty($x['end_time']) ? '–' . $x['end_time'] : '') : '';

            return self::baris($x, $status, $x['type_label'] ?? $x['type'] ?? '-', $tgl . $jam, ($x['total_days'] ?? 1) . ' hari', $x['image_url'] ?? null);
        }
        if ($jenis === 'cuti') {
            $tgl = ($x['start_date'] ?? '') . (($x['end_date'] ?? null) && $x['end_date'] !== ($x['start_date'] ?? null) ? ' s/d ' . $x['end_date'] : '');

            return self::baris($x, $status, $x['type_label'] ?? $x['type'] ?? '-', $tgl, ($x['total_days'] ?? 1) . ' hari', $x['attachment_url'] ?? null);
        }

        return self::baris($x, $status, 'Lembur', ($x['date_label'] ?? $x['date'] ?? '') . ' · ' . ($x['start_time'] ?? '') . '–' . ($x['end_time'] ?? ''),
            $x['duration_label'] ?? (($x['minutes'] ?? 0) . ' menit'), $x['evidence_image_url'] ?? null);
    }

    private static function baris(array $x, string $status, string $jenis, string $tanggal, string $lama, ?string $lampiran): array
    {
        return [
            'id' => (int) ($x['id'] ?? 0),
            'nama' => $x['user']['name'] ?? '-',
            'jabatan' => trim(($x['user']['position'] ?? '') . (! empty($x['user']['department']) ? ' · ' . $x['user']['department'] : '')),
            'jenis' => $jenis,
            'tanggal' => $tanggal,
            'lama' => $lama,
            'alasan' => $x['reason'] ?? '',
            'status' => $status,
            'status_label' => self::STATUS[$status] ?? $status,
            'lampiran' => $lampiran,
            'oleh' => $x['approved_by']['name'] ?? null,
            'pada' => is_scalar($x['approved_at'] ?? null) ? $x['approved_at'] : null,
            'catatan' => $x['approval_note'] ?? null,
            'diajukan' => is_scalar($x['created_at'] ?? null) ? $x['created_at'] : null,
        ];
    }
}
