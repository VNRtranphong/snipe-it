<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liên kết các lần xuất spare part bên budget app (costs.id) đã gắn vào
 * một maintenance, để không gắn trùng và lọc ra lần xuất chưa gắn. Lưu
 * mảng cost_id dạng JSON (cast 'array' trên model Maintenance).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenances', function (Blueprint $table) {
            if (! Schema::hasColumn('maintenances', 'budget_spare_links')) {
                $table->text('budget_spare_links')->nullable()->after('incident_materials');
            }
        });
    }

    public function down(): void
    {
        Schema::table('maintenances', function (Blueprint $table) {
            if (Schema::hasColumn('maintenances', 'budget_spare_links')) {
                $table->dropColumn('budget_spare_links');
            }
        });
    }
};
