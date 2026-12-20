<?php

namespace App\Mail;

use App\Services\DailyReport;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Str;

/** Daily summary for administrators (branded HTML with a plain-text copy) for administrators, built by DailyReport. */
class DailyReportMail extends Mailable
{
    /** @param  array{since: CarbonImmutable, until: CarbonImmutable, attention: int, sections: list<array{title: string, attention: int, lines: list<string>, link: ?string}>}  $report */
    public function __construct(public array $report) {}

    public function build(): self
    {
        $date = $this->report['until']->setTimezone(DailyReport::TIMEZONE)->format('j M Y');
        $state = $this->report['attention'] > 0 ? $this->report['attention'].' '.Str::plural('thing', $this->report['attention']).' to check' : 'all clear';

        return $this->subject("Portfolio daily report {$date}: {$state}")->view('mail.daily-report')->text('mail.text.daily-report')->with([
            'from' => DailyReport::time($this->report['since']),
            'to' => DailyReport::time($this->report['until']),
            'preferencesUrl' => route('admin.platform.notifications'),
        ]);
    }
}
