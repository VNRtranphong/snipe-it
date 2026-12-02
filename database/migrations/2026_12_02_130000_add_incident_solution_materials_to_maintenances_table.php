<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phương án xử lý (=> cột "Phương án" ô K17) và Vật tư cần dùng (=> mục C ô B24)
 * trên Service Report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenances', function (Blueprint $table) {
            if (! Schema::hasColumn('maintenances', 'incident_solution')) {
                $table->text('incident_solution')->nullable()->after('incident_remark');
            }
            if (! Schema::hasColumn('maintenances', 'incident_materials')) {
                $table->text('incident_materials')->nullable()->after('incident_solution');
            }
        });
    }

    public function down(): void
    {
        Schema::table('maintenances', function (Blueprint $table) {
            foreach (['incident_solution', 'incident_materials'] as $col) {
                if (Schema::hasColumn('maintenances', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
