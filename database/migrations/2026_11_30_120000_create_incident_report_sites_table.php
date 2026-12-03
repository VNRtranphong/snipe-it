<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers which cinema / hall an incident belongs to, for EVERY incident –
 * not only the ones with an issued BBSC number (those are kept in
 * incident_report_documents). "source" says where the value came from:
 *   - auto   : computed from the asset's location on the incident date
 *   - manual : set by a person who corrected it
 *
 * Kept in its own table so the BBSC numbering table stays untouched. No
 * foreign key: removing a maintenance must not erase the attribution history.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('incident_report_sites')) {
            return;
        }

        Schema::create('incident_report_sites', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('maintenance_id')->unique();
            $table->string('site', 191)->nullable();
            $table->string('hall', 50)->nullable();
            $table->string('source', 10)->default('auto');
            $table->unsignedInteger('set_by')->nullable();
            $table->timestamp('set_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_report_sites');
    }
};
