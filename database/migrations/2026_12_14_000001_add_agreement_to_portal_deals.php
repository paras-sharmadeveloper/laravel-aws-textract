<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The PandaDoc agreement of a deal submitted from the portal ("Submit a Referral")
        Schema::table('portal_deals', function (Blueprint $table) {
            // null (never sent) | sending | sent | signed | failed
            $table->string('agreement_status', 20)->nullable()->index();
            $table->string('agreement_document_id')->nullable()->index();
            $table->text('agreement_sign_url')->nullable();
            // The address it was made for: a corrected owner email needs a new agreement
            $table->string('agreement_email')->nullable();
            $table->timestamp('agreement_started_at')->nullable();
            $table->timestamp('agreement_sent_at')->nullable();
            $table->timestamp('agreement_signed_at')->nullable();
            $table->string('agreement_error', 500)->nullable();
            // Pipedrive file ids of the agreement PDF, as sent and as signed
            $table->unsignedBigInteger('agreement_file_id')->nullable();
            $table->unsignedBigInteger('agreement_signed_file_id')->nullable();
        });

        Schema::table('merchant_applications', function (Blueprint $table) {
            // Pipedrive file id of the signed agreement PDF
            $table->unsignedBigInteger('agreement_signed_file_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchant_applications', fn(Blueprint $table) => $table->dropColumn('agreement_signed_file_id'));

        Schema::table('portal_deals', function (Blueprint $table) {
            $table->dropIndex(['agreement_status']);
            $table->dropIndex(['agreement_document_id']);
            $table->dropColumn([
                'agreement_status', 'agreement_document_id', 'agreement_sign_url', 'agreement_email', 'agreement_started_at',
                'agreement_sent_at', 'agreement_signed_at', 'agreement_error', 'agreement_file_id', 'agreement_signed_file_id',
            ]);
        });
    }
};
