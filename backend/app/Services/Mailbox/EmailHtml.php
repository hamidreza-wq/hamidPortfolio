<?php

namespace App\Services\Mailbox;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Email HTML is written by strangers, so it is cleaned with an allowlist
 * before it is shown, and then shown only inside a sandboxed iframe (no
 * scripts, no same-origin access) under its own strict Content-Security-Policy
 * (see MailboxController::body). Two layers, so a gap in one is not enough.
 *
 * Kept: ordinary formatting elements, tables, images and inline styles.
 * Dropped: scripts, event handlers, iframes, objects, forms, <style> and
 * <link>, and any link that is not http, https or mailto.
 */
class EmailHtml
{
    public const MAX_INPUT = 3_000_000;

    public function sanitize(string $html): string
    {
        return $this->sanitizer()->sanitize($html);
    }

    /**
     * Replaces cid: references with data: URIs for inline images attached to
     * the message, so they show without any network request.
     *
     * @param  list<array{cid: string, type: string, content: string}>  $attachments
     */
    public function inlineImages(string $html, array $attachments): string
    {
        $map = [];
        $budget = 2_000_000; // Bytes of pictures inlined in total, before base64.
        foreach ($attachments as $attachment) {
            $size = strlen($attachment['content']);
            if ($attachment['cid'] !== '' && in_array($attachment['type'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true) && $size <= $budget) {
                $budget -= $size;
                $map['cid:'.strtolower($attachment['cid'])] = 'data:'.$attachment['type'].';base64,'.base64_encode($attachment['content']);
            }
        }
        if ($map === []) {
            return $html;
        }

        return (string) preg_replace_callback('/(["\'])(cid:[^"\']+)\1/i', fn ($m) => isset($map[strtolower($m[2])]) ? $m[1].$map[strtolower($m[2])].$m[1] : $m[0], $html);
    }

    /** Whether the cleaned HTML would load anything from another server. */
    public function hasRemoteContent(string $sanitized): bool
    {
        // The sanitizer encodes quotes inside attributes, so url(&#039;https://…) counts too.
        return (bool) preg_match('~(src\s*=\s*["\']?\s*(https?:)?//)|(url\(\s*(["\']|&quot;|&\#0?39;|&apos;)?\s*(https?:)?//)~i', $sanitized);
    }

    private function sanitizer(): HtmlSanitizer
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->dropElement('style')
            ->dropElement('title')
            ->allowElement('font', ['color', 'face', 'size'])
            ->allowElement('center')
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks(false)
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowRelativeMedias(false)
            ->allowAttribute('style', '*')
            ->allowAttribute('align', '*')
            ->allowAttribute('valign', '*')
            ->allowAttribute('bgcolor', '*')
            ->allowAttribute('width', '*')
            ->allowAttribute('height', '*')
            ->allowAttribute('border', '*')
            ->allowAttribute('cellpadding', 'table')
            ->allowAttribute('cellspacing', 'table')
            ->dropAttribute('id', '*')
            ->dropAttribute('name', '*')
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->forceAttribute('a', 'target', '_blank')
            ->withMaxInputLength(self::MAX_INPUT);

        return new HtmlSanitizer($config);
    }
}
