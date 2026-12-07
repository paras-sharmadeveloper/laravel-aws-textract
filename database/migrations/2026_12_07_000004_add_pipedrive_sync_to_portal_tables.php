<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pipedrive ids on portal deals, documents and commissions, so the sync never creates
 * a second deal, file or commission for the same thing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_deals', function (Blueprint $table) {
            $table->unsignedBigInteger('pipedrive_deal_id')->nullable()->unique();
            $table->unsignedBigInteger('pipedrive_person_id')->nullable();
            $table->unsignedBigInteger('pipedrive_org_id')->nullable();
            $table->timestamp('pipedrive_synced_at')->nullable();
            $table->string('pipedrive_error', 500)->nullable();
        });

        Schema::table('portal_deal_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('pipedrive_file_id')->nullable();
        });

        Schema::table('portal_commissions', function (Blueprint $table) {
            $table->unsignedBigInteger('pipedrive_deal_id')->nullable()->unique();
            // Pipedrive gives the commission per deal; the rate is not calculated
            $table->decimal('rate', 5, 2)->nullable()->change();
            $table->decimal('amount', 12, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('portal_commissions', function (Blueprint $table) {
            $table->dropUnique(['pipedrive_deal_id']);
            $table->dropColumn('pipedrive_deal_id');
        });

        Schema::table('portal_deal_documents', function (Blueprint $table) {
            $table->dropColumn('pipedrive_file_id');
        });

        Schema::table('portal_deals', function (Blueprint $table) {
            $table->dropUnique(['pipedrive_deal_id']);
            $table->dropColumn(['pipedrive_deal_id', 'pipedrive_person_id', 'pipedrive_org_id', 'pipedrive_synced_at', 'pipedrive_error']);
        });
    }
};
