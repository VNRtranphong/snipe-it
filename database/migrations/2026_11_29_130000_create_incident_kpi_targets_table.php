<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Sự cố & cam kết": the yearly commitment = maximum cancelled shows
 * (Tech) out of the total shows of that year. One row per year.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('incident_kpi_targets')) {
            return;
        }

        Schema::create('incident_kpi_targets', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('year')->unique();
            $table->unsignedBigInteger('total_shows')->nullable();
            $table->unsignedInteger('max_cancelled')->nullable();
            $table->text('note')->nullable();
            $table->string('prepared_by', 191)->nullable();
            $table->string('approved_by', 191)->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_kpi_targets');
    }
};
