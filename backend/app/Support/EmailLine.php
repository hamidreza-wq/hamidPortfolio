<?php

namespace App\Support;

/**
 * Splits one line of a report email ("19 Dec 15:55 · Website updated…", "ERROR ×34 (last …): …",
 * "WARNING · Application · …") into a time, a severity badge and the text, so the HTML email can
 * show them in their own columns and colours. The plain-text email keeps the line as it is.
 */
class EmailLine
{
    /** Badge colours: [text, background], from the site's palette, readable on white. */
    public const TONES = [
        'danger' => ['#b4232a', '#fdecee'],
        'warning' => ['#8a5300', '#fff3dc'],
        'success' => ['#13774c', '#e3f5ec'],
        'info' => ['#5b3fd0', '#efeaff'],
    ];

    /** @return array{time: ?string, badge: ?string, tone: ?string, text: string} */
    public static function parse(string $line): array
    {
        $time = null;
        if (preg_match('/^(\d{1,2} [A-Z][a-z]{2} \d{2}:\d{2}) · (.+)$/su', $line, $match)) {
            [$time, $line] = [$match[1], $match[2]];
        }

        $badge = $tone = null;
        if (preg_match('/^(EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE)(?: (×\d+))?(?: · |: | (?=\())(.+)$/su', $line, $match)) {
            $badge = ucfirst(strtolower($match[1])).($match[2] !== '' ? ' '.$match[2] : '');
            $tone = in_array($match[1], ['WARNING', 'NOTICE'], true) ? 'warning' : 'danger';
            $line = $match[3];
            if ($time === null && preg_match('/^\(last ([^)]+)\): (.+)$/su', $line, $last)) {
                [$time, $line] = ['Last '.$last[1], $last[2]];
            }
        } elseif (! preg_match('/^No\b/', $line) && preg_match('/\b(failed|could not)\b/i', $line)) {
            $tone = 'danger';
        }

        return ['time' => $time, 'badge' => $badge, 'tone' => $tone, 'text' => $line];
    }
}
