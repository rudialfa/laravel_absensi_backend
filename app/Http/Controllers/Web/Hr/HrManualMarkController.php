<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendancePhotoService;
use App\Services\AttendanceRuleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * C5: HR menandai absen masuk / pulang karyawan lewat web.
 * Di aplikasi HP wajah karyawan dicocokkan; di web tidak bisa, jadi wajib FOTO karyawan + LOKASI HR di dalam radius kantor
 * + alasan. Tercatat jujur: face_verified = false, cara absen "hr_web", catatan "Ditandai HR ... lewat web (tanpa cocok wajah)".
 * Aturan jam, shift, izin, telat & pulang cepat memakai AttendanceRuleService yang sama dengan absen karyawan di HP.
 */
class HrManualMarkController extends Controller
{
    public const CARA = 'hr_web';

    public function __construct(private AttendanceRuleService $rules, private AttendancePhotoService $photos) {}

    public function index(Request $request)
    {
        $c = $request->user()->company;
        $hari = Carbon::today()->toDateString();
        $karyawan = User::where('company_id', $c->id)->where('role', 'employee')->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'position', 'department']);
        $absen = Attendance::where('company_id', $c->id)->whereDate('date', $hari)->whereIn('user_id', $karyawan->pluck('id'))
            ->get()->keyBy('user_id');

        return view('pages.hr.c5.mark', [
            'company' => $c, 'karyawan' => $karyawan, 'absen' => $absen, 'tanggal' => Carbon::today(),
            'radiusM' => (int) round($this->rules->radiusMeters($c)), 'pilih' => (int) $request->query('karyawan'),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'employee_id' => 'required|integer',
            'aksi' => 'required|in:masuk,pulang',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'alasan' => 'required|string|min:5|max:300',
            'foto' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'latitude.required' => 'Lokasi Anda belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.',
            'longitude.required' => 'Lokasi Anda belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.',
            'foto.required' => 'Foto karyawan wajib diambil.',
            'foto.max' => 'Ukuran foto maksimal 5 MB.',
            'alasan.required' => 'Tulis alasan absen ditandai HR (mis. HP karyawan rusak).',
            'alasan.min' => 'Alasan minimal 5 huruf.',
        ]);

        $hr = $request->user();
        $c = $hr->company;
        $karyawan = User::where('company_id', $c->id)->where('role', 'employee')->where('is_active', true)->find((int) $d['employee_id']);
        if (! $karyawan) {
            return back()->withInput()->with('error', 'Karyawan tidak ditemukan di perusahaan ini (atau sudah nonaktif).');
        }

        $jarak = $this->rules->distanceMeters($c, (float) $d['latitude'], (float) $d['longitude']);
        $radius = $this->rules->radiusMeters($c);
        if ($jarak > $radius) {
            return back()->withInput()->with('error', sprintf('Lokasi Anda di luar radius kantor (%s m, batas %s m). Tandai absen manual hanya bisa dilakukan dari kantor.',
                number_format($jarak, 0, ',', '.'), number_format($radius, 0, ',', '.')));
        }

        $hari = Carbon::today()->toDateString();
        $now = Carbon::now();
        $absen = Attendance::where('company_id', $c->id)->where('user_id', $karyawan->id)->whereDate('date', $hari)->first();
        if ($d['aksi'] === 'masuk' && $absen?->time_in) {
            return back()->withInput()->with('error', "{$karyawan->name} sudah absen masuk hari ini pukul {$absen->time_in}.");
        }
        if ($d['aksi'] === 'pulang' && ! $absen?->time_in) {
            return back()->withInput()->with('error', "{$karyawan->name} belum absen masuk hari ini.");
        }
        if ($d['aksi'] === 'pulang' && $absen?->time_out) {
            return back()->withInput()->with('error', "{$karyawan->name} sudah absen pulang hari ini pukul {$absen->time_out}.");
        }

        $file = $request->file('foto');
        $foto = $this->photos->storeBase64('data:' . $file->getMimeType() . ';base64,' . base64_encode((string) file_get_contents($file->getRealPath())), 'foto');
        $tanda = 'Ditandai HR ' . $hr->name . ' lewat web (tanpa cocok wajah): ' . trim($d['alasan']);
        $latlon = $d['latitude'] . ',' . $d['longitude'];
        $izin = $this->rules->approvedPermissionsOn($karyawan->id, $c->id, $hari);

        try {
            $pesan = DB::transaction(function () use ($d, $c, $hr, $karyawan, $absen, $hari, $now, $foto, $tanda, $latlon, $jarak, $izin) {
                if ($d['aksi'] === 'masuk') {
                    $shift = $this->rules->resolveShift($karyawan, $hari);
                    $telat = $this->rules->calcLate($shift, $c, $now, $hari, $izin);
                    $a = $absen ?? new Attendance(['company_id' => $c->id, 'user_id' => $karyawan->id, 'date' => $hari]);
                    $catatan = trim(implode(' | ', array_filter([$a->note, $this->rules->buildNote($telat['permission'] ?? null), $tanda])));
                    $a->forceFill([
                        'company_id' => $c->id, 'user_id' => $karyawan->id, 'date' => $hari,
                        'marked_by' => $hr->id, 'in_method' => self::CARA, 'face_verified' => false,
                        'shift_id' => $shift?->id,
                        'scheduled_in' => $this->rules->scheduledIn($shift, $c, $hari)?->format('H:i:s'),
                        'scheduled_out' => $this->rules->scheduledOut($shift, $c, $hari)?->format('H:i:s'),
                        'time_in' => $now->format('H:i:s'), 'latlon_in' => $latlon, 'photo_in' => $foto,
                        'distance_in_m' => $jarak, 'is_outside_radius_in' => false,
                        'status' => $telat['late_minutes'] > 0 ? 'late' : 'on_time', 'late_minutes' => $telat['late_minutes'],
                        'permission_id' => $telat['permission']?->id ?? $a->permission_id,
                        'note' => mb_substr($catatan, 0, 1000),
                    ])->save();

                    return "Absen masuk {$karyawan->name} pukul " . $now->format('H:i') . ' tercatat'
                        . ($telat['late_minutes'] > 0 ? " (terlambat {$telat['late_minutes']} menit)." : '.');
                }

                $shift = $absen->shift_id ? Shift::find($absen->shift_id) : null;
                $awal = $this->rules->calcEarlyLeave($shift, $c, $now, $hari, $izin);
                $catatan = array_filter([$absen->note]);
                if (! $absen->permission_id && $awal['permission']) {
                    $absen->permission_id = $awal['permission']->id;
                    $catatan[] = $this->rules->buildNote($awal['permission']);
                }
                $catatan[] = 'Pulang: ' . $tanda;
                $absen->forceFill([
                    'time_out' => $now->format('H:i:s'), 'latlon_out' => $latlon, 'photo_out' => $foto,
                    'distance_out_m' => $jarak, 'is_outside_radius_out' => false, 'out_method' => self::CARA,
                    'early_leave_minutes' => $awal['early_leave_minutes'], 'marked_by' => $hr->id,
                    'note' => mb_substr(trim(implode(' | ', $catatan)), 0, 1000),
                ])->save();

                return "Absen pulang {$karyawan->name} pukul " . $now->format('H:i') . ' tercatat'
                    . ($awal['early_leave_minutes'] > 0 ? " (pulang {$awal['early_leave_minutes']} menit lebih awal)." : '.');
            });
        } catch (\Throwable $e) {
            $this->photos->delete($foto);
            throw $e;
        }

        return redirect()->route('hr.attendance.mark')->with('success', $pesan);
    }
}
