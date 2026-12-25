<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// C16: jam masuk / pulang per hari (mis. Sabtu 08:00-12:00). Kosong = semua hari memakai time_in / time_out.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('companies', 'work_hours')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->json('work_hours')->nullable()->after('work_days');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('companies', 'work_hours')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->dropColumn('work_hours');
            });
        }
    }
};
