<?php

namespace App\Modules\NameCard\Services;

use App\Modules\NameCard\Models\CardPackage;
use App\Modules\NameCard\Models\CardPackagePrice;
use App\Modules\NameCard\Models\CardTemplate;
use InvalidArgumentException;

/**
 * Hak paket kartu nama per perusahaan. Sekali beli, berlaku selamanya
 * (tidak ikut berhenti saat langganan aplikasi berhenti).
 *
 *   free    : 2 template, ganti warna saja                       (mode "warna")
 *   basic   : + 5 template, ubah logo / foto / warna / teks         (mode "isi")
 *   premium : semua template (20), editor penuh, kartu dari kosong  (mode "bebas")
 */
class TemplateAccess
{
    public const PACKAGES = ['free', 'basic', 'premium'];

    public const MODES = ['free' => 'warna', 'basic' => 'isi', 'premium' => 'bebas'];

    public function packageOf(int $companyId): string
    {
        $p = CardPackage::where('company_id', $companyId)->value('package');

        return in_array($p, self::PACKAGES, true) ? $p : 'free';
    }

    public function mode(int $companyId): string
    {
        return self::MODES[$this->packageOf($companyId)];
    }

    public function rank(string $package): int
    {
        $i = array_search($package, self::PACKAGES, true);

        return $i === false ? -1 : $i;
    }

    public function covers(string $package, string $tier): bool
    {
        return $this->rank($tier) >= 0 && $this->rank($tier) <= $this->rank($package);
    }

    public function canUse(int $companyId, CardTemplate $template): bool
    {
        return $template->is_active && $this->covers($this->packageOf($companyId), $template->tier);
    }

    /**
     * Naikkan paket (dipanggil saat tagihan kartu nama LUNAS). Tidak pernah menurunkan paket,
     * jadi aman dipanggil berkali-kali untuk pembayaran yang sama.
     *
     * @return bool true bila paket berubah
     */
    public function grant(int $companyId, string $package, ?int $invoiceId = null, ?string $reference = null, ?int $by = null, ?string $note = null): bool
    {
        if (! in_array($package, ['basic', 'premium'], true)) {
            throw new InvalidArgumentException('Paket harus basic atau premium.');
        }
        if ($this->rank($package) <= $this->rank($this->packageOf($companyId))) {
            return false;
        }

        CardPackage::updateOrCreate(['company_id' => $companyId], [
            'package' => $package, 'invoice_id' => $invoiceId, 'reference' => $reference,
            'granted_by' => $by, 'note' => $note, 'purchased_at' => now(),
        ]);

        return true;
    }

    /** Khusus superadmin: atur paket apa adanya (termasuk kembali ke Gratis). Desain lama tetap ada. */
    public function set(int $companyId, string $package, ?int $by, string $note): void
    {
        if (! in_array($package, self::PACKAGES, true)) {
            throw new InvalidArgumentException('Paket tidak dikenal.');
        }
        if ($package === 'free') {
            CardPackage::where('company_id', $companyId)->delete();

            return;
        }

        CardPackage::updateOrCreate(['company_id' => $companyId], [
            'package' => $package, 'invoice_id' => null, 'reference' => 'superadmin',
            'granted_by' => $by, 'note' => $note, 'purchased_at' => now(),
        ]);
    }

    /** @return array<string, float> harga paket yang bisa dibeli: basic, premium */
    public function prices(): array
    {
        $rows = CardPackagePrice::whereIn('package', ['basic', 'premium'])->get()->keyBy('package');

        return [
            'basic' => (float) ($rows['basic']->price ?? 0),
            'premium' => (float) ($rows['premium']->price ?? 0),
        ];
    }

    public function forSale(string $package): bool
    {
        return (bool) CardPackagePrice::where('package', $package)->value('is_active');
    }

    /**
     * Harga yang dibayar perusahaan untuk naik ke $target.
     * Basic -> Premium cukup bayar selisihnya. null = tidak bisa dibeli (sudah punya / tidak dijual).
     */
    public function priceFor(int $companyId, string $target): ?float
    {
        if (! in_array($target, ['basic', 'premium'], true) || ! $this->forSale($target)) {
            return null;
        }
        $now = $this->packageOf($companyId);
        if ($this->rank($target) <= $this->rank($now)) {
            return null;
        }
        $prices = $this->prices();

        return max(0.0, $prices[$target] - ($now === 'basic' ? $prices['basic'] : 0.0));
    }
}
