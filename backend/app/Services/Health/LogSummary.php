<?php

namespace App\Services\Health;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Summarises the warnings and errors that Laravel wrote to storage/logs (laravel.log or the daily laravel-YYYY-MM-DD.log files) in a time window.
 * Only the end of the file is read (it grows to many megabytes), and repeats of one message are grouped.
 */
class LogSummary
{
    /** Log levels worth telling an administrator about, most severe first. */
    public const LEVELS = ['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING'];

    /** How much of the end of the log file is read at most. */
    public const MAX_BYTES = 8 * 1024 * 1024;

    public function __construct(private readonly ?string $path = null) {}

    /**
     * @return array{entries: list<array{level: string, message: string, count: int, first: string, last: string}>, total: int, truncated: bool, missing: bool}
     */
    public function since(DateTimeInterface $since): array
    {
        // The live server writes one file per day (laravel-YYYY-MM-DD.log); others write laravel.log.
        $files = $this->path !== null ? [$this->path] : (glob(storage_path('logs/laravel*.log')) ?: []);
        $files = array_values(array_filter($files, fn (string $file): bool => is_file($file) && is_readable($file)
            && ($this->path !== null || (int) filemtime($file) >= $since->getTimestamp())));
        if ($files === []) {
            $exists = $this->path !== null ? is_file($this->path) : (glob(storage_path('logs/laravel*.log')) ?: []) !== [];

            return ['entries' => [], 'total' => 0, 'truncated' => false, 'missing' => ! $exists];
        }
        usort($files, fn (string $a, string $b): int => filemtime($a) <=> filemtime($b));

        $cutoff = CarbonImmutable::instance($since)->format('Y-m-d H:i:s');
        $groups = [];
        $total = 0;
        $truncated = false;
        foreach ($files as $file) {
            $truncated = $this->scan($file, $cutoff, $groups, $total) || $truncated;
        }

        $entries = array_values($groups);
        usort($entries, fn (array $a, array $b): int => [array_search($a['level'], self::LEVELS, true), -$a['count']] <=> [array_search($b['level'], self::LEVELS, true), -$b['count']]);

        return ['entries' => $entries, 'total' => $total, 'truncated' => $truncated, 'missing' => false];
    }

    /** Adds one file's matching lines to $groups; true when its window did not fit in what was read. */
    private function scan(string $path, string $cutoff, array &$groups, int &$total): bool
    {
        $size = (int) filesize($path);
        $start = max(0, $size - self::MAX_BYTES);
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        fseek($handle, $start);
        if ($start > 0) {
            fgets($handle); // Skip the partial first line.
        }
        $sawOlder = $start === 0;
        $pattern = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] [\w-]+\.('.implode('|', self::LEVELS).'): (.*)$/';

        while (($line = fgets($handle)) !== false) {
            if ($line === '' || $line[0] !== '[') {
                continue; // Stack-trace and context lines.
            }
            if (preg_match($pattern, rtrim($line, "\r\n"), $match) !== 1) {
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]/', $line, $time) === 1 && $time[1] < $cutoff) {
                    $sawOlder = true;
                }

                continue;
            }
            [, $time, $level, $text] = $match;
            if ($time < $cutoff) {
                $sawOlder = true;

                continue;
            }
            $message = self::clean($text);
            $key = $level.'|'.$message;
            $groups[$key] ??= ['level' => $level, 'message' => $message, 'count' => 0, 'first' => $time, 'last' => $time];
            $groups[$key]['count']++;
            $groups[$key]['last'] = $time;
            $total++;
        }
        fclose($handle);

        // If the whole window did not fit in what was read, say so rather than under-report.
        return ! $sawOlder;
    }

    /** One readable line: no JSON context, no server paths, no long hashes, at most 200 characters. */
    public static function clean(string $text): string
    {
        $text = preg_replace('/ \{".*$/s', '', $text) ?? $text;
        $text = preg_replace('#/home/[^\s\'"\)\]]+/#', '', $text) ?? $text;
        $text = preg_replace('/\b[0-9a-f]{24,}\b/', '…', $text) ?? $text;
        // Session ids, tokens and record numbers differ on every line of one problem, so hide them
        // and the repeats group together (a database blip otherwise lists each visitor's session).
        $text = preg_replace('/\b(?=[A-Za-z0-9]*\d)(?=[A-Za-z0-9]*[A-Za-z])[A-Za-z0-9]{16,}\b/', '…', $text) ?? $text;
        $text = preg_replace('/(=\s*)\d+\b/', '$1…', $text) ?? $text;
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);

        return mb_strlen($text) > 200 ? mb_substr($text, 0, 199).'…' : $text;
    }
}
