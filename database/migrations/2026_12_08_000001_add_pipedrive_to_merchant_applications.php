<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A merchant application becomes a Pipedrive deal as soon as the agreement is signed;
 * documents sent later go to the same deal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table) {
            $table->unsignedBigInteger('pipedrive_person_id')->nullable();
            $table->unsignedBigInteger('pipedrive_org_id')->nullable();
            $table->unsignedBigInteger('pipedrive_deal_id')->nullable()->index();
            $table->timestamp('pipedrive_synced_at')->nullable();
            $table->string('pipedrive_error', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table) {
            $table->dropIndex(['pipedrive_deal_id']);
            $table->dropColumn(['pipedrive_person_id', 'pipedrive_org_id', 'pipedrive_deal_id', 'pipedrive_synced_at', 'pipedrive_error']);
        });
    }
};
