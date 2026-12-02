<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Ghi chú" riêng của biên bản sự cố (BBSC), tách khỏi phần Mô tả sự cố (cột
 * url). Đưa vào ô Ghi chú (J14) trên biên bản.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('maintenances', 'incident_remark')) {
            Schema::table('maintenances', function (Blueprint $table) {
                $table->text('incident_remark')->nullable()->after('url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('maintenances', 'incident_remark')) {
            Schema::table('maintenances', function (Blueprint $table) {
                $table->dropColumn('incident_remark');
            });
        }
    }
};
