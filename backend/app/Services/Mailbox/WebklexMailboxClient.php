<?php

namespace App\Services\Mailbox;

use Illuminate\Support\Facades\Log;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\Exceptions\AuthFailedException;
use Webklex\PHPIMAP\Exceptions\ConnectionFailedException;
use Webklex\PHPIMAP\Exceptions\ImapServerErrorException;
use Webklex\PHPIMAP\Exceptions\ResponseException;

/**
 * IMAP over webklex/php-imap's protocol layer (pure PHP, TLS sockets).
 *
 * Commands are built here rather than with the library's query builder,
 * because that builder wraps search values in quotes without escaping them.
 * Every string sent to the server goes through quote(), which drops control
 * characters (so no CR/LF can start a new command) and either escapes the
 * value as a quoted string or sends it as a counted literal.
 */
class WebklexMailboxClient implements MailboxClient
{
    private ?Client $client = null;

    private ?string $selected = null;

    public function __construct(private readonly array $config) {}

    public function __destruct()
    {
        try {
            $this->client?->disconnect();
        } catch (Throwable) {
            // Closing a dead connection is not worth reporting.
        }
    }

    public function folders(): array
    {
        return $this->run('folders', function (ImapProtocol $imap) {
            $folders = [];
            foreach ((array) $imap->folders('', '*')->validatedData() as $path => $info) {
                $folders[] = [
                    'path' => (string) $path,
                    'delimiter' => (string) ($info['delimiter'] ?? '.'),
                    'attributes' => array_values(array_map('strval', (array) ($info['flags'] ?? []))),
                ];
            }

            return $folders;
        });
    }

    public function status(string $folder): array
    {
        return $this->run('status', function (ImapProtocol $imap) use ($folder) {
            $status = $imap->folderStatus($folder, ['MESSAGES', 'UNSEEN'])->validatedData();

            return ['messages' => (int) ($status['messages'] ?? 0), 'unseen' => (int) ($status['unseen'] ?? 0)];
        });
    }

    public function search(string $folder, ?string $term = null): array
    {
        return $this->run('search', function (ImapProtocol $imap) use ($folder, $term) {
            $this->select($imap, $folder);
            $tokens = ['ALL'];
            if ($term !== null && $term !== '') {
                $value = $this->quote($term);
                $tokens = ['OR', 'OR', 'FROM', $value, 'SUBJECT', $value, 'BODY', $value];
                if (! mb_check_encoding($term, 'ASCII')) {
                    array_unshift($tokens, 'CHARSET', 'UTF-8');
                }
            }
            $uids = (array) $imap->search($tokens)->validatedData();

            return array_values(array_filter(array_map('intval', $uids), fn (int $uid) => $uid > 0));
        });
    }

    public function overview(string $folder, array $uids): array
    {
        if ($uids === []) {
            return [];
        }

        return $this->run('overview', function (ImapProtocol $imap) use ($folder, $uids) {
            $this->select($imap, $folder);
            // RFC822.HEADER is BODY.PEEK[HEADER]: reading it does not set \Seen.
            try {
                $rows = (array) $imap->fetch(['UID', 'FLAGS', 'RFC822.SIZE', 'RFC822.HEADER'], array_map('intval', $uids))->validatedData();
            } catch (ResponseException) {
                // None of the UIDs exist any more (moved or deleted elsewhere).
                return [];
            }
            $result = [];
            foreach ($rows as $uid => $row) {
                $result[(int) $uid] = [
                    'header' => (string) ($row['RFC822.HEADER'] ?? ''),
                    'flags' => array_values(array_map('strval', (array) ($row['FLAGS'] ?? []))),
                    'size' => (int) ($row['RFC822.SIZE'] ?? 0),
                ];
            }

            return $result;
        });
    }

    public function source(string $folder, int $uid): ?string
    {
        return $this->run('source', function (ImapProtocol $imap) use ($folder, $uid) {
            $this->select($imap, $folder);
            // BODY.PEEK[] leaves the message unread; the server answers as BODY[].
            $rows = $this->fetchOne($imap, ['UID', 'BODY.PEEK[]'], $uid);
            $row = $rows[$uid] ?? null;

            return is_array($row) && isset($row['BODY[]']) ? (string) $row['BODY[]'] : null;
        });
    }

    public function flags(string $folder, int $uid): array
    {
        return $this->run('flags', function (ImapProtocol $imap) use ($folder, $uid) {
            $this->select($imap, $folder);
            $rows = $this->fetchOne($imap, ['UID', 'FLAGS'], $uid);

            return array_values(array_map('strval', (array) ($rows[$uid]['FLAGS'] ?? [])));
        });
    }

    public function setFlag(string $folder, int $uid, string $flag, bool $on): void
    {
        abort_unless(in_array($flag, ['\\Seen', '\\Flagged', '\\Deleted'], true), 500);
        $this->run('flag', function (ImapProtocol $imap) use ($folder, $uid, $flag, $on) {
            $this->select($imap, $folder);
            $imap->store([$flag], $uid, null, $on ? '+' : '-')->validatedData();
        });
    }

    public function move(string $folder, int $uid, string $target): void
    {
        $this->run('move', function (ImapProtocol $imap) use ($folder, $uid, $target) {
            $this->select($imap, $folder);
            // UID MOVE (RFC 6851) only. The library's fallback for servers
            // without MOVE runs a plain EXPUNGE, which would also erase any
            // other message flagged \Deleted in the folder.
            $response = $imap->requestAndResponse('UID MOVE', [(string) $uid, $imap->escapeString($target)], true);
            if (! $response->successful()) {
                throw MailboxUnavailable::failed();
            }
        });
    }

    public function delete(string $folder, int $uid): void
    {
        $this->run('delete', function (ImapProtocol $imap) use ($folder, $uid) {
            $this->select($imap, $folder);
            $imap->store(['\\Deleted'], $uid, null, '+')->validatedData();
            // UID EXPUNGE (UIDPLUS) removes only this message. There is no
            // fallback to a plain EXPUNGE, which would erase every message
            // flagged \Deleted in the folder.
            $response = $imap->requestAndResponse('UID EXPUNGE', [(string) $uid], true);
            if (! $response->successful()) {
                $imap->store(['\\Deleted'], $uid, null, '-');
                throw MailboxUnavailable::failed();
            }
        });
    }

    public function append(string $folder, string $source, array $flags = []): void
    {
        $this->run('append', function (ImapProtocol $imap) use ($folder, $source, $flags) {
            $flags = array_values(array_intersect($flags, ['\\Seen', '\\Flagged']));
            // Sent as a literal: escapeString() switches to {n} for text with newlines.
            $imap->appendMessage($folder, $source, $flags === [] ? null : $flags)->validatedData();
        });
    }

    /** A UID FETCH for one message; a UID that no longer exists gives []. */
    private function fetchOne(ImapProtocol $imap, array $items, int $uid): array
    {
        try {
            return (array) $imap->fetch($items, [$uid])->validatedData();
        } catch (ResponseException) {
            // The server answers a FETCH for a missing UID with nothing at all.
            return [];
        }
    }

    /** IMAP quoted string with control characters removed, or a literal for non-ASCII text. */
    private function quote(string $value): string|array
    {
        $value = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
        if (! mb_check_encoding($value, 'ASCII')) {
            return ['{'.strlen($value).'}', $value];
        }

        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private function select(ImapProtocol $imap, string $folder): void
    {
        if ($this->selected !== $folder) {
            $imap->selectFolder($folder)->validatedData();
            $this->selected = $folder;
        }
    }

    private function connection(): ImapProtocol
    {
        if ($this->client === null) {
            $config = $this->config;
            if (blank($config['host'] ?? null) || blank($config['username'] ?? null) || blank($config['password'] ?? null)) {
                throw MailboxUnavailable::notConfigured();
            }
            $manager = new ClientManager([
                'options' => [
                    'uid_cache' => false,
                    'debug' => false,
                    'decoder' => ['options' => ['header' => 'mimeheader', 'message' => 'mimeheader', 'attachment' => 'mimeheader']],
                ],
                'accounts' => ['default' => []],
            ]);
            $client = $manager->make([
                'host' => $config['host'],
                'port' => (int) ($config['port'] ?? 993),
                'encryption' => $config['encryption'] ?? 'ssl',
                'validate_cert' => (bool) ($config['validate_cert'] ?? true),
                'username' => $config['username'],
                'password' => $config['password'],
                'protocol' => 'imap',
                'timeout' => (int) ($config['timeout'] ?? 15),
            ]);
            $client->connect();
            $this->client = $client;
        }

        return $this->client->getConnection();
    }

    /**
     * Runs one IMAP operation and turns any failure into a MailboxUnavailable
     * with a fixed, safe message. Only the operation and the exception class
     * are logged: never the server's reply, the credentials or message data.
     */
    private function run(string $operation, callable $callback): mixed
    {
        try {
            return $callback($this->connection());
        } catch (MailboxUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            $connecting = $this->client === null;
            // A wrong password arrives as "NO [AUTHENTICATIONFAILED]" while connecting.
            $login = $e instanceof AuthFailedException || $e->getPrevious() instanceof AuthFailedException
                || ($connecting && $e instanceof ImapServerErrorException);
            Log::warning('Mailbox IMAP request failed', ['operation' => $operation, 'error' => class_basename($e)]);
            if ($connecting || $e instanceof ConnectionFailedException) {
                $this->client = null;
                $this->selected = null;
                throw $login ? MailboxUnavailable::login() : MailboxUnavailable::connection();
            }
            throw $login ? MailboxUnavailable::login() : MailboxUnavailable::failed();
        }
    }
}
