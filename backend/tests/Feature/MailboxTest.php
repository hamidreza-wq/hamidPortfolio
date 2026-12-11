<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Mailbox\MailboxClient;
use App\Services\Mailbox\MailboxUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\FakeMailboxClient;
use Tests\TestCase;

class MailboxTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailboxClient $imap;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config([
            'mailbox.imap' => ['host' => 'imap.example.test', 'port' => 993, 'encryption' => 'ssl', 'username' => 'hamid@example.test', 'password' => 'imap-secret-password', 'timeout' => 5],
            'mailbox.address' => 'hamid@example.test',
            'mailbox.name' => 'Hamid',
            'mailbox.mailer' => 'array',
        ]);
        $this->imap = new FakeMailboxClient;
        $this->app->instance(MailboxClient::class, $this->imap);
        $this->owner = User::factory()->create(['is_admin' => true, 'role' => 'owner']);
    }

    private function mail(string $subject = 'Hello there', string $from = 'Alice <alice@example.org>', ?string $html = null, array $attachments = [], string $extraHeaders = ''): string
    {
        $boundary = 'b-'.md5($subject.$from);
        $headers = "From: {$from}\r\nTo: Hamid <hamid@example.test>, Bob <bob@example.org>\r\nCc: carol@example.org\r\nSubject: {$subject}\r\nDate: Thu, 10 Dec 2026 10:00:00 +0000\r\nMessage-ID: <".md5($subject)."@example.org>\r\n{$extraHeaders}MIME-Version: 1.0\r\n";
        if ($html === null && $attachments === []) {
            return $headers."Content-Type: text/plain; charset=utf-8\r\n\r\nPlain body for {$subject}\r\n";
        }
        $body = "--{$boundary}\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nPlain body for {$subject}\r\n";
        if ($html !== null) {
            $body .= "--{$boundary}\r\nContent-Type: text/html; charset=utf-8\r\n\r\n{$html}\r\n";
        }
        foreach ($attachments as [$name, $type, $content]) {
            $body .= "--{$boundary}\r\nContent-Type: {$type}; name=\"{$name}\"\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($content))."\r\n";
        }

        return $headers."Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n\r\n{$body}--{$boundary}--\r\n";
    }

    private function sent(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
    }

    private function sendForm(array $overrides = []): array
    {
        return $overrides + ['mode' => 'new', 'to' => 'Dana <dana@example.org>', 'subject' => 'Quote', 'body' => 'Hello Dana', 'send_token' => Str::random(40)];
    }

    // --- Access --------------------------------------------------------------

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/admin/mailbox')->assertRedirect('/admin/login');
        $this->get('/admin/mailbox/poll')->assertRedirect('/admin/login');
        $this->post('/admin/mailbox/send', $this->sendForm())->assertRedirect('/admin/login');
        $this->assertSame([], $this->sent());
    }

    public function test_only_owners_can_use_the_mailbox(): void
    {
        $uid = $this->imap->add('INBOX', $this->mail());
        $nonAdmin = User::factory()->create(['is_admin' => false]);
        $this->actingAs($nonAdmin)->get('/admin/mailbox')->assertForbidden();

        foreach (['administrator', 'support', 'editor', 'seo'] as $role) {
            $this->flushSession();
            $user = User::factory()->create(['is_admin' => true, 'role' => $role]);
            $this->actingAs($user)->get('/admin/mailbox')->assertForbidden();
            $this->actingAs($user)->get('/admin/mailbox/poll')->assertForbidden();
            $this->actingAs($user)->get('/admin/mailbox/message?folder=INBOX&uid='.$uid)->assertForbidden();
            $this->actingAs($user)->post('/admin/mailbox/send', $this->sendForm())->assertForbidden();
            $this->actingAs($user)->get('/admin')->assertOk()->assertDontSee('data-mailbox-badge', false)->assertDontSee('admin/mailbox/poll');
        }
        $this->assertSame([], $this->sent());

        $this->flushSession();
        $this->actingAs($this->owner)->get('/admin')->assertOk()->assertSee('data-mailbox-badge', false)->assertSee('Unread email');
        $this->actingAs($this->owner)->get('/admin/mailbox')->assertOk();
    }

    public function test_csrf_is_required_for_every_change(): void
    {
        $uid = $this->imap->add('INBOX', $this->mail());
        $this->app['env'] = 'local';
        $this->actingAs($this->owner);
        $this->post('/admin/mailbox/send', $this->sendForm())->assertStatus(419);
        $this->patch('/admin/mailbox/message/seen', ['folder' => 'INBOX', 'uid' => $uid, 'seen' => 1])->assertStatus(419);
        $this->post('/admin/mailbox/message/move', ['folder' => 'INBOX', 'uid' => $uid, 'to' => 'trash'])->assertStatus(419);
        $this->delete('/admin/mailbox/message', ['folder' => 'INBOX', 'uid' => $uid])->assertStatus(419);
        $this->assertSame([], $this->sent());
        $this->assertSame([], $this->imap->folders['INBOX'][$uid]['flags']);
    }

    public function test_changes_are_not_accepted_over_get(): void
    {
        $this->actingAs($this->owner)->get('/admin/mailbox/send')->assertStatus(405);
        $this->actingAs($this->owner)->get('/admin/mailbox/message/move')->assertStatus(405);
        $this->actingAs($this->owner)->get('/admin/mailbox/message/seen')->assertStatus(405);
    }

    // --- Reading -------------------------------------------------------------

    public function test_folders_and_messages_are_listed_newest_first(): void
    {
        $this->imap->add('INBOX', $this->mail('Older message'), ['\\Seen']);
        $this->imap->add('INBOX', $this->mail('Newer message'));
        $this->imap->add('INBOX.Junk', $this->mail('Cheap pills'));

        $this->actingAs($this->owner)->get('/admin/mailbox')
            ->assertOk()
            ->assertSeeInOrder(['Inbox', 'Sent', 'Spam', 'Trash'])
            ->assertSeeInOrder(['Newer message', 'Older message'])
            ->assertSee('2 messages')
            ->assertDontSee('Cheap pills');

        $this->actingAs($this->owner)->get('/admin/mailbox?folder=INBOX.Junk')->assertOk()->assertSee('Cheap pills');
    }

    public function test_search_passes_the_term_and_strips_control_characters(): void
    {
        $this->imap->add('INBOX', $this->mail('Invoice 42'));
        $this->imap->add('INBOX', $this->mail('Holiday photos'));

        $this->actingAs($this->owner)->get('/admin/mailbox?q='.urlencode("Invoice\r\n"))
            ->assertOk()->assertSee('Invoice 42')->assertDontSee('Holiday photos');
        $this->assertSame('Invoice', end($this->imap->searches)['term']);
    }

    public function test_unknown_folders_and_bad_uids_are_refused(): void
    {
        $uid = $this->imap->add('INBOX', $this->mail());
        $this->actingAs($this->owner);
        $this->get('/admin/mailbox?folder=INBOX.Secret')->assertNotFound();
        $this->get('/admin/mailbox/message?folder='.urlencode('INBOX" DELETE "INBOX').'&uid='.$uid)->assertNotFound();
        $this->get('/admin/mailbox/message?folder=INBOX&uid=1:*')->assertSessionHasErrors('uid');
        $this->get('/admin/mailbox/message?folder=INBOX&uid=0')->assertSessionHasErrors('uid');
        $this->get('/admin/mailbox/message?folder=INBOX&uid=999')->assertNotFound();
        $this->post('/admin/mailbox/message/move', ['folder' => 'INBOX', 'uid' => $uid, 'to' => 'INBOX.Secret'])->assertSessionHasErrors('to');
        $this->assertArrayHasKey($uid, $this->imap->folders['INBOX']);
    }

    public function test_opening_a_message_does_not_mark_it_read_until_patched(): void
    {
        $uid = $this->imap->add('INBOX', $this->mail('Unread one'));
        $this->actingAs($this->owner)->get('/admin/mailbox/message?folder=INBOX&uid='.$uid)
            ->assertOk()->assertSee('Unread one')->assertSee('alice@example.org')->assertSee('Plain body for Unread one');
        $this->assertSame([], $this->imap->folders['INBOX'][$uid]['flags']);

        $this->actingAs($this->owner)->patchJson('/admin/mailbox/message/seen', ['folder' => 'INBOX', 'uid' => $uid, 'seen' => true])->assertOk();
        $this->assertSame(['\\Seen'], $this->imap->folders['INBOX'][$uid]['flags']);

        $this->actingAs($this->owner)->patch('/admin/mailbox/message/seen', ['folder' => 'INBOX', 'uid' => $uid, 'seen' => 0])->assertRedirect();
        $this->assertSame([], $this->imap->folders['INBOX'][$uid]['flags']);
    }

    public function test_html_is_sanitized_and_framed_without_scripts(): void
    {
        $html = '<p onclick="steal()">Hi <b>there</b></p><script>alert(1)</script>'
            .'<img src="x" onerror="alert(2)"><iframe src="https://evil.example"></iframe>'
            .'<a href="javascript:alert(3)">bad</a><a href="https://example.org/ok">good</a>'
            .'<form action="https://evil.example"><input name="password"></form><object data="x.swf"></object>'
            .'<style>body{display:none}</style><svg onload="alert(4)"></svg><img src="https://tracker.example/pixel.gif">';
        $uid = $this->imap->add('INBOX', $this->mail('Styled', html: $html));
        $this->actingAs($this->owner);

        $page = $this->get('/admin/mailbox/message?folder=INBOX&uid='.$uid)->assertOk();
        $this->assertMatchesRegularExpression('~<iframe[^>]+sandbox="allow-popups allow-popups-to-escape-sandbox"~', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('~sandbox="[^"]*(allow-scripts|allow-same-origin)~', $page->getContent());
        $page->assertSee('Load pictures');

        $cssOnly = $this->imap->add('INBOX', $this->mail('Background', html: '<div style="background:url(\'https://tracker.example/bg.png\')">Hi</div>'));
        $this->get('/admin/mailbox/message?folder=INBOX&uid='.$cssOnly)->assertSee('Load pictures');

        $body = $this->get('/admin/mailbox/message/body?folder=INBOX&uid='.$uid)->assertOk();
        $content = $body->getContent();
        foreach (['<script', 'alert(1)', 'onerror', 'onclick', '<iframe', 'javascript:', '<form', '<object', 'display:none', 'onload', '<svg'] as $bad) {
            $this->assertStringNotContainsStringIgnoringCase($bad, $content);
        }
        $this->assertStringContainsString('<b>there</b>', $content);
        $this->assertStringContainsString('href="https://example.org/ok" rel="noopener noreferrer" target="_blank"', $content);

        $csp = $body->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringContainsString('sandbox', $csp);
        $this->assertStringNotContainsString('script-src', $csp);
        $this->assertStringContainsString('img-src data:;', $csp, 'Remote pictures are blocked until asked for.');
        $this->assertSame('nosniff', $body->headers->get('X-Content-Type-Options'));

        $withImages = $this->get('/admin/mailbox/message/body?folder=INBOX&uid='.$uid.'&images=1');
        $this->assertStringContainsString('img-src data: https: http:;', $withImages->headers->get('Content-Security-Policy'));
    }

    public function test_attachments_always_download_with_safe_headers(): void
    {
        $uid = $this->imap->add('INBOX', $this->mail('Files', attachments: [
            ['../../etc/evil"name.html', 'text/html', '<script>alert(1)</script>'],
            ['drawing.svg', 'image/svg+xml', '<svg onload="alert(1)"/>'],
            ['report.pdf', 'application/pdf', '%PDF-1.4 test'],
        ]));
        $this->actingAs($this->owner);
        $this->get('/admin/mailbox/message?folder=INBOX&uid='.$uid)->assertOk()->assertSee('report.pdf');

        foreach ([0, 1, 2] as $part) {
            $response = $this->get("/admin/mailbox/message/attachment?folder=INBOX&uid={$uid}&part={$part}")->assertOk();
            $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            $disposition = $response->headers->get('Content-Disposition');
            $this->assertStringStartsWith('attachment;', $disposition);
            $this->assertStringNotContainsString('..', $disposition);
            $this->assertStringNotContainsString('/', $disposition);
            $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        }
        $this->get("/admin/mailbox/message/attachment?folder=INBOX&uid={$uid}&part=9")->assertNotFound();
    }

    // --- Sending -------------------------------------------------------------

    public function test_sending_delivers_and_saves_a_copy_to_sent(): void
    {
        $this->actingAs($this->owner)->post('/admin/mailbox/send', $this->sendForm([
            'cc' => 'eve@example.org', 'bcc' => 'frank@example.org',
            'attachments' => [UploadedFile::fake()->createWithContent('notes.txt', 'Some notes')],
        ]))->assertRedirect('/admin/mailbox')->assertSessionHas('status', 'Message sent. A copy is in your Sent folder.');

        $this->assertCount(1, $this->sent());
        $email = $this->sent()[0]->getOriginalMessage();
        $this->assertSame('hamid@example.test', $email->getFrom()[0]->getAddress());
        $this->assertSame('dana@example.org', $email->getTo()[0]->getAddress());
        $this->assertSame('Dana', $email->getTo()[0]->getName());
        $this->assertSame('eve@example.org', $email->getCc()[0]->getAddress());
        $this->assertSame('Quote', $email->getSubject());
        $this->assertSame('notes.txt', $email->getAttachments()[0]->getFilename());

        $copy = array_values($this->imap->folders['INBOX.Sent']);
        $this->assertCount(1, $copy);
        $this->assertSame(['\\Seen'], $copy[0]['flags']);
        $this->assertStringContainsString('Subject: Quote', $copy[0]['source']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mailbox.sent', 'user_id' => $this->owner->id]);
    }

    public function test_replies_are_threaded_and_forwards_carry_attachments(): void
    {
        $uid = $this->imap->add('INBOX', $this->mail('Project brief', attachments: [['brief.pdf', 'application/pdf', '%PDF brief']], extraHeaders: "References: <first@example.org>\r\n"));
        $id = md5('Project brief').'@example.org';
        $this->actingAs($this->owner);

        $this->get("/admin/mailbox/compose?mode=reply-all&folder=INBOX&uid={$uid}")->assertOk()
            ->assertSee('Re: Project brief')->assertSee('alice@example.org')->assertSee('bob@example.org')->assertSee('carol@example.org')
            ->assertDontSee('value="&quot;Hamid&quot; &lt;hamid@example.test&gt;', false);

        $this->post('/admin/mailbox/send', $this->sendForm(['mode' => 'reply', 'folder' => 'INBOX', 'uid' => $uid, 'to' => 'alice@example.org', 'subject' => 'Re: Project brief']))->assertRedirect('/admin/mailbox');
        $headers = $this->sent()[0]->getOriginalMessage()->getHeaders();
        $this->assertSame(["<{$id}>"], [$headers->get('In-Reply-To')->getBodyAsString()]);
        $this->assertSame("<first@example.org> <{$id}>", $headers->get('References')->getBodyAsString());

        $this->get("/admin/mailbox/compose?mode=forward&folder=INBOX&uid={$uid}")->assertOk()->assertSee('Fwd: Project brief')->assertSee('brief.pdf');
        $this->post('/admin/mailbox/send', $this->sendForm(['mode' => 'forward', 'folder' => 'INBOX', 'uid' => $uid, 'forward_attachments' => 1]))->assertRedirect('/admin/mailbox');
        $forward = $this->sent()[1]->getOriginalMessage();
        $this->assertSame('brief.pdf', $forward->getAttachments()[0]->getFilename());
        $this->assertNull($forward->getHeaders()->get('In-Reply-To'));
    }

    public function test_header_injection_and_bad_addresses_are_refused(): void
    {
        $this->actingAs($this->owner);
        $attempts = [
            ['to' => "dana@example.org\r\nBcc: victim@example.org"],
            ['to' => "dana@example.org\nBcc: victim@example.org"],
            ['to' => 'Dana <dana@example.org>, not-an-address'],
            ['to' => '"x" <dana@example.org>bcc:victim@example.org'],
            ['cc' => 'eve@example.org%0d%0aBcc:victim@example.org'],
            ['bcc' => "frank@example.org\r\nSubject: hijacked"],
            ['subject' => "Hello\r\nBcc: victim@example.org"],
            ['subject' => "Hello\nX-Evil: 1"],
            ['to' => ''],
        ];
        foreach ($attempts as $attempt) {
            $this->post('/admin/mailbox/send', $this->sendForm($attempt))->assertStatus(422)->assertSee('error-box', false);
        }
        $this->assertSame([], $this->sent());
        $this->assertSame([], $this->imap->folders['INBOX.Sent']);
    }

    public function test_attachment_size_and_count_are_capped(): void
    {
        config(['mailbox.max_attachment_kb' => 10, 'mailbox.max_attachments' => 2]);
        $this->actingAs($this->owner);
        $this->post('/admin/mailbox/send', $this->sendForm(['attachments' => [UploadedFile::fake()->create('big.bin', 11)]]))->assertStatus(422)->assertSee('must not be greater than 10 kilobytes');
        $this->post('/admin/mailbox/send', $this->sendForm(['attachments' => [UploadedFile::fake()->create('a.txt', 1), UploadedFile::fake()->create('b.txt', 1), UploadedFile::fake()->create('c.txt', 1)]]))->assertStatus(422)->assertSee('must not have more than 2 items');
        $this->assertSame([], $this->sent());
    }

    public function test_sending_is_rate_limited(): void
    {
        config(['mailbox.sends_per_hour' => 2]);
        $this->actingAs($this->owner);
        $this->post('/admin/mailbox/send', $this->sendForm())->assertRedirect('/admin/mailbox');
        $this->post('/admin/mailbox/send', $this->sendForm())->assertRedirect('/admin/mailbox');
        $this->post('/admin/mailbox/send', $this->sendForm(['body' => 'Keep my draft']))->assertStatus(429)
            ->assertSee('most emails allowed in an hour')->assertSee('Keep my draft');
        $this->assertCount(2, $this->sent());

        // Reading mail has its own counters, so the shared limit that guards
        // deploys, backups and two-factor is untouched.
        $this->post('/admin/backups', [])->assertStatus(302);
    }

    public function test_a_form_is_sent_only_once_and_drafts_never_reach_the_session(): void
    {
        $this->actingAs($this->owner);
        $form = $this->sendForm(['body' => 'Draft body text']);
        $this->post('/admin/mailbox/send', $form)->assertRedirect('/admin/mailbox');
        $this->post('/admin/mailbox/send', $form)->assertRedirect('/admin/mailbox')->assertSessionHas('status', 'That email was already sent.');
        $this->assertCount(1, $this->sent());

        $failed = $this->post('/admin/mailbox/send', $this->sendForm(['to' => 'not-an-address', 'body' => 'Draft body text']));
        $failed->assertStatus(422)->assertSee('Draft body text');
        $this->assertStringNotContainsString('Draft body text', json_encode(session()->all()));
    }

    public function test_very_large_messages_are_not_downloaded(): void
    {
        config(['mailbox.max_open_mb' => 1]);
        $uid = $this->imap->add('INBOX', $this->mail('Huge', attachments: [['big.bin', 'application/octet-stream', str_repeat('x', 1_200_000)]]));
        $this->actingAs($this->owner)->get('/admin/mailbox/message?folder=INBOX&uid='.$uid)
            ->assertRedirect('/admin/mailbox')->assertSessionHasErrors('mailbox');
        $this->actingAs($this->owner)->get('/admin/mailbox/message/body?folder=INBOX&uid='.$uid)->assertStatus(503);
    }

    public function test_long_hostile_headers_are_bounded_and_reply_to_is_flagged(): void
    {
        $uid = $this->imap->add('INBOX', $this->mail('Odd', extraHeaders: 'Reply-To: '.str_repeat('"a, ', 20000)."x@example.org\r\nX-Pad: 1\r\n"));
        $this->imap->add('INBOX', $this->mail('Phish', extraHeaders: "Reply-To: thief@example.net\r\n"));
        $started = microtime(true);
        $this->actingAs($this->owner)->get('/admin/mailbox')->assertOk()->assertSee('Odd');
        $this->actingAs($this->owner)->get('/admin/mailbox/message?folder=INBOX&uid='.$uid)->assertOk();
        $this->assertLessThan(5, microtime(true) - $started);
        $this->actingAs($this->owner)->get('/admin/mailbox/message?folder=INBOX&uid=2')->assertOk()->assertSee('Replies go to a different address');
    }

    public function test_message_bodies_are_not_logged(): void
    {
        Log::spy();
        $this->actingAs($this->owner)->post('/admin/mailbox/send', $this->sendForm(['body' => 'Top secret body text']))->assertRedirect('/admin/mailbox');
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');
        $details = AuditLog::where('action', 'mailbox.sent')->firstOrFail()->getRawOriginal('details');
        $this->assertStringNotContainsString('Top secret body text', (string) $details);
        $this->assertStringNotContainsString('Quote', (string) $details);
    }

    // --- Moving and deleting -------------------------------------------------

    public function test_moving_to_trash_and_deleting_only_from_trash(): void
    {
        $uid = $this->imap->add('INBOX', $this->mail('Bin me'));
        $this->actingAs($this->owner);

        $this->delete('/admin/mailbox/message', ['folder' => 'INBOX', 'uid' => $uid])->assertSessionHasErrors('mailbox');
        $this->assertArrayHasKey($uid, $this->imap->folders['INBOX']);

        $this->post('/admin/mailbox/message/move', ['folder' => 'INBOX', 'uid' => $uid, 'to' => 'trash'])->assertRedirect();
        $this->assertSame([], $this->imap->folders['INBOX']);
        $trashUid = array_key_first($this->imap->folders['INBOX.Trash']);

        $this->delete('/admin/mailbox/message', ['folder' => 'INBOX.Trash', 'uid' => $trashUid])->assertRedirect()->assertSessionHas('status');
        $this->assertSame([], $this->imap->folders['INBOX.Trash']);

        $spam = $this->imap->add('INBOX', $this->mail('Spammy'));
        $this->post('/admin/mailbox/message/move', ['folder' => 'INBOX', 'uid' => $spam, 'to' => 'spam'])->assertRedirect();
        $this->assertCount(1, $this->imap->folders['INBOX.Junk']);
    }

    // --- Polling and failures ------------------------------------------------

    public function test_poll_returns_the_unread_count_and_caches_it(): void
    {
        $this->imap->add('INBOX', $this->mail('One'));
        $this->imap->add('INBOX', $this->mail('Two'), ['\\Seen']);
        $this->actingAs($this->owner);

        $this->getJson('/admin/mailbox/poll')->assertOk()->assertJson(['unread' => 1, 'error' => null]);
        $this->imap->add('INBOX', $this->mail('Three'));
        $this->getJson('/admin/mailbox/poll')->assertOk()->assertJson(['unread' => 1]);
        $this->assertSame(1, $this->imap->statusCalls, 'The second poll is served from the cache.');

        $this->travel(31)->seconds();
        $this->getJson('/admin/mailbox/poll')->assertOk()->assertJson(['unread' => 2]);
    }

    public function test_poll_does_not_keep_an_idle_session_alive(): void
    {
        config(['session.lifetime' => 10]);
        $this->actingAs($this->owner)->get('/admin')->assertOk();
        for ($minute = 1; $minute <= 11; $minute++) {
            $this->travel(1)->minutes();
            $this->getJson('/admin/mailbox/poll');
        }
        $this->getJson('/admin/mailbox/poll')->assertStatus(401);
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_activity_keeps_the_session_alive(): void
    {
        config(['session.lifetime' => 10]);
        $this->actingAs($this->owner)->get('/admin')->assertOk();
        $this->travel(9)->minutes();
        $this->get('/admin/mailbox')->assertOk();
        $this->travel(9)->minutes();
        $this->get('/admin')->assertOk();
    }

    public function test_login_failures_show_a_clear_message_without_secrets(): void
    {
        $this->imap->failure = MailboxUnavailable::login();
        $this->actingAs($this->owner);

        $this->get('/admin/mailbox')->assertOk()->assertSee('The mail server refused the sign-in')
            ->assertDontSee('imap-secret-password')->assertDontSee('Stack trace')->assertDontSee('vendor/');
        $poll = $this->getJson('/admin/mailbox/poll')->assertOk()->assertJson(['unread' => null]);
        $this->assertStringNotContainsString('imap-secret-password', $poll->getContent());

        // A failure is remembered, so the poller does not retry a bad password every minute.
        $this->imap->failure = null;
        $this->getJson('/admin/mailbox/poll')->assertJson(['unread' => null]);
        $this->assertSame(0, $this->imap->statusCalls);
    }

    public function test_unconfigured_mailbox_explains_what_to_do(): void
    {
        config(['mailbox.imap.password' => null]);
        $this->actingAs($this->owner)->get('/admin/mailbox')->assertOk()->assertSee('The mailbox is not set up');
        $this->actingAs($this->owner)->getJson('/admin/mailbox/poll')->assertOk()->assertJson(['unread' => null]);
    }
}
