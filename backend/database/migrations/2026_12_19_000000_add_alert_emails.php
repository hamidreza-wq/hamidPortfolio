<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Schema 15 -> 16 (0.8.0, alert emails). Additive.
 *
 * admin_settings: small key/value store for settings that are not part of the
 * public site: the email account saved on Email settings (passwords encrypted
 * with APP_KEY) and the last announced website version.
 *
 * notification_preferences gains the daily report and weekly software updates
 * emails (on by default), and immediate alert emails become the default. The
 * owner asked to be emailed about every update, error and unusual activity, so
 * administrators who already saved preferences get immediate alerts and every
 * category switched on.
 */
return new class extends Migration
{
    private const CATEGORIES = ['security', 'health', 'backups', 'updates', 'messages', 'seo', 'github'];

    public function up(): void
    {
        if (! Schema::hasTable('admin_settings')) {
            Schema::create('admin_settings', function (Blueprint $table): void {
                $table->string('key', 100)->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
        Schema::table('notification_preferences', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_preferences', 'daily_report')) {
                $table->boolean('daily_report')->default(true);
            }
            if (! Schema::hasColumn('notification_preferences', 'weekly_updates')) {
                $table->boolean('weekly_updates')->default(true);
            }
        });
        DB::table('notification_preferences')->update([
            'instant_alerts' => true,
            'categories' => json_encode(self::CATEGORIES),
        ]);
        // Medium-priority notices are emailed from now on. Existing ones are history, not new alerts.
        DB::table('platform_notices')->whereNull('alerted_at')->update(['alerted_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('notification_preferences', fn (Blueprint $table) => $table->dropColumn(['daily_report', 'weekly_updates']));
        Schema::dropIfExists('admin_settings');
    }
};
