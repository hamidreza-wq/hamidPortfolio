<?php

namespace App\Console\Commands;

use App\Mail\DailyReportMail;
use App\Models\NotificationPreference;
use App\Services\DailyReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/** Emails each administrator who wants it a summary of the last 24 hours. Scheduled every morning. */
class SendDailyReport extends Command
{
    protected $signature = 'portfolio:daily-report {--preview : Print the report here instead of emailing it} {--html= : With --preview, also save the designed HTML email to this file}';

    protected $description = 'Email administrators a summary of the last 24 hours (health, vulnerabilities, errors, alerts, activity).';

    public function handle(DailyReport $builder): int
    {
        $report = $builder->build();

        if ($this->option('preview')) {
            $mail = (new DailyReportMail($report))->build();
            $this->line('Subject: '.$mail->subject);
            $this->output->write(view($mail->textView, $mail->buildViewData())->render(), false, OutputInterface::OUTPUT_RAW);
            if ($path = $this->option('html')) {
                file_put_contents($path, $mail->render());
                $this->info("HTML email saved to {$path}");
            }

            return self::SUCCESS;
        }

        $recipients = NotificationPreference::administrators()->filter(fn (array $row): bool => (bool) $row['preference']->daily_report);
        if ($recipients->isEmpty()) {
            $this->info('No administrator has the daily report switched on.');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($recipients as ['user' => $user]) {
            try {
                Mail::to($user->email)->send(new DailyReportMail($report));
            } catch (Throwable $exception) {
                $failed++;
                Log::error('Daily report email could not be sent.', ['user' => $user->id, 'exception' => $exception::class, 'message' => $exception->getMessage()]);
            }
        }
        $this->info('Daily report sent to '.($recipients->count() - $failed)." administrator(s); {$report['attention']} thing(s) to check.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
