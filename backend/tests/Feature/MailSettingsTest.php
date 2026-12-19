<?php

namespace Tests\Feature;

use App\Mail\MailSettingsTest as TestEmail;
use App\Mail\PlatformAlert;
use App\Models\AdminSetting;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct horse battery';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->owner = User::factory()->create(['is_admin' => true, 'email' => 'owner@example.test', 'password' => self::PASSWORD]);
    }

    private function save(array $values)
    {
        return $this->actingAs($this->owner)->put('/admin/email-settings', $values + ['current_password' => self::PASSWORD]);
    }

    public function test_only_the_owner_can_open_email_settings(): void
    {
        $this->actingAs($this->owner)->get('/admin/email-settings')->assertOk()->assertSee('Email settings')->assertSee('In use right now');
    }

    public function test_other_roles_cannot_open_email_settings(): void
    {
        $administrator = User::factory()->create(['is_admin' => true, 'role' => 'administrator']);
        $this->actingAs($administrator)->get('/admin/email-settings')->assertForbidden();
        $this->actingAs($administrator)->put('/admin/email-settings', ['current_password' => 'x'])->assertForbidden();
    }

    public function test_saving_needs_the_dashboard_password(): void
    {
        $this->actingAs($this->owner)->put('/admin/email-settings', ['mail_host' => 'smtp.example.com', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('', MailSettings::stored()['mail_host']);
    }

    public function test_saved_settings_are_encrypted_used_at_once_and_alerted_through_the_old_account(): void
    {
        Mail::fake();
        config(['mail.mailers.smtp.host' => 'smtp.old.example']);

        $this->save(['mail_host' => 'smtp.new.example', 'mail_port' => 587, 'mail_encryption' => 'tls',
            'mail_username' => 'me@new.example', 'mail_password' => 'top-secret', 'mail_from_name' => 'Hamid'])
            ->assertRedirect('/admin/email-settings')->assertSessionHas('status');

        $stored = AdminSetting::value('mail_password');
        $this->assertNotSame('top-secret', $stored);
        $this->assertSame('top-secret', MailSettings::stored()['mail_password']);
        $this->assertSame('smtp.new.example', config('mail.mailers.smtp.host'));
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('imap.new.example', config('mailbox.imap.host'));
        $this->assertSame('me@new.example', config('mailbox.imap.username'));

        Mail::assertSent(PlatformAlert::class, fn (PlatformAlert $mail) => $mail->hasTo('owner@example.test')
            && $mail->items[0]['title'] === 'Email settings were changed'
            && str_contains($mail->items[0]['message'], 'Outgoing server: (server setting) → "smtp.new.example"')
            && str_contains($mail->items[0]['message'], 'Password changed')
            && ! str_contains($mail->items[0]['message'], 'top-secret'));
        $entry = AuditLog::where('action', 'mail.settings_updated')->sole();
        $this->assertStringNotContainsString('top-secret', json_encode($entry->details));
    }

    public function test_an_empty_password_box_keeps_the_saved_password_and_remove_clears_it(): void
    {
        Mail::fake();
        $this->save(['mail_host' => 'smtp.new.example', 'mail_password' => 'first']);
        $this->save(['mail_host' => 'smtp.new.example', 'mail_from_name' => 'Changed']);
        $this->assertSame('first', MailSettings::stored()['mail_password']);

        $this->save(['mail_host' => 'smtp.new.example', 'mail_from_name' => 'Changed', 'clear_passwords' => ['mail_password']]);
        $this->assertSame('', MailSettings::stored()['mail_password']);
    }

    public function test_the_test_email_goes_to_the_owner(): void
    {
        Mail::fake();
        $this->actingAs($this->owner)->from('/admin/email-settings')->post('/admin/email-settings/test-send')
            ->assertRedirect('/admin/email-settings')->assertSessionHas('status');
        Mail::assertSent(TestEmail::class, fn (TestEmail $mail) => $mail->hasTo('owner@example.test'));
    }

    public function test_invalid_hosts_are_refused(): void
    {
        $this->save(['mail_host' => 'https://smtp.example.com:465'])->assertSessionHasErrors('mail_host');
    }
}
