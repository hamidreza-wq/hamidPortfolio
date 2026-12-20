<?php

namespace App\Console\Commands;

use App\Mail\WeeklyUpdatesMail;
use App\Models\NotificationPreference;
use App\Services\PackageUpdates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/** Emails each administrator who wants it the list of newer releases of the site's packages. Scheduled daily at 02:00 UK time. */
class SendWeeklyUpdates extends Command
{
    protected $signature = 'portfolio:weekly-updates {--preview : Print the email here instead of sending it} {--html= : With --preview, also save the designed HTML email to this file}';

    protected $description = 'Email administrators which of the site\'s packages have newer versions.';

    public function handle(PackageUpdates $updates): int
    {
        $recipients = NotificationPreference::administrators()->filter(fn (array $row): bool => (bool) $row['preference']->weekly_updates);
        if ($recipients->isEmpty() && ! $this->option('preview')) {
            $this->info('No administrator has the daily software updates email switched on.');

            return self::SUCCESS;
        }

        $result = $updates->check();
        if ($this->option('preview')) {
            $mail = (new WeeklyUpdatesMail($result))->build();
            $this->line('Subject: '.$mail->subject);
            $this->output->write(view($mail->textView, $mail->buildViewData())->render(), false, OutputInterface::OUTPUT_RAW);
            if ($path = $this->option('html')) {
                file_put_contents($path, $mail->render());
                $this->info("HTML email saved to {$path}");
            }

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($recipients as ['user' => $user]) {
            try {
                Mail::to($user->email)->send(new WeeklyUpdatesMail($result));
            } catch (Throwable $exception) {
                $failed++;
                Log::error('Daily software updates email could not be sent.', ['user' => $user->id, 'exception' => $exception::class, 'message' => $exception->getMessage()]);
            }
        }
        $this->info('Daily software updates sent to '.($recipients->count() - $failed).' administrator(s); '.count($result['updates']).' update(s) listed.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
