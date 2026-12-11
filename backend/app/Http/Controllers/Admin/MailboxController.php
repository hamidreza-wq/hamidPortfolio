<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Mailbox\EmailHtml;
use App\Services\Mailbox\Mailbox;
use App\Services\Mailbox\MailboxSender;
use App\Services\Mailbox\MailboxUnavailable;
use App\Services\Mailbox\MessageParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The site owner's own mailbox, read over IMAP and sent through SMTP.
 *
 * Reading never changes the mailbox (messages are fetched with PEEK);
 * every change is a POST, PATCH or DELETE with a CSRF token. Folder names and
 * UIDs from a request are checked against what the server listed before use.
 */
class MailboxController extends Controller
{
    private const MAX_UID = 4294967295;

    public function __construct(private readonly Mailbox $mailbox) {}

    public function index(Request $request)
    {
        $data = $request->validate([
            'folder' => ['nullable', 'string', 'max:255'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        if (! $this->mailbox->configured()) {
            return view('admin.mailbox.index', ['error' => MailboxUnavailable::notConfigured()->getMessage()] + $this->empty());
        }
        try {
            $folders = $this->mailbox->folders();
            $folder = isset($data['folder']) ? $this->mailbox->folder($data['folder']) : $this->mailbox->folderFor('inbox');
            abort_if($folder === null, 404);
            $term = $this->term($data['q'] ?? null);
            $messages = $this->mailbox->page($folder, (int) ($data['page'] ?? 1), $term, route('admin.mailbox.index'));
            $this->rememberUnread($folders);
        } catch (MailboxUnavailable $e) {
            return view('admin.mailbox.index', ['error' => $e->getMessage()] + $this->empty());
        }

        return view('admin.mailbox.index', [
            'error' => null,
            'folders' => $folders,
            'folder' => $folder,
            'messages' => $messages,
            'term' => $term,
            'address' => $this->mailbox->address(),
        ]);
    }

    public function show(Request $request)
    {
        [$folder, $uid] = $this->locate($request);
        try {
            $message = $this->mailbox->message($folder, $uid);
        } catch (MailboxUnavailable $e) {
            return redirect()->route('admin.mailbox.index')->withErrors(['mailbox' => $e->getMessage()]);
        }
        abort_if($message === null, 404);
        $html = app(EmailHtml::class);
        $sanitized = $message['html'] !== '' ? $html->sanitize($message['html']) : '';

        return view('admin.mailbox.show', [
            'folders' => $this->mailbox->folders(),
            'folder' => $folder,
            'message' => $message,
            'hasHtml' => trim(strip_tags($sanitized, '<img>')) !== '',
            'hasRemote' => $sanitized !== '' && $html->hasRemoteContent($sanitized),
            'address' => $this->mailbox->address(),
        ]);
    }

    /**
     * The HTML body, for a sandboxed iframe on the message page. Its own CSP
     * allows no scripts, no frames, no forms and no network requests, except
     * images once the reader chooses to load them.
     */
    public function body(Request $request)
    {
        [$folder, $uid] = $this->locate($request);
        $images = $request->boolean('images');
        try {
            $message = $this->mailbox->message($folder, $uid);
        } catch (MailboxUnavailable) {
            abort(503);
        }
        abort_if($message === null, 404);
        $html = app(EmailHtml::class);
        $body = $html->sanitize($html->inlineImages($message['html'], array_values($message['attachments'])));
        $document = '<!doctype html><html><head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><base target="_blank">'
            .'<style>body{margin:0;padding:16px;font:14px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif;color:#1d1b24;background:#fff;word-wrap:break-word}img{max-width:100%;height:auto}table{max-width:100%}pre{white-space:pre-wrap}</style>'
            .'</head><body>'.$body.'</body></html>';

        return response($document, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "sandbox allow-popups allow-popups-to-escape-sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:".($images ? ' https: http:' : '')."; font-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'",
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Attachments always download: never rendered by the browser, whatever their type. */
    public function attachment(Request $request)
    {
        [$folder, $uid] = $this->locate($request);
        $index = (int) $request->validate(['part' => ['required', 'integer', 'min:0', 'max:1000']])['part'];
        try {
            $message = $this->mailbox->message($folder, $uid);
        } catch (MailboxUnavailable) {
            abort(503);
        }
        $attachment = $message['attachments'][$index] ?? null;
        abort_if($attachment === null, 404);
        $name = app(MailboxSender::class)->fileName($attachment['name']);
        $fallback = Str::ascii($name);
        $fallback = trim((string) preg_replace('/[^A-Za-z0-9._ ()-]+/', '_', $fallback), ' ._') ?: 'attachment';

        return response($attachment['content'], 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback),
            'Content-Length' => (string) strlen($attachment['content']),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function compose(Request $request)
    {
        $mode = $request->validate(['mode' => ['nullable', 'in:new,reply,reply-all,forward']])['mode'] ?? 'new';
        $draft = ['mode' => $mode, 'to' => '', 'cc' => '', 'subject' => '', 'body' => '', 'folder' => null, 'uid' => null, 'attachments' => []];
        if ($mode !== 'new') {
            [$folder, $uid] = $this->locate($request);
            try {
                $original = $this->mailbox->message($folder, $uid);
            } catch (MailboxUnavailable $e) {
                return redirect()->route('admin.mailbox.index')->withErrors(['mailbox' => $e->getMessage()]);
            }
            abort_if($original === null, 404);
            $draft = $this->draftFrom($mode, $original, $folder) + $draft;
        }

        return view('admin.mailbox.compose', [
            'draft' => $draft,
            'address' => $this->mailbox->address(),
            'limits' => $this->limits(),
            'sendToken' => Str::random(40),
            'forwardChecked' => true,
        ]);
    }

    /**
     * Problems are answered by showing the form again directly, not with a
     * redirect: a redirect would flash the email text into the session, which
     * is stored in the database.
     */
    public function send(Request $request, MailboxSender $sender): RedirectResponse|Response
    {
        try {
            return $this->deliver($request, $sender);
        } catch (ValidationException $e) {
            return $this->refill($request, $e->errors(), 422);
        } catch (MailboxUnavailable $e) {
            return $this->refill($request, ['mailbox' => [$e->getMessage()]], 503);
        }
    }

    /** The compose form again, filled from the request, with these errors. */
    public function refill(Request $request, array $errors, int $status, bool $lookup = true): Response
    {
        $mode = in_array($request->input('mode'), ['new', 'reply', 'reply-all', 'forward'], true) ? $request->input('mode') : 'new';
        $text = fn (string $key, int $max) => is_string($request->input($key)) ? mb_substr($request->input($key), 0, $max) : '';
        $draft = ['mode' => $mode, 'to' => $text('to', 5000), 'cc' => $text('cc', 5000), 'bcc' => $text('bcc', 5000), 'subject' => $text('subject', 300), 'body' => $text('body', 200000), 'folder' => null, 'uid' => null, 'attachments' => []];
        if ($mode !== 'new' && ! $lookup) {
            $draft['mode'] = 'new';
        } elseif ($mode !== 'new') {
            try {
                $folder = $this->mailbox->folder(is_string($request->input('folder')) ? $request->input('folder') : null);
                $uid = filter_var($request->input('uid'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_UID]]);
                $original = $folder && $uid ? $this->mailbox->message($folder, $uid) : null;
            } catch (MailboxUnavailable) {
                $original = null;
            }
            if ($original === null) {
                $draft['mode'] = 'new';
            } else {
                $draft['folder'] = $folder['path'];
                $draft['uid'] = $uid;
                $draft['attachments'] = array_map(fn ($a) => ['name' => $a['name'], 'size' => $a['size']], array_values($original['attachments']));
            }
        }

        return response(view('admin.mailbox.compose', [
            'draft' => $draft,
            'address' => $this->mailbox->address(),
            'limits' => $this->limits(),
            'sendToken' => Str::random(40),
            'forwardChecked' => $request->boolean('forward_attachments'),
        ])->withErrors($errors), $status);
    }

    private function limits(): array
    {
        return ['files' => (int) config('mailbox.max_attachments'), 'file_kb' => (int) config('mailbox.max_attachment_kb'), 'total_kb' => (int) config('mailbox.max_total_attachment_kb')];
    }

    private function deliver(Request $request, MailboxSender $sender): RedirectResponse
    {
        $maxFiles = (int) config('mailbox.max_attachments');
        $data = $request->validate([
            'mode' => ['required', 'in:new,reply,reply-all,forward'],
            'to' => ['required', 'string', 'max:5000'],
            'cc' => ['nullable', 'string', 'max:5000'],
            'bcc' => ['nullable', 'string', 'max:5000'],
            'subject' => ['nullable', 'string', 'max:300', 'not_regex:/[\r\n\x00]/'],
            'body' => ['nullable', 'string', 'max:200000'],
            'folder' => ['nullable', 'required_unless:mode,new', 'string', 'max:255'],
            'uid' => ['nullable', 'required_unless:mode,new', 'integer', 'min:1', 'max:'.self::MAX_UID],
            'forward_attachments' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array', 'max:'.$maxFiles],
            'attachments.*' => ['file', 'max:'.(int) config('mailbox.max_attachment_kb')],
            'send_token' => ['required', 'string', 'size:40', 'alpha_num'],
        ], [
            'subject.not_regex' => 'The subject must be on one line.',
        ]);

        $mail = [
            'to' => $this->recipients($data['to'], 'to'),
            'cc' => $this->recipients($data['cc'] ?? '', 'cc'),
            'bcc' => $this->recipients($data['bcc'] ?? '', 'bcc'),
            'subject' => (string) ($data['subject'] ?? ''),
            'body' => str_replace(["\r\n", "\r"], "\n", (string) ($data['body'] ?? '')),
            'in_reply_to' => null,
            'references' => [],
        ];
        if ($mail['to'] === []) {
            throw ValidationException::withMessages(['to' => 'Add at least one recipient.']);
        }
        if (count($mail['to']) + count($mail['cc']) + count($mail['bcc']) > (int) config('mailbox.max_recipients')) {
            throw ValidationException::withMessages(['to' => 'Send to at most '.config('mailbox.max_recipients').' people at once.']);
        }
        $uploads = array_values($request->file('attachments', []));
        $total = array_sum(array_map(fn ($file) => (int) $file->getSize(), $uploads));

        $forwarded = [];
        if ($data['mode'] !== 'new') {
            $folder = $this->mailbox->folder($data['folder'] ?? null);
            abort_if($folder === null, 404);
            $original = $this->mailbox->message($folder, (int) $data['uid']);
            abort_if($original === null, 404);
            if (in_array($data['mode'], ['reply', 'reply-all'], true) && $original['message_id']) {
                $mail['in_reply_to'] = $original['message_id'];
                $mail['references'] = array_values(array_unique(array_slice([...$original['references'], $original['message_id']], -20)));
            }
            if ($data['mode'] === 'forward' && $request->boolean('forward_attachments')) {
                foreach ($original['attachments'] as $attachment) {
                    $forwarded[] = ['name' => $attachment['name'], 'type' => $attachment['type'], 'content' => $attachment['content']];
                    $total += $attachment['size'];
                }
            }
        }
        if (count($uploads) + count($forwarded) > $maxFiles) {
            throw ValidationException::withMessages(['attachments' => "Attach at most {$maxFiles} files."]);
        }
        if ($total > (int) config('mailbox.max_total_attachment_kb') * 1024) {
            throw ValidationException::withMessages(['attachments' => 'Attachments can add up to '.round(config('mailbox.max_total_attachment_kb') / 1024).' MB at most.']);
        }
        // Each form can be sent once: a double click or a resubmitted page
        // does not send the same email twice.
        $token = 'mailbox:send-token:'.hash('sha256', $request->user()->id.'|'.$data['send_token']);
        if (! Cache::add($token, true, now()->addDay())) {
            return redirect()->route('admin.mailbox.index')->with('status', 'That email was already sent.');
        }
        try {
            $result = $sender->send($mail, $uploads, $forwarded);
        } catch (MailboxUnavailable $e) {
            // Nothing was sent, so the same form may be sent again.
            Cache::forget($token);
            throw $e;
        }

        // Who it went to is recorded; the subject and body are not.
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'mailbox.sent', 'ip_address' => $request->ip(), 'details' => ['recipients' => count($mail['to']) + count($mail['cc']) + count($mail['bcc']), 'mode' => $data['mode']]]);

        return redirect()->route('admin.mailbox.index')->with('status', $result['saved_to_sent']
            ? 'Message sent. A copy is in your Sent folder.'
            : 'Message sent, but a copy could not be saved to your Sent folder.');
    }

    public function seen(Request $request): RedirectResponse|JsonResponse
    {
        [$folder, $uid] = $this->locate($request);
        $seen = $request->boolean('seen');
        try {
            $this->mailbox->markSeen($folder, $uid, $seen);
        } catch (MailboxUnavailable $e) {
            return $request->expectsJson() ? response()->json(['error' => $e->getMessage()], 503) : back()->withErrors(['mailbox' => $e->getMessage()]);
        }
        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('admin.mailbox.index', ['folder' => $folder['path']])->with('status', $seen ? 'Marked as read.' : 'Marked as unread.');
    }

    public function move(Request $request): RedirectResponse
    {
        [$folder, $uid] = $this->locate($request);
        $to = $request->validate(['to' => ['required', 'in:trash,spam,inbox']])['to'];
        try {
            $target = $this->mailbox->folderFor($to);
            if ($target === null) {
                return back()->withErrors(['mailbox' => 'Your mailbox has no '.Mailbox::ROLES[$to].' folder.']);
            }
            if ($target['path'] === $folder['path']) {
                return back();
            }
            $this->mailbox->move($folder, $uid, $target);
        } catch (MailboxUnavailable $e) {
            return back()->withErrors(['mailbox' => $e->getMessage()]);
        }

        return redirect()->route('admin.mailbox.index', ['folder' => $folder['path']])->with('status', 'Moved to '.$target['label'].'.');
    }

    /** Permanent deletion, only from Trash. */
    public function destroy(Request $request): RedirectResponse
    {
        [$folder, $uid] = $this->locate($request);
        if ($folder['role'] !== 'trash') {
            return back()->withErrors(['mailbox' => 'Move the message to Trash first. Only messages in Trash can be deleted for good.']);
        }
        try {
            $this->mailbox->delete($folder, $uid);
        } catch (MailboxUnavailable $e) {
            return back()->withErrors(['mailbox' => $e->getMessage()]);
        }
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'mailbox.deleted', 'ip_address' => $request->ip()]);

        return redirect()->route('admin.mailbox.index', ['folder' => $folder['path']])->with('status', 'Message deleted for good.');
    }

    /** Polled once a minute by every open dashboard page. Read-only. */
    public function poll(): JsonResponse
    {
        $result = $this->mailbox->unread();

        return response()->json($result + ['url' => route('admin.mailbox.index')], 200, ['Cache-Control' => 'private, no-store']);
    }

    /** @return array{0: array, 1: int} the listed folder and a valid UID */
    private function locate(Request $request): array
    {
        $data = $request->validate([
            'folder' => ['required', 'string', 'max:255'],
            'uid' => ['required', 'integer', 'min:1', 'max:'.self::MAX_UID],
        ]);
        if (! $this->mailbox->configured()) {
            abort(404);
        }
        try {
            $folder = $this->mailbox->folder($data['folder']);
        } catch (MailboxUnavailable $e) {
            throw ValidationException::withMessages(['mailbox' => $e->getMessage()]);
        }
        abort_if($folder === null, 404);

        return [$folder, (int) $data['uid']];
    }

    /**
     * Parses "Name <a@b.c>, d@e.f" into checked addresses. Anything with a
     * line break, or that is not a valid single address, is refused.
     *
     * @return list<array{name: string, email: string}>
     */
    private function recipients(string $value, string $field): array
    {
        if (preg_match('/[\r\n\x00]/', $value)) {
            throw ValidationException::withMessages([$field => 'Addresses must be on one line.']);
        }
        $list = [];
        foreach (app(MessageParser::class)->addresses(str_replace(';', ',', $value)) as $address) {
            $email = $address['email'];
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\s<>(),;:"\[\]\\\\]/', $email) || strlen($email) > 254) {
                throw ValidationException::withMessages([$field => '"'.Str::limit($email, 60).'" is not a valid email address.']);
            }
            $list[strtolower($email)] = ['name' => Str::limit(trim((string) preg_replace('/[<>"\\\\]+/', '', $address['name'])), 100, ''), 'email' => $email];
        }

        return array_values($list);
    }

    private function draftFrom(string $mode, array $original, array $folder): array
    {
        $me = strtolower($this->mailbox->address());
        $format = fn (array $list) => implode(', ', array_map(fn ($a) => $a['name'] !== '' ? '"'.str_replace('"', '', $a['name']).'" <'.$a['email'].'>' : $a['email'], $list));
        $who = $original['from'][0] ?? ['name' => '', 'email' => ''];
        $when = $original['date']?->format('D, j M Y \a\t H:i') ?? 'an unknown date';
        $quoted = $original['text'] !== '' ? $original['text'] : trim(html_entity_decode(strip_tags((string) preg_replace('~<br\s*/?>|</p>~i', "\n", $original['html']))));
        $subject = (string) preg_replace('/^((re|fwd?|aw|sv):\s*)+/i', '', $original['subject']);
        $draft = ['folder' => $folder['path'], 'uid' => $original['uid'], 'attachments' => array_map(fn ($a) => ['name' => $a['name'], 'size' => $a['size']], array_values($original['attachments']))];

        if ($mode === 'forward') {
            $header = "\n\n---------- Forwarded message ----------\nFrom: ".$format([$who])."\nDate: {$when}\nSubject: {$original['subject']}\nTo: ".$format($original['to'])."\n\n";

            return $draft + ['subject' => 'Fwd: '.$subject, 'body' => $header.$quoted];
        }
        $replyTo = $original['reply_to'] !== [] ? $original['reply_to'] : $original['from'];
        $to = array_values(array_filter($replyTo, fn ($a) => strtolower($a['email']) !== $me)) ?: $replyTo;
        $cc = [];
        if ($mode === 'reply-all') {
            $seen = array_map(fn ($a) => strtolower($a['email']), $to);
            foreach ([...$original['to'], ...$original['cc']] as $address) {
                $email = strtolower($address['email']);
                if ($email !== $me && ! in_array($email, $seen, true)) {
                    $cc[] = $address;
                    $seen[] = $email;
                }
            }
        }
        $body = "\n\nOn {$when}, ".($who['name'] ?: $who['email'])." wrote:\n".implode("\n", array_map(fn ($line) => '> '.$line, explode("\n", Str::limit($quoted, 50000))));

        return $draft + ['to' => $format($to), 'cc' => $format($cc), 'subject' => 'Re: '.$subject, 'body' => $body];
    }

    private function term(?string $term): ?string
    {
        $term = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $term));

        return $term === '' ? null : $term;
    }

    /** Listing the folders already gave the inbox count: refresh the badge cache with it. */
    private function rememberUnread(array $folders): void
    {
        foreach ($folders as $folder) {
            if ($folder['role'] === 'inbox') {
                $this->mailbox->rememberUnread($folder['unseen']);
            }
        }
    }

    private function empty(): array
    {
        return ['folders' => [], 'folder' => null, 'messages' => null, 'term' => null, 'address' => $this->mailbox->address()];
    }
}
