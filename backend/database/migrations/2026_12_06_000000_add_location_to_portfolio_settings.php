<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Schema 13 -> 14. Additive: the town, region and country the site owner is based in, for local search. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portfolio_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('portfolio_settings', 'location_locality')) {
                $table->string('location_locality', 120)->nullable();
                $table->string('location_region', 120)->nullable();
                $table->string('location_country', 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('portfolio_settings', function (Blueprint $table) {
            $table->dropColumn(['location_locality', 'location_region', 'location_country']);
        });
    }
};
