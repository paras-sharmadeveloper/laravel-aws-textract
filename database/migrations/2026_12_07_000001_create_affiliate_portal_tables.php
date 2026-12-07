<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Affiliate portal: new tables only. Existing tables are not changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Portal login for an affiliate, created by an admin with the affiliate's link
        Schema::create('portal_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('username')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->string('company')->nullable();
            $table->string('city_state')->nullable();
            $table->string('business_role')->nullable();
            $table->string('owner_count')->nullable();
            $table->boolean('email_updates')->default(true);
            $table->boolean('text_alerts')->default(false);
            $table->string('pending_email')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('portal_password_resets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('portal_account_id')->constrained()->cascadeOnDelete();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('portal_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->nullable()->constrained()->nullOnDelete();
            // portal | application
            $table->string('source')->default('portal');

            $table->string('business_name');
            $table->string('address');
            $table->string('place_id')->nullable()->index();
            $table->string('business_type');
            $table->json('google_types')->nullable();
            $table->decimal('google_rating', 2, 1)->nullable();
            $table->unsignedInteger('locations')->default(1);
            $table->boolean('new_location')->default(false);

            $table->string('owner_first_name');
            $table->string('owner_last_name');
            $table->string('owner_phone');
            $table->string('owner_email');
            $table->boolean('card_sales_50k')->default(false);
            $table->boolean('open_to_switch')->default(false);
            $table->text('notes')->nullable();

            // referred | docs_in | app_out | app_signed | onboarding | funding_queue | funded
            $table->string('stage')->default('referred')->index();
            $table->timestamp('stage_changed_at')->nullable();
            // Set by DPS when a later stage needs a nudge from the affiliate
            $table->boolean('waiting_on_affiliate')->default(false);

            // now | link | later
            $table->string('documents_method')->nullable();
            $table->string('owner_link_token', 64)->nullable()->unique();
            $table->timestamp('owner_link_sent_at')->nullable();
            $table->timestamp('owner_link_opened_at')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('portal_deal_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('portal_deal_id')->constrained()->cascadeOnDelete();
            $table->string('stage');
            $table->timestamp('occurred_at');
            $table->timestamps();
        });

        Schema::create('portal_deal_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('portal_deal_id')->constrained()->cascadeOnDelete();
            // owner_id | bank | processing | projections | recommended
            $table->string('category');
            $table->string('original_name');
            $table->string('disk');
            $table->string('path');
            $table->unsignedBigInteger('size');
            $table->string('mime')->nullable();
            // uploaded_by: affiliate | owner
            $table->string('uploaded_by')->default('affiliate');
            $table->timestamps();
        });

        Schema::create('portal_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_deal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('merchant_name');
            $table->string('business_type')->nullable();
            $table->date('funded_at');
            $table->decimal('funded_amount', 12, 2);
            $table->decimal('rate', 5, 2);
            $table->decimal('amount', 12, 2);
            // upcoming | paid
            $table->string('status')->default('upcoming')->index();
            $table->date('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('portal_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_deal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('body')->nullable();
            $table->boolean('waiting_on_you')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['affiliate_id', 'read_at']);
        });

        Schema::create('portal_call_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_deal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('topic');
            $table->timestamp('starts_at');
            $table->string('timezone');
            // booked | failed
            $table->string('status')->default('booked');
            $table->string('ghl_appointment_id')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('portal_support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_deal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category');
            $table->text('message');
            $table->string('attachment_disk')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            // open | closed
            $table->string('status')->default('open');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_support_tickets');
        Schema::dropIfExists('portal_call_bookings');
        Schema::dropIfExists('portal_notifications');
        Schema::dropIfExists('portal_commissions');
        Schema::dropIfExists('portal_deal_documents');
        Schema::dropIfExists('portal_deal_events');
        Schema::dropIfExists('portal_deals');
        Schema::dropIfExists('portal_password_resets');
        Schema::dropIfExists('portal_accounts');
    }
};
