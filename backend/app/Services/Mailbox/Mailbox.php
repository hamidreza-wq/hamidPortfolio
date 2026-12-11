<?php

namespace App\Services\Mailbox;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The dashboard Mailbox: folders, message lists, messages and the inbox
 * unread count, read live over IMAP. Nothing is stored in the database.
 *
 * Folder names and UIDs that arrive in a request are only ever used after
 * they have been matched against what the server itself returned (folder())
 * so a request cannot name a folder or message the server did not list.
 */
class Mailbox
{
    public const ROLES = ['inbox' => 'Inbox', 'sent' => 'Sent', 'drafts' => 'Drafts', 'spam' => 'Spam', 'trash' => 'Trash'];

    public function __construct(
        private readonly MailboxClient $client,
        private readonly MessageParser $parser,
    ) {}

    public function configured(): bool
    {
        return filled(config('mailbox.imap.host')) && filled(config('mailbox.imap.username')) && filled(config('mailbox.imap.password'));
    }

    public function address(): string
    {
        return (string) config('mailbox.address');
    }

    /**
     * Folders with a role (inbox, sent, drafts, spam, trash or other), a
     * readable label and counts, in a friendly order.
     *
     * @return list<array{path: string, label: string, role: string, unseen: int, messages: int}>
     */
    public function folders(): array
    {
        // Listed once per request: kept on the request, not on this object,
        // so a long-lived instance never serves another request's folders.
        $memo = request()->attributes->get('mailbox.folders');
        if (is_array($memo)) {
            return $memo;
        }
        $folders = [];
        foreach ($this->client->folders() as $folder) {
            $attributes = array_map('strtolower', $folder['attributes']);
            if (in_array('\\noselect', $attributes, true) || in_array('\\nonexistent', $attributes, true)) {
                continue;
            }
            $path = $folder['path'];
            $leaf = Str::afterLast($path, $folder['delimiter'] ?: '.');
            $role = $this->role($path, $leaf, $attributes);
            $label = $role !== 'other' ? self::ROLES[$role] : $this->decodeName($leaf);
            $counts = $this->client->status($path);
            $folders[] = ['path' => $path, 'label' => $label, 'role' => $role, 'unseen' => $counts['unseen'], 'messages' => $counts['messages']];
        }
        $order = array_flip(array_keys(self::ROLES));
        usort($folders, fn ($a, $b) => [$order[$a['role']] ?? 9, $a['label']] <=> [$order[$b['role']] ?? 9, $b['label']]);

        request()->attributes->set('mailbox.folders', $folders);

        return $folders;
    }

    /** The folder the server listed under exactly this name, or null. */
    public function folder(?string $path): ?array
    {
        if (! is_string($path) || $path === '' || strlen($path) > 255) {
            return null;
        }
        foreach ($this->folders() as $folder) {
            if ($folder['path'] === $path) {
                return $folder;
            }
        }

        return null;
    }

    public function folderFor(string $role): ?array
    {
        foreach ($this->folders() as $folder) {
            if ($folder['role'] === $role) {
                return $folder;
            }
        }

        return null;
    }

    /** One page of a folder, newest first, optionally filtered by a search term. */
    public function page(array $folder, int $page, ?string $term, string $url): LengthAwarePaginator
    {
        $perPage = (int) config('mailbox.per_page', 25);
        $uids = $this->client->search($folder['path'], $term);
        // UIDs grow with arrival, so the highest UID is the newest message.
        rsort($uids, SORT_NUMERIC);
        $page = max(1, $page);
        $slice = array_slice($uids, ($page - 1) * $perPage, $perPage);
        $overview = $this->client->overview($folder['path'], $slice);
        $items = [];
        foreach ($slice as $uid) {
            if (! isset($overview[$uid])) {
                continue;
            }
            $row = $overview[$uid];
            $flags = array_map('strtolower', $row['flags']);
            $items[] = ['uid' => $uid, 'seen' => in_array('\\seen', $flags, true), 'flagged' => in_array('\\flagged', $flags, true), 'answered' => in_array('\\answered', $flags, true), 'size' => $row['size']] + $this->parser->summary($row['header']);
        }

        return new LengthAwarePaginator($items, count($uids), $perPage, $page, ['path' => $url, 'query' => array_filter(['folder' => $folder['path'], 'q' => $term])]);
    }

    /** A parsed message, or null when the UID is not in the folder. */
    public function message(array $folder, int $uid): ?array
    {
        // Parsed once per request, even when a page needs it twice.
        $key = 'mailbox.message.'.hash('sha256', $folder['path'].'|'.$uid);
        if (request()->attributes->has($key)) {
            return request()->attributes->get($key);
        }
        $overview = $this->client->overview($folder['path'], [$uid])[$uid] ?? null;
        if ($overview === null) {
            return null;
        }
        // The size is checked before downloading, so one huge email cannot
        // exhaust the server's memory each time it is opened.
        $limit = (int) config('mailbox.max_open_mb', 25);
        if ($overview['size'] > $limit * 1024 * 1024) {
            throw new MailboxUnavailable('This email is '.round($overview['size'] / 1048576).' MB, more than the '.$limit.' MB the dashboard opens. Open it in Hostinger webmail instead.');
        }
        $source = $this->client->source($folder['path'], $uid);
        if ($source === null) {
            return null;
        }
        $flags = array_map('strtolower', $overview['flags']);
        $message = $this->parser->message($source) + ['uid' => $uid, 'folder' => $folder, 'seen' => in_array('\\seen', $flags, true), 'size' => $overview['size']];
        request()->attributes->set($key, $message);

        return $message;
    }

    private function changed(): void
    {
        foreach (array_keys(request()->attributes->all()) as $key) {
            if (str_starts_with((string) $key, 'mailbox.')) {
                request()->attributes->remove($key);
            }
        }
        $this->forgetUnread();
    }

    public function markSeen(array $folder, int $uid, bool $seen): void
    {
        $this->client->setFlag($folder['path'], $uid, '\\Seen', $seen);
        $this->changed();
    }

    public function move(array $folder, int $uid, array $target): void
    {
        $this->client->move($folder['path'], $uid, $target['path']);
        $this->changed();
    }

    public function delete(array $folder, int $uid): void
    {
        $this->client->delete($folder['path'], $uid);
        $this->changed();
    }

    public function appendSent(string $source): bool
    {
        $sent = $this->folderFor('sent');
        if ($sent === null) {
            return false;
        }
        $this->client->append($sent['path'], $source, ['\\Seen']);

        return true;
    }

    /**
     * Unread messages in the inbox, cached briefly. A failure is cached for
     * longer, so a wrong password is not retried every minute from every
     * open dashboard tab (the mail server may lock the account).
     *
     * @return array{unread: ?int, error: ?string}
     */
    public function unread(): array
    {
        if (! $this->configured()) {
            return ['unread' => null, 'error' => MailboxUnavailable::notConfigured()->getMessage()];
        }
        $key = $this->cacheKey();
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $inbox = $this->client->status('INBOX');
            $result = ['unread' => $inbox['unseen'], 'error' => null];
            Cache::put($key, $result, (int) config('mailbox.unread_cache_seconds', 30));
        } catch (MailboxUnavailable $e) {
            $result = ['unread' => null, 'error' => $e->getMessage()];
            Cache::put($key, $result, (int) config('mailbox.failure_cache_seconds', 300));
        }

        return $result;
    }

    /** The cached unread count, without contacting the server. */
    public function cachedUnread(): ?int
    {
        $cached = Cache::get($this->cacheKey());

        return is_array($cached) ? ($cached['unread'] ?? null) : null;
    }

    public function rememberUnread(int $count): void
    {
        Cache::put($this->cacheKey(), ['unread' => $count, 'error' => null], (int) config('mailbox.unread_cache_seconds', 30));
    }

    public function forgetUnread(): void
    {
        Cache::forget($this->cacheKey());
    }

    private function cacheKey(): string
    {
        return 'mailbox:unread:'.hash('sha256', config('mailbox.imap.host').'|'.config('mailbox.imap.username'));
    }

    private function role(string $path, string $leaf, array $attributes): string
    {
        if (strtoupper($path) === 'INBOX') {
            return 'inbox';
        }
        foreach (['\\sent' => 'sent', '\\drafts' => 'drafts', '\\junk' => 'spam', '\\trash' => 'trash'] as $attribute => $role) {
            if (in_array($attribute, $attributes, true)) {
                return $role;
            }
        }

        return match (strtolower($leaf)) {
            'sent', 'sent items', 'sent messages', 'sent mail' => 'sent',
            'drafts', 'draft' => 'drafts',
            'spam', 'junk', 'junk e-mail', 'junk email', 'bulk mail' => 'spam',
            'trash', 'deleted', 'deleted items', 'deleted messages', 'bin' => 'trash',
            default => 'other',
        };
    }

    /** IMAP folder names are modified UTF-7. */
    private function decodeName(string $name): string
    {
        $decoded = @mb_convert_encoding($name, 'UTF-8', 'UTF7-IMAP');

        return $this->parser->utf8(is_string($decoded) && $decoded !== '' ? $decoded : $name);
    }
}
