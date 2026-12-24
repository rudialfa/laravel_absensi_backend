<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenUstadzAttendanceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\Attendance;
use App\Models\Company;
use App\Models\User;
use App\Services\AttendancePhotoService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * C10c: absen ustadz sendiri (selfie + GPS) & tandai absen santri oleh ustadz (foto santri + GPS ustadz) lewat web pondok.
 *  - Absen ustadz: disimpan oleh API ustadz yang sama dengan aplikasi (radius, jam masuk/pulang pondok); web menambah foto selfie
 *    sebagai bukti dan menandai cara absen "web".
 *  - Tandai santri: di aplikasi wajah santri dicocokkan; di web tidak bisa, jadi wajib FOTO santri + LOKASI ustadz di dalam radius
 *    + alasan. Aturan jam & telat sama dengan API tandai santri; tercatat jujur: face_verified = false, cara "ustadz_web",
 *    catatan "Ditandai ustadz ... lewat web (tanpa cocok wajah)".
 */
class PondokAbsenWebController extends Controller
{
    use PanggilApi;

    public const CARA_SANTRI = 'ustadz_web';

    public function __construct(private AttendancePhotoService $photos) {}

    private static function jarakMeter(Company $c, float $lat, float $lng): float
    {
        $dLat = deg2rad($lat - (float) $c->latitude);
        $dLng = deg2rad($lng - (float) $c->longitude);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad((float) $c->latitude)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    // ---------------- ABSEN USTADZ SENDIRI ----------------
    public function saya(Request $request)
    {
        $b = now();
        $status = $this->api(PesantrenUstadzAttendanceController::class, 'isCheckedIn')['body']['data'] ?? [];
        $ringkas = $this->api(PesantrenUstadzAttendanceController::class, 'summary', ['month' => $b->month, 'year' => $b->year])['body']['data'] ?? [];
        $riwayat = $this->api(PesantrenUstadzAttendanceController::class, 'history', ['month' => $b->month, 'year' => $b->year, 'per_page' => 31])['body']['data'] ?? [];

        return view('pages.pondok.c10c.saya', ['status' => $status, 'ringkas' => $ringkas, 'riwayat' => $riwayat, 'c' => $request->user()->company]);
    }

    public function sayaStore(Request $request)
    {
        $d = $request->validate([
            'aksi' => 'required|in:masuk,pulang',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'photo' => 'required|string|starts_with:data:image/|min:100|max:8000000',
        ], [
            'latitude.required' => 'Lokasi belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.',
            'longitude.required' => 'Lokasi belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.',
            'photo.required' => 'Ambil foto selfie dulu.',
            'photo.starts_with' => 'Foto tidak terbaca. Ambil ulang foto selfie.',
        ]);
        $foto = $this->photos->storeBase64($d['photo'], 'photo');
        $h = $this->api(PesantrenUstadzAttendanceController::class, $d['aksi'] === 'masuk' ? 'checkIn' : 'checkOut', ['latitude' => $d['latitude'], 'longitude' => $d['longitude']]);
        if (! $h['ok']) {
            $this->photos->delete($foto);

            return redirect()->route('pondok.web.absen.self')->with('error', (string) ($h['body']['message'] ?? 'Absen gagal disimpan.'));
        }
        $a = Attendance::find((int) ($h['body']['data']['attendance_id'] ?? 0));
        if ($a) {
            $a->forceFill($d['aksi'] === 'masuk' ? ['photo_in' => $foto, 'in_method' => 'web'] : ['photo_out' => $foto, 'out_method' => 'web'])->save();
        }

        return redirect()->route('pondok.web.absen.self')->with('success', (string) ($h['body']['message'] ?? 'Absen tersimpan.'));
    }

    // ---------------- TANDAI ABSEN SANTRI ----------------
    public function tandai(Request $request)
    {
        $c = $request->user()->company;
        $santri = User::where('company_id', $c->id)->where('role', 'santri')->orderBy('department')->orderBy('name')->get(['id', 'name', 'department', 'position']);
        $absen = Attendance::where('company_id', $c->id)->whereDate('date', Carbon::today())->whereIn('user_id', $santri->pluck('id'))->get()->keyBy('user_id');

        return view('pages.pondok.c10c.tandai', ['c' => $c, 'santri' => $santri, 'absen' => $absen, 'pilih' => (int) $request->query('santri'),
            'aksi' => $request->query('aksi') === 'pulang' ? 'pulang' : 'masuk', 'radiusM' => (int) round((float) $c->radius_km * 1000)]);
    }

    public function tandaiStore(Request $request)
    {
        $d = $request->validate([
            'santri_id' => 'required|integer',
            'aksi' => 'required|in:masuk,pulang',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'alasan' => 'required|string|min:5|max:300',
            'foto' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'latitude.required' => 'Lokasi Anda belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.',
            'longitude.required' => 'Lokasi Anda belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.',
            'foto.required' => 'Foto santri wajib diambil.',
            'foto.max' => 'Ukuran foto maksimal 5 MB.',
            'alasan.required' => 'Tulis alasan absen ditandai ustadz (mis. HP santri tertinggal).',
            'alasan.min' => 'Alasan minimal 5 huruf.',
        ]);
        $ustadz = $request->user();
        $c = $ustadz->company;
        $kembali = fn (string $pesan) => redirect()->route('pondok.web.mark', ['santri' => $d['santri_id'], 'aksi' => $d['aksi']])->withInput()->with('error', $pesan);
        $santri = User::where('company_id', $c->id)->where('role', 'santri')->find((int) $d['santri_id']);
        if (! $santri) {
            return $kembali('Santri tidak ditemukan di pondok ini.');
        }
        $jarak = self::jarakMeter($c, (float) $d['latitude'], (float) $d['longitude']);
        $radius = (float) $c->radius_km * 1000;
        if ($jarak > $radius) {
            return $kembali(sprintf('Lokasi Anda di luar radius pondok (%s m, batas %s m). Tandai absen santri hanya bisa dilakukan dari pondok.',
                number_format($jarak, 0, ',', '.'), number_format($radius, 0, ',', '.')));
        }
        $hari = Carbon::today()->toDateString();
        $now = Carbon::now();
        $absen = Attendance::where('company_id', $c->id)->where('user_id', $santri->id)->whereDate('date', $hari)->first();
        if ($d['aksi'] === 'masuk' && $absen?->time_in) {
            return $kembali("{$santri->name} sudah absen masuk hari ini pukul {$absen->time_in}.");
        }
        if ($d['aksi'] === 'pulang' && ! $absen?->time_in) {
            return $kembali("{$santri->name} belum absen masuk hari ini.");
        }
        if ($d['aksi'] === 'pulang' && $absen?->time_out) {
            return $kembali("{$santri->name} sudah absen pulang hari ini pukul {$absen->time_out}.");
        }

        $file = $request->file('foto');
        $foto = $this->photos->storeBase64('data:' . $file->getMimeType() . ';base64,' . base64_encode((string) file_get_contents($file->getRealPath())), 'foto');
        $tanda = 'Ditandai ustadz ' . $ustadz->name . ' lewat web (tanpa cocok wajah): ' . trim($d['alasan']);
        $latlon = $d['latitude'] . ',' . $d['longitude'];
        $masukJadwal = $c->time_in ? Carbon::parse($hari . ' ' . $c->time_in) : null;
        $pulangJadwal = $c->time_out ? Carbon::parse($hari . ' ' . $c->time_out) : null;

        try {
            $pesan = DB::transaction(function () use ($d, $c, $ustadz, $santri, $absen, $hari, $now, $foto, $tanda, $latlon, $masukJadwal, $pulangJadwal) {
                if ($d['aksi'] === 'masuk') {
                    $telat = $masukJadwal && $now->gt($masukJadwal) ? (int) $now->diffInMinutes($masukJadwal) : 0;
                    $a = $absen ?? new Attendance();
                    $a->forceFill([
                        'company_id' => $c->id, 'user_id' => $santri->id, 'date' => $hari, 'marked_by' => $ustadz->id, 'in_method' => self::CARA_SANTRI,
                        'face_verified' => false, 'scheduled_in' => $masukJadwal?->format('H:i:s'), 'scheduled_out' => $pulangJadwal?->format('H:i:s'),
                        'time_in' => $now->format('H:i:s'), 'latlon_in' => $latlon, 'photo_in' => $foto,
                        'status' => $telat > 0 ? 'late' : 'on_time', 'late_minutes' => $telat,
                        'note' => mb_substr(trim(implode(' | ', array_filter([$a->note, $tanda]))), 0, 1000),
                    ])->save();

                    return "Absen masuk {$santri->name} pukul " . $now->format('H:i') . ' tercatat' . ($telat > 0 ? " (terlambat {$telat} menit)." : '.');
                }
                $awal = $pulangJadwal && $now->lt($pulangJadwal) ? (int) $pulangJadwal->diffInMinutes($now) : 0;
                $absen->forceFill([
                    'time_out' => $now->format('H:i:s'), 'latlon_out' => $latlon, 'photo_out' => $foto, 'out_method' => self::CARA_SANTRI,
                    'early_leave_minutes' => $awal, 'marked_by' => $ustadz->id,
                    'note' => mb_substr(trim(implode(' | ', array_filter([$absen->note, 'Pulang: ' . $tanda]))), 0, 1000),
                ])->save();

                return "Absen pulang {$santri->name} pukul " . $now->format('H:i') . ' tercatat' . ($awal > 0 ? " (pulang {$awal} menit lebih awal)." : '.');
            });
        } catch (\Throwable $e) {
            $this->photos->delete($foto);
            throw $e;
        }

        return redirect()->route('pondok.web.mark')->with('success', $pesan);
    }
}
