<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/** Plain-text weekly list of newer releases of the site's packages, built by PackageUpdates. */
class WeeklyUpdatesMail extends Mailable
{
    /** @param  array{checked: int, updates: list<array{ecosystem: string, name: string, installed: string, latest: string, kind: string, dev: bool}>, failed: list<string>}  $result */
    public function __construct(public array $result) {}

    public function build(): self
    {
        $count = count($this->result['updates']);
        $state = $count === 0 ? 'everything is up to date' : "{$count} update(s) available";
        $groups = [
            'major' => 'BIGGER UPDATES (new major versions: may need changes to the site, so test before going live)',
            'minor' => 'NEW FEATURES (minor versions: usually safe)',
            'patch' => 'FIXES (patch versions: safe)',
        ];

        return $this->subject("Portfolio weekly software updates: {$state}")->text('mail.weekly-updates', [
            'groups' => collect($groups)->map(fn (string $title, string $kind): array => [
                'title' => $title,
                'updates' => array_values(array_filter($this->result['updates'], fn (array $update): bool => $update['kind'] === $kind)),
            ])->filter(fn (array $group): bool => $group['updates'] !== [])->all(),
            'updatesUrl' => route('admin.platform.updates'),
            'preferencesUrl' => route('admin.platform.notifications'),
        ]);
    }
}
