<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Merchant application in 3 steps: new tables only. Existing tables are not changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_applications', function (Blueprint $table) {
            $table->id();
            // Used in the URL (/apply/{uuid}) instead of the sequential id
            $table->uuid('public_id')->unique();
            $table->foreignId('affiliate_id')->nullable()->constrained()->nullOnDelete();
            // step1_done | signed | documents_pending | complete
            $table->string('status')->default('step1_done')->index();

            // Business, from Google Places
            $table->string('place_id')->index();
            $table->string('business_name');
            $table->string('address');
            $table->string('street')->nullable();
            $table->string('city')->nullable();
            $table->string('state', 50)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('google_rating', 2, 1);
            $table->json('google_types')->nullable();
            $table->string('google_type_label')->nullable();

            // Chosen by the applicant
            $table->string('establishment_type');
            $table->unsignedInteger('locations')->default(1);
            $table->boolean('new_location')->default(false);

            // Owner, typed by the applicant (never from Google)
            $table->string('owner_first_name');
            $table->string('owner_last_name');
            $table->string('owner_email');
            $table->string('owner_phone', 10);

            // GoHighLevel
            $table->string('ghl_contact_id')->nullable()->index();
            // True when this application created the contact (it did not exist before)
            $table->boolean('ghl_contact_created')->default(false);
            $table->string('ghl_document_id')->nullable()->index();
            $table->text('ghl_sign_url')->nullable();
            $table->timestamp('agreement_sent_at')->nullable();
            $table->timestamp('agreement_checked_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->text('ghl_error')->nullable();

            // Documents: now | later
            $table->string('documents_method')->nullable();
            // Only the sha256 hash of the "finish later" link token is kept
            $table->string('upload_token', 64)->nullable()->unique();
            $table->timestamp('upload_token_expires_at')->nullable();
            $table->timestamp('upload_link_sent_at')->nullable();

            // The existing lead (OCR → Pipedrive) created when the documents are submitted
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();

            $table->timestamps();
        });

        Schema::create('merchant_application_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_application_id')->constrained()->cascadeOnDelete();
            // A field of App\Support\UploadFields, e.g. statement_bank
            $table->string('field');
            $table->string('s3_key');
            $table->string('original_name');
            $table->unsignedBigInteger('size')->default(0);
            // applicant | affiliate | admin
            $table->string('uploaded_by')->default('applicant');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_application_files');
        Schema::dropIfExists('merchant_applications');
    }
};
