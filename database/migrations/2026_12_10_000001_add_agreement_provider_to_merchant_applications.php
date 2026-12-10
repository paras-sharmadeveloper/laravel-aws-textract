<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table) {
            // Where the agreement was sent: 'pandadoc' or 'ghl' (empty = ghl, from before PandaDoc).
            // The document id and signing link stay in ghl_document_id / ghl_sign_url for both.
            $table->string('agreement_provider', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table) {
            $table->dropColumn('agreement_provider');
        });
    }
};
