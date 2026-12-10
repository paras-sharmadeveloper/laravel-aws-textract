<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The new-deal emails say "New Referral": saved copies of the email settings too
        DB::table('settings')->whereIn('key', ['mail.subject', 'mail.body', 'mail.team_subject', 'mail.team_body'])
            ->get(['id', 'value'])
            ->each(fn($row) => DB::table('settings')->where('id', $row->id)->update([
                'value' => str_replace('New Submission', 'New Referral', (string) $row->value),
            ]));
    }

    public function down(): void
    {
        //
    }
};
