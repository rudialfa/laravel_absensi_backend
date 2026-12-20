<?php

use App\Modules\NameCard\Support\DesignValidator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * H2: kartu nama karyawan (company).
 *   card_templates       template kartu, dikelola superadmin (tier: free / basic / premium)
 *   card_designs         desain milik perusahaan (salinan template yang sudah diubah)
 *   employee_cards       kode QR kartu tiap karyawan (dipakai scan absen di H3)
 *   card_packages        paket kartu nama yang sudah dibeli perusahaan (sekali beli, selamanya)
 *   card_package_prices  harga paket Basic & Premium, diatur superadmin
 * Hanya MENAMBAH tabel baru. 20 template awal ikut diisi di sini (tanpa db:seed).
 */
return new class extends Migration
{
    private const TEMPLATES = [
        'free' => ['klasik', 'lanskap'],
        'basic' => ['lengkung', 'malam', 'gelombang', 'diagonal', 'sudut'],
        'premium' => ['ombak', 'puncak', 'minimal', 'bingkai', 'blok', 'senja', 'pita', 'lapis', 'tepi', 'eksekutif', 'studio', 'kampus', 'arus'],
    ];

    public function up(): void
    {
        Schema::create('card_templates', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 100);
            $table->json('design');
            $table->string('tier', 10)->default('premium')->index()->comment('free, basic, premium');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('card_designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('card_template_id')->nullable()->constrained('card_templates')->nullOnDelete();
            $table->string('name', 100);
            $table->json('design');
            $table->boolean('in_app')->default(false)->comment('desain yang tampil di aplikasi HP karyawan');
            $table->timestamps();
        });

        Schema::create('employee_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
            $table->char('token', 16)->unique();
            // 1 selama aktif, NULL setelah dicabut: satu karyawan hanya punya satu kartu aktif.
            $table->unsignedTinyInteger('active')->nullable()->default(1);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'active']);
        });

        Schema::create('card_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $table->string('package', 10)->comment('basic, premium');
            $table->foreignId('invoice_id')->nullable()->constrained('subscription_invoices')->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('purchased_at')->nullable();
            $table->timestamps();
        });

        Schema::create('card_package_prices', function (Blueprint $table) {
            $table->id();
            $table->string('package', 10)->unique();
            $table->decimal('price', 12, 2)->default(0);
            $table->boolean('is_active')->default(true)->comment('boleh dibeli pelanggan');
            $table->timestamps();
        });

        $now = now();
        DB::table('card_package_prices')->insert([
            ['package' => 'basic', 'price' => 25000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['package' => 'premium', 'price' => 50000, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $validator = new DesignValidator();
        $sort = 0;
        foreach (self::TEMPLATES as $tier => $slugs) {
            foreach ($slugs as $slug) {
                $file = app_path("Modules/NameCard/templates/{$slug}.json");
                $design = $validator->clean(json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
                DB::table('card_templates')->insert([
                    'slug' => $slug, 'name' => ucfirst($slug), 'design' => json_encode($design), 'tier' => $tier,
                    'is_active' => true, 'sort' => $sort++, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('card_package_prices');
        Schema::dropIfExists('card_packages');
        Schema::dropIfExists('employee_cards');
        Schema::dropIfExists('card_designs');
        Schema::dropIfExists('card_templates');
    }
};
