<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table) {
            // The upload link's token, encrypted with the app key, so every email (signed
            // confirmation, "Finish later") sends the same link. The lookup still uses upload_token (hash).
            $table->text('upload_token_encrypted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchant_applications', function (Blueprint $table) {
            $table->dropColumn('upload_token_encrypted');
        });
    }
};
