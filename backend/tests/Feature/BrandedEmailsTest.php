<?php

namespace Tests\Feature;

use App\Database\RetryingMySqlConnector;
use App\Mail\MailSettingsTest;
use App\Mail\PlatformAlert;
use App\Mail\PlatformDigest;
use App\Support\EmailLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandedEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_emails_use_the_branded_layout_and_escape_content(): void
    {
        $mail = (new PlatformAlert([['title' => 'Sign-in <b>alert</b>', 'message' => 'New sign-in from 203.0.113.7', 'category' => 'security']]))->build();
        $html = $mail->render();

        $this->assertStringContainsString('Hamid Bayat', $html);
        $this->assertStringContainsString('#070811', $html);
        $this->assertStringContainsString('Sign-in &lt;b&gt;alert&lt;/b&gt;', $html);
        $this->assertStringContainsString(route('admin.platform.notifications'), $html);
        $this->assertStringContainsString('New sign-in from 203.0.113.7', view($mail->textView, $mail->buildViewData())->render());
    }

    public function test_digest_and_test_emails_render_html_and_text(): void
    {
        foreach ([new PlatformDigest([['title' => 'Check sitemap', 'priority' => 'medium', 'message' => 'Two pages missing.']]), new MailSettingsTest] as $mailable) {
            $mail = $mailable->build();
            $this->assertNotNull($mail->textView);
            $this->assertStringContainsString('<!doctype html>', $mail->render());
        }
    }

    public function test_report_lines_are_split_into_time_badge_and_text(): void
    {
        $this->assertSame(['time' => '19 Dec 15:55', 'badge' => null, 'tone' => null, 'text' => 'Website updated to version 0.8.4'],
            EmailLine::parse('19 Dec 15:55 · Website updated to version 0.8.4'));
        $this->assertSame(['time' => 'Last 20 Dec 10:32', 'badge' => 'Error ×34', 'tone' => 'danger', 'text' => 'SQLSTATE[HY000] [2002]'],
            EmailLine::parse('ERROR ×34 (last 20 Dec 10:32): SQLSTATE[HY000] [2002]'));
        $this->assertSame('warning', EmailLine::parse('WARNING · Application · Server errors: 3')['tone']);
        $this->assertNull(EmailLine::parse('No background task failed.')['tone']);
        $this->assertSame('danger', EmailLine::parse('20 Dec 03:15 · Backup failed: disk full')['tone']);
        $this->assertSame('Application · Server errors: 3', EmailLine::parse('WARNING · Application · Server errors: 3')['text']);
    }

    public function test_the_database_uses_the_retrying_connector(): void
    {
        $this->assertInstanceOf(RetryingMySqlConnector::class, app('db.connector.mysql'));
    }
}
