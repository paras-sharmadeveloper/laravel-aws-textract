<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resources the admin adds for every affiliate (Resources screen in the portal):
 * an uploaded file, a link, or a piece of text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_resources', function (Blueprint $table) {
            $table->id();
            $table->string('section', 40);
            $table->string('type', 10);
            $table->string('title');
            $table->string('description', 500)->nullable();
            $table->string('url', 2000)->nullable();
            $table->text('body')->nullable();
            $table->string('file_disk')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();
            $table->index(['is_published', 'section', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_resources');
    }
};
