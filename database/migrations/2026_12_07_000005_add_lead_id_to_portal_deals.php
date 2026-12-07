<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A portal deal can stand for a lead that came in through the affiliate's link
 * (the old upload form), so it shows on My deals. One portal deal per lead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_deals', function (Blueprint $table) {
            $table->unsignedBigInteger('lead_id')->nullable()->unique()->after('affiliate_id');
        });
    }

    public function down(): void
    {
        Schema::table('portal_deals', function (Blueprint $table) {
            $table->dropUnique(['lead_id']);
            $table->dropColumn('lead_id');
        });
    }
};
