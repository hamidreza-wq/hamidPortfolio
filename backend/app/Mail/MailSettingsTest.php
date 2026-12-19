<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/** Sent from Email settings to check that the site can send email. */
class MailSettingsTest extends Mailable
{
    public function build(): self
    {
        return $this->subject('Portfolio studio: test email')->text('mail.mail-settings-test');
    }
}
