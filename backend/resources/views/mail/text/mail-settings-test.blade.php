This is a test email from the {!! config('app.name') !!} dashboard.

If you can read this, the site can send email with the settings on Email settings.
Sent {!! now()->timezone('Europe/London')->format('j M Y, H:i') !!} UK time through {!! config('mail.mailers.smtp.host') !!}.
