<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biên bản điều chuyển, bàn giao nội bộ (P.QA-QT08-BM01): one document per
 * hand-over, its lines = the devices moved (optionally linked to the
 * checkout / checkin / location change in action_logs).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transfer_documents')) {
            Schema::create('transfer_documents', function (Blueprint $table) {
                $table->increments('id');
                $table->string('number', 120)->nullable()->unique();
                $table->string('code', 40)->nullable();
                $table->unsignedSmallInteger('seq')->nullable();
                $table->date('doc_date');
                $table->string('from_site', 191)->nullable();
                $table->string('to_site', 191)->nullable();
                $table->string('from_entity', 60)->nullable();
                $table->string('to_entity', 60)->nullable();
                $table->string('giver_name', 191)->nullable();
                $table->string('giver_title', 191)->nullable();
                $table->string('receiver_name', 191)->nullable();
                $table->string('receiver_title', 191)->nullable();
                $table->text('reason')->nullable();
                // open = chờ nhận lại bản ký | returned = đã nhận lại bản ký
                $table->string('status', 20)->default('open');
                $table->timestamp('returned_at')->nullable();
                $table->text('note')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->unsignedInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['code', 'doc_date'], 'transfer_documents_code_date_index');
            });
        }

        if (! Schema::hasTable('transfer_document_items')) {
            Schema::create('transfer_document_items', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('document_id')->index();
                $table->unsignedInteger('asset_id')->nullable()->index();
                $table->unsignedInteger('log_id')->nullable()->index();
                $table->string('category', 191)->nullable();
                $table->string('description', 255)->nullable();
                $table->string('model', 191)->nullable();
                $table->string('serial', 191)->nullable();
                $table->string('from_place', 191)->nullable();
                $table->string('to_place', 191)->nullable();
                $table->string('unit', 30)->nullable();
                $table->decimal('quantity', 10, 2)->default(1);
                $table->string('condition', 191)->nullable();
                $table->string('warranty_end', 30)->nullable();
                $table->string('supplier', 191)->nullable();
                $table->decimal('shipping_cost', 15, 0)->nullable();
                $table->text('note')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_document_items');
        Schema::dropIfExists('transfer_documents');
    }
};
