<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_deals', function (Blueprint $table) {
            // When the signed agreement was applied to the Pipedrive stage (App Signed), once
            $table->timestamp('agreement_moved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('portal_deals', fn(Blueprint $table) => $table->dropColumn('agreement_moved_at'));
    }
};
