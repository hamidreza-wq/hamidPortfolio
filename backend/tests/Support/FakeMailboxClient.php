<?php

namespace Tests\Support;

use App\Services\Mailbox\MailboxClient;
use App\Services\Mailbox\MailboxUnavailable;

/** An in-memory IMAP server for Mailbox tests. */
class FakeMailboxClient implements MailboxClient
{
    /** @var array<string, array<int, array{source: string, flags: list<string>}>> */
    public array $folders = [
        'INBOX' => [],
        'INBOX.Sent' => [],
        'INBOX.Junk' => [],
        'INBOX.Trash' => [],
    ];

    public array $attributes = ['INBOX.Sent' => ['\\Sent'], 'INBOX.Junk' => ['\\Junk'], 'INBOX.Trash' => ['\\Trash']];

    public ?MailboxUnavailable $failure = null;

    public int $statusCalls = 0;

    /** @var list<array{folder: string, term: ?string}> */
    public array $searches = [];

    public function add(string $folder, string $source, array $flags = []): int
    {
        $uid = ($this->folders[$folder] ? max(array_keys($this->folders[$folder])) : 0) + 1;
        $this->folders[$folder][$uid] = ['source' => $source, 'flags' => $flags];

        return $uid;
    }

    public function folders(): array
    {
        $this->fail();

        return array_map(fn ($path) => ['path' => $path, 'delimiter' => '.', 'attributes' => $this->attributes[$path] ?? []], array_keys($this->folders));
    }

    public function status(string $folder): array
    {
        $this->fail();
        $this->statusCalls++;
        $unseen = count(array_filter($this->folders[$folder], fn ($m) => ! in_array('\\Seen', $m['flags'], true)));

        return ['messages' => count($this->folders[$folder]), 'unseen' => $unseen];
    }

    public function search(string $folder, ?string $term = null): array
    {
        $this->fail();
        $this->searches[] = ['folder' => $folder, 'term' => $term];
        $uids = [];
        foreach ($this->folders[$folder] as $uid => $message) {
            if ($term === null || stripos($message['source'], $term) !== false) {
                $uids[] = $uid;
            }
        }

        return $uids;
    }

    public function overview(string $folder, array $uids): array
    {
        $this->fail();
        $result = [];
        foreach ($uids as $uid) {
            if (isset($this->folders[$folder][$uid])) {
                $source = $this->folders[$folder][$uid]['source'];
                $result[$uid] = ['header' => explode("\r\n\r\n", $source, 2)[0]."\r\n\r\n", 'flags' => $this->folders[$folder][$uid]['flags'], 'size' => strlen($source)];
            }
        }

        return $result;
    }

    public function source(string $folder, int $uid): ?string
    {
        $this->fail();

        return $this->folders[$folder][$uid]['source'] ?? null;
    }

    public function flags(string $folder, int $uid): array
    {
        $this->fail();

        return $this->folders[$folder][$uid]['flags'] ?? [];
    }

    public function setFlag(string $folder, int $uid, string $flag, bool $on): void
    {
        $this->fail();
        $flags = array_values(array_diff($this->folders[$folder][$uid]['flags'], [$flag]));
        $this->folders[$folder][$uid]['flags'] = $on ? [...$flags, $flag] : $flags;
    }

    public function move(string $folder, int $uid, string $target): void
    {
        $this->fail();
        $message = $this->folders[$folder][$uid];
        unset($this->folders[$folder][$uid]);
        $this->add($target, $message['source'], $message['flags']);
    }

    public function delete(string $folder, int $uid): void
    {
        $this->fail();
        unset($this->folders[$folder][$uid]);
    }

    public function append(string $folder, string $source, array $flags = []): void
    {
        $this->fail();
        $this->add($folder, $source, $flags);
    }

    private function fail(): void
    {
        if ($this->failure) {
            throw $this->failure;
        }
    }
}
