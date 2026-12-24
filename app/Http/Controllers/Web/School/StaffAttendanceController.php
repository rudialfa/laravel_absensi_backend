<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolAttendanceController as ApiAbsen;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\SchoolStaff;
use App\Models\School\StaffAttendance;
use App\Models\User;
use App\Services\School\ReportService;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use DomainException;
use Illuminate\Http\Request;

/**
 * W5: absensi guru & staf - harian (isi / koreksi status lewat API PUT staff/{id}/attendance), rekap + Excel.
 */
class StaffAttendanceController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const LABEL = ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'dinas' => 'Dinas',
        'alpa' => 'Alpa', 'belum_tercatat' => 'Belum tercatat'];

    public const PERAN = ['admin' => 'Admin', 'kepsek' => 'Kepala sekolah', 'guru' => 'Guru', 'staf' => 'Staf', 'musyrif' => 'Musyrif'];

    /** Sama seperti API GET attendance/staff: pegawai aktif + yang sudah punya catatan pada tanggal itu. */
    private function harian(string $tgl): array
    {
        $catat = StaffAttendance::where('date', $tgl)->get()->keyBy('user_id');
        $tz = $this->zonaSekolah();

        return User::where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $catat->keys()))
            ->orderBy('name')->get(['id', 'name', 'role'])
            ->map(function (User $u) use ($catat, $tz) {
                $c = $catat->get($u->id);

                return [
                    'id' => $u->id, 'nama' => $u->name, 'role' => $u->role,
                    'status'  => $c?->status ?? 'belum_tercatat',
                    'masuk'   => $c?->check_in_at?->setTimezone($tz)->format('H:i') ?? '',
                    'pulang'  => $c?->check_out_at?->setTimezone($tz)->format('H:i') ?? '',
                    'telat'   => (int) ($c?->late_minutes ?? 0),
                    'catatan' => (string) ($c?->notes ?? ''),
                    'sumber'  => (string) ($c?->source ?? ''),
                ];
            })->all();
    }

    public function index(Request $request)
    {
        $tgl = $this->tanggalDari($request);
        $baris = $this->harian($tgl);

        return view('pages.school.staff-attendance.index', [
            'tgl' => $tgl, 'hariIni' => $this->hariIni(), 'baris' => $baris,
            'ringkas' => array_count_values(array_column($baris, 'status')), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function save(Request $request)
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'tanggal'   => 'required|date_format:Y-m-d',
            'status'    => 'required|array',
            'status.*'  => 'nullable|in:' . implode(',', StaffAttendance::STATUS),
            'catatan'   => 'sometimes|array',
            'catatan.*' => 'nullable|string|max:255',
        ]);
        $kembali = route('school.web.staff-attendance.index', ['tanggal' => $data['tanggal']]);
        if ($data['tanggal'] > $this->hariIni()) {
            return redirect($kembali)->with('error', 'Absensi tidak boleh diisi untuk tanggal yang akan datang. Untuk izin ke depan, pakai pengajuan izin.');
        }

        $sekarang = collect($this->harian($data['tanggal']))->keyBy('id');
        $ubah = 0;
        $gagal = [];
        foreach ($data['status'] as $uid => $status) {
            $lama = $sekarang->get((int) $uid);
            if (! $lama || $status === null || $status === '') {
                continue;
            }
            $catatan = trim((string) ($data['catatan'][$uid] ?? ''));
            if ($status === $lama['status'] && $catatan === $lama['catatan']) {
                continue;
            }
            $h = $this->api($request, ApiAbsen::class, 'setStaff', ['userId' => (int) $uid],
                ['date' => $data['tanggal'], 'status' => $status, 'notes' => $catatan === '' ? null : $catatan]);
            if ($h['ok']) {
                $ubah++;
            } else {
                $gagal[] = $lama['nama'] . ': ' . $this->pesanApi($h, 'gagal');
            }
        }

        if ($gagal) {
            return redirect($kembali)->with('error', "{$ubah} absensi disimpan. Gagal " . count($gagal) . ': ' . implode('; ', array_slice($gagal, 0, 5)));
        }

        return redirect($kembali)->with('success', $ubah ? "{$ubah} absensi guru & staf disimpan." : 'Tidak ada perubahan.');
    }

    private function rekap(string $dari, string $sampai): array
    {
        return app(ReportService::class)->staffRecap((int) SchoolContext::id(), $dari, $sampai);
    }

    public function recap(Request $request)
    {
        [$dari, $sampai] = $this->rentangDari($request);
        try {
            $rows = $this->rekap($dari, $sampai);
            $pesan = null;
        } catch (DomainException $e) {
            [$rows, $pesan] = [[], $e->getMessage()];
        }

        return view('pages.school.staff-attendance.recap', ['dari' => $dari, 'sampai' => $sampai, 'rows' => $rows, 'pesan' => $pesan]);
    }

    public function export(Request $request)
    {
        [$dari, $sampai] = $this->rentangDari($request);
        try {
            $rows = $this->rekap($dari, $sampai);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return \App\Support\Pdf\PdfTabel::unduh("rekap_absensi_guru_staf_{$dari}_{$sampai}", 'Guru & staf',
            ['Nama', 'Peran', 'Hadir', 'Terlambat', 'Menit terlambat', 'Izin', 'Sakit', 'Dinas', 'Alpa', 'Total tercatat'],
            array_map(fn ($r) => [$r['nama'], self::PERAN[$r['role']] ?? $r['role'], $r['hadir'], $r['terlambat'], $r['menit_terlambat'],
                $r['izin'], $r['sakit'], $r['dinas'], $r['alpa'], $r['total_tercatat']], $rows));
    }
}
