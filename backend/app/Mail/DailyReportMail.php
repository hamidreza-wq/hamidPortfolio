<?php

namespace App\Mail;

use App\Services\DailyReport;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;

/** Plain-text daily summary for administrators, built by DailyReport. */
class DailyReportMail extends Mailable
{
    /** @param  array{since: CarbonImmutable, until: CarbonImmutable, attention: int, sections: list<array{title: string, attention: int, lines: list<string>, link: ?string}>}  $report */
    public function __construct(public array $report) {}

    public function build(): self
    {
        $date = $this->report['until']->setTimezone(DailyReport::TIMEZONE)->format('j M Y');
        $state = $this->report['attention'] > 0 ? "{$this->report['attention']} thing(s) to check" : 'all clear';

        return $this->subject("Portfolio daily report {$date}: {$state}")->text('mail.daily-report', [
            'from' => DailyReport::time($this->report['since']),
            'to' => DailyReport::time($this->report['until']),
            'preferencesUrl' => route('admin.platform.notifications'),
        ]);
    }
}
