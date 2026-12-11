<?php

namespace App\Services\Mailbox;

use Carbon\CarbonImmutable;
use Throwable;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

/**
 * Turns raw RFC 822 text into plain PHP arrays. Headers are decoded here
 * (encoded words, folding, bad charsets) and every string is valid UTF-8.
 * Bodies and attachments come from webklex/php-imap's MIME parser.
 */
class MessageParser
{
    /** @return array<string, string> lower-case header name => first value, decoded */
    public function headers(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $block = strstr($raw, "\n\n", true);
        $block = $block === false ? $raw : $block;
        // Unfold continuation lines.
        $block = (string) preg_replace("/\n[ \t]+/", ' ', $block);
        $headers = [];
        foreach (explode("\n", $block) as $line) {
            if (! preg_match('/^([A-Za-z0-9-]+):\s*(.*)$/', $line, $match)) {
                continue;
            }
            $name = strtolower($match[1]);
            if (! isset($headers[$name])) {
                // Headers come from strangers: bound their length before parsing.
                $headers[$name] = mb_substr($this->decode(substr($match[2], 0, 8192)), 0, 4096);
            }
        }

        return $headers;
    }

    /** Summary used by the message list. */
    public function summary(string $rawHeader): array
    {
        $h = $this->headers($rawHeader);

        return [
            'subject' => $h['subject'] ?? '',
            'from' => $this->addresses($h['from'] ?? '')[0] ?? ['name' => '', 'email' => ''],
            'to' => $this->addresses($h['to'] ?? ''),
            'date' => $this->date($h['date'] ?? null),
            'has_attachments' => (bool) preg_match('~^multipart/(mixed|related)~i', $h['content-type'] ?? ''),
        ];
    }

    /** Everything the message page needs, plus attachment bodies keyed by index. */
    public function message(string $raw): array
    {
        $h = $this->headers($raw);
        $message = [
            'subject' => $h['subject'] ?? '',
            'from' => $this->addresses($h['from'] ?? ''),
            'to' => $this->addresses($h['to'] ?? ''),
            'cc' => $this->addresses($h['cc'] ?? ''),
            'reply_to' => $this->addresses($h['reply-to'] ?? ''),
            'date' => $this->date($h['date'] ?? null),
            'message_id' => $this->messageIds($h['message-id'] ?? '')[0] ?? null,
            'references' => $this->messageIds($h['references'] ?? ''),
            'in_reply_to' => $this->messageIds($h['in-reply-to'] ?? ''),
            'text' => '',
            'html' => '',
            'attachments' => [],
        ];

        try {
            $parsed = Message::fromString($raw, self::config());
            $message['text'] = $this->utf8((string) $parsed->getTextBody());
            $message['html'] = $this->utf8($parsed->hasHTMLBody() ? (string) $parsed->getHTMLBody() : '');
            $index = 0;
            foreach ($parsed->getAttachments() as $attachment) {
                $content = (string) $attachment->getContent();
                $type = strtolower(trim(explode(';', (string) ($attachment->getContentType() ?: 'application/octet-stream'))[0]));
                $message['attachments'][$index] = [
                    'index' => $index,
                    'name' => $this->utf8((string) ($attachment->getName() ?: 'attachment')),
                    'type' => preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~', $type) ? $type : 'application/octet-stream',
                    'size' => strlen($content),
                    'cid' => trim((string) $attachment->getId(), '<> '),
                    'inline' => strtolower((string) $attachment->getDisposition()) === 'inline',
                    'content' => $content,
                ];
                $index++;
            }
        } catch (Throwable) {
            // A message the parser cannot read is shown as its raw text.
            $body = strstr(str_replace("\r\n", "\n", $raw), "\n\n");
            $message['text'] = $this->utf8($body === false ? '' : ltrim($body));
        }

        return $message;
    }

    /** @return list<array{name: string, email: string}> */
    public function addresses(string $value): array
    {
        $result = [];
        // Split on commas that are outside quotes and angle brackets.
        $value = mb_substr($value, 0, 4096);
        // Walk the text once, splitting on commas outside quotes and <...>.
        $parts = [];
        $current = '';
        $quoted = false;
        $angle = false;
        $escaped = false;
        foreach (mb_str_split($value) as $char) {
            if ($escaped) {
                $escaped = false;
            } elseif ($char === '\\' && $quoted) {
                // \" inside a quoted name is a literal quote, not the end.
                $escaped = true;
            } elseif ($char === '"' && ! $angle) {
                $quoted = ! $quoted;
            } elseif ($char === '<' && ! $quoted) {
                $angle = true;
            } elseif ($char === '>' && ! $quoted) {
                $angle = false;
            } elseif ($char === ',' && ! $quoted && ! $angle) {
                $parts[] = $current;
                $current = '';

                continue;
            }
            $current .= $char;
        }
        $parts[] = $current;
        foreach (array_slice($parts, 0, 100) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^(.*)<([^<>]+)>\s*$/s', $part, $match)) {
                $name = trim($match[1], " \t\"'");
                $email = trim($match[2]);
            } else {
                $name = '';
                $email = trim($part, " \t\"'<>");
            }
            $result[] = ['name' => $this->utf8($name), 'email' => $this->utf8($email)];
        }

        return $result;
    }

    /** @return list<string> message ids without angle brackets */
    public function messageIds(string $value): array
    {
        preg_match_all('/<([^<>\s]+@[^<>\s]+)>/', mb_substr($value, 0, 4096), $matches);
        // Only ids shaped like an address: Symfony refuses anything else in
        // In-Reply-To / References, which would make the reply unsendable.
        $ids = array_filter($matches[1], fn ($id) => filter_var($id, FILTER_VALIDATE_EMAIL) !== false);

        return array_values(array_unique($ids));
    }

    private function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            // Drop trailing comments such as "(UTC)".
            return CarbonImmutable::parse(trim((string) preg_replace('/\([^)]*\)\s*$/', '', $value)));
        } catch (Throwable) {
            return null;
        }
    }

    private function decode(string $value): string
    {
        if (str_contains($value, '=?')) {
            $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if ($decoded === false) {
                $decoded = mb_decode_mimeheader($value);
            }
            $value = $decoded;
        }

        return $this->utf8($value);
    }

    /** Valid UTF-8 without control characters other than tab and newline. */
    public function utf8(string $value): string
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', mb_scrub($value, 'UTF-8'));
    }

    private static function config()
    {
        static $config = null;

        return $config ??= (new ClientManager([
            'options' => ['decoder' => ['options' => ['header' => 'mimeheader', 'message' => 'mimeheader', 'attachment' => 'mimeheader']]],
            'accounts' => ['default' => []],
        ]))->getConfig();
    }
}
