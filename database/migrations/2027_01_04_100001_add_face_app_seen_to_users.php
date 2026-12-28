<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// C19b: kapan HR / ustadz terakhir terlihat memakai aplikasi BARU (wajah dicocokkan server, header X-Face-Match: server)
// atau aplikasi LAMA (wajah dicocokkan di HP). Bahan halaman superadmin "Kesiapan wajah" sebelum FACE_LEGACY_EMBEDDING=false.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'face_app_new_at')) {
                $table->timestamp('face_app_new_at')->nullable()->after('face_embedding');
            }
            if (! Schema::hasColumn('users', 'face_app_old_at')) {
                $table->timestamp('face_app_old_at')->nullable()->after('face_app_new_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['face_app_old_at', 'face_app_new_at'] as $k) {
                if (Schema::hasColumn('users', $k)) {
                    $table->dropColumn($k);
                }
            }
        });
    }
};
