<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Backups\BackupManager;
use App\Services\Security\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

/** Regression tests for the findings fixed in the 2026-12-13 security audit (0.6.11). */
class SecurityAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Long-test-password-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
        config(['portfolio.contact_recipient' => 'owner@example.test']);
    }

    private function person(string $role): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => $role, 'password' => self::PASSWORD]);
    }

    private function as(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    public function test_live_preview_requires_the_content_permission(): void
    {
        $this->as($this->person('support'))->get('/preview')->assertForbidden();
        $this->as($this->person('editor'))->get('/preview')->assertOk();
        $this->flushSession();
        auth()->logout();
        $this->get('/preview')->assertRedirect('/admin/login');
    }

    public function test_dashboard_shows_other_peoples_activity_only_with_the_security_permission(): void
    {
        $owner = $this->person('owner');
        AuditLog::create(['user_id' => $owner->id, 'action' => 'users.invited', 'details' => ['name' => 'Confidential-invitee']]);

        $this->as($this->person('editor'))->get('/admin')->assertOk()->assertDontSee('Confidential-invitee');
        $this->as($this->person('administrator'))->get('/admin')->assertOk()->assertSee('Confidential-invitee');
    }

    public function test_failed_passwords_are_capped_per_account_across_addresses(): void
    {
        $admin = $this->person('owner');
        for ($i = 0; $i < 50; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.($i + 1)])
                ->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong-'.$i]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect('/admin');
    }

    public function test_ten_wrong_two_factor_codes_in_a_row_end_the_pending_sign_in(): void
    {
        $totp = new TwoFactor;
        $admin = $this->person('owner');
        $admin->forceFill(['two_factor_secret' => $totp->generateSecret(), 'two_factor_confirmed_at' => now()])->save();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])->assertRedirect('/admin/login/two-factor');
        for ($i = 0; $i < 10; $i++) {
            if ($i === 5) {
                $this->travel(61)->seconds();
            }
            $this->post('/admin/login/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        }

        $this->travel(61)->seconds();
        $code = $this->currentCode($totp, $admin->fresh()->two_factor_secret);
        $this->post('/admin/login/two-factor', ['code' => $code])->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->get('/admin/login/two-factor')->assertRedirect('/admin/login');
    }

    public function test_contact_name_and_subject_reject_line_breaks(): void
    {
        $this->post('/contact', $this->contact(['subject' => "Hello\r\nBcc: someone@example.test"]))->assertSessionHasErrors('subject');
        $this->post('/contact', $this->contact(['name' => "Visitor\nX-Injected: 1"]))->assertSessionHasErrors('name');
        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingSent();
    }

    public function test_contact_form_has_a_site_wide_hourly_cap(): void
    {
        config(['portfolio.contact_global_per_hour' => 2]);
        foreach (['192.0.2.1', '192.0.2.2'] as $n => $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/contact', $this->contact(['email' => "v{$n}@example.test"]))->assertRedirect();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.3'])->post('/contact', $this->contact(['email' => 'v3@example.test']))->assertStatus(429);
        $this->assertDatabaseCount('contact_messages', 2);
    }

    public function test_backup_names_with_a_trailing_newline_are_rejected(): void
    {
        $this->assertSame(1, preg_match(BackupManager::NAME_PATTERN, 'backup-20261213-120000-abcdef.zip'));
        $this->assertSame(0, preg_match(BackupManager::NAME_PATTERN, "backup-20261213-120000-abcdef.zip\n"));
    }

    public function test_security_txt_lists_a_contact_and_a_future_expiry(): void
    {
        config(['portfolio.security_contact' => 'security@example.test']);
        $response = $this->get('/.well-known/security.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertStringContainsString('Contact: mailto:security@example.test', $response->getContent());
        $this->assertMatchesRegularExpression('/^Expires: (\S+)$/m', $response->getContent());
        preg_match('/^Expires: (\S+)$/m', $response->getContent(), $m);
        $this->assertTrue(now()->lt($m[1]));

        config(['portfolio.security_contact' => null, 'portfolio.contact_recipient' => null]);
        $this->get('/.well-known/security.txt')->assertNotFound();
    }

    public function test_account_setup_password_needs_twelve_characters(): void
    {
        $this->assertNotNull(Password::default());
        $validator = validator(['password' => 'short-pass1'], ['password' => [Password::default()]]);
        $this->assertTrue($validator->fails());
    }

    private function contact(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Visitor',
            'email' => 'visitor@example.test',
            'subject' => 'A collaboration',
            'message' => 'I would like to discuss a project.',
            'submission_token' => Crypt::encryptString((string) (time() - 5)),
        ], $overrides);
    }

    private function currentCode(TwoFactor $totp, string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin(strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }

        return $totp->codeAt($key, intdiv(now()->timestamp, 30));
    }
}
