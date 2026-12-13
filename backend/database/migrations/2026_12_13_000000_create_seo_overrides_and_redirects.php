<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEO management (0.7.0).
 *
 * seo_overrides: per-address search settings for pages that have no editor of
 * their own (home, blog index, privacy notice), and optional extras such as a
 * canonical address or a sharing image for any public address. Values are
 * plain text; they are always escaped when printed.
 *
 * seo_redirects: old address -> new address. They are only consulted when an
 * address would otherwise be "not found", so a redirect can never hide a live page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_overrides', function (Blueprint $table): void {
            $table->id();
            $table->string('path', 191)->unique();
            $table->string('title', 120)->nullable();
            $table->string('description', 320)->nullable();
            $table->string('og_title', 120)->nullable();
            $table->string('og_description', 320)->nullable();
            $table->foreignId('og_image_media_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('canonical_url', 255)->nullable();
            $table->boolean('noindex')->default(false);
            $table->timestamps();
        });

        Schema::create('seo_redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('from_path', 191)->unique();
            $table->string('to_path', 255);
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->string('note', 191)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_redirects');
        Schema::dropIfExists('seo_overrides');
    }
};
