<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Str;

/** Daily list (branded HTML with a plain-text copy) of newer releases of the site's packages, built by PackageUpdates. */
class WeeklyUpdatesMail extends Mailable
{
    /** @param  array{checked: int, updates: list<array{ecosystem: string, name: string, installed: string, latest: string, kind: string, dev: bool}>, failed: list<string>}  $result */
    public function __construct(public array $result) {}

    public function build(): self
    {
        $count = count($this->result['updates']);
        $state = $count === 0 ? 'everything is up to date' : $count.' '.Str::plural('update', $count).' available';
        $groups = [
            'major' => ['BIGGER UPDATES (new major versions: may need changes to the site, so test before going live)', 'New major versions: may need changes to the site, so test before going live.'],
            'minor' => ['NEW FEATURES (minor versions: usually safe)', 'New features: usually safe.'],
            'patch' => ['FIXES (patch versions: safe)', 'Fixes: safe to apply.'],
        ];

        return $this->subject("Portfolio daily software updates: {$state}")->view('mail.weekly-updates')->text('mail.text.weekly-updates')->with([
            'groups' => collect($groups)->map(fn (array $labels, string $kind): array => [
                'title' => $labels[0],
                'note' => $labels[1],
                'updates' => array_values(array_filter($this->result['updates'], fn (array $update): bool => $update['kind'] === $kind)),
            ])->filter(fn (array $group): bool => $group['updates'] !== [])->all(),
            'updatesUrl' => route('admin.platform.updates'),
            'preferencesUrl' => route('admin.platform.notifications'),
        ]);
    }
}
