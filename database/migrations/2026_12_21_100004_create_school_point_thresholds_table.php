<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7d: ambang tindakan, misalnya 25 = teguran, 50 = SP1, 100 = panggilan orang tua. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_point_thresholds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedSmallInteger('points');
            $table->string('name', 100);
            $table->text('action')->nullable()->comment('tindakan yang harus dilakukan');
            $table->boolean('notify_guardian')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'points']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_point_thresholds');
    }
};
