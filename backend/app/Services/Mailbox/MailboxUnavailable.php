<?php

namespace App\Services\Mailbox;

use RuntimeException;

/**
 * The mailbox could not be reached or refused the login. The message is safe
 * to show: it never contains the server's reply, credentials or a trace.
 */
class MailboxUnavailable extends RuntimeException
{
    public static function login(): self
    {
        return new self('The mail server refused the sign-in. Check the mailbox password in the server settings (MAILBOX_IMAP_PASSWORD or MAIL_PASSWORD).');
    }

    public static function connection(): self
    {
        return new self('The mail server could not be reached. Try again in a minute.');
    }

    public static function notConfigured(): self
    {
        return new self('The mailbox is not set up. Add the mailbox address and password to the server settings.');
    }

    public static function failed(): self
    {
        return new self('The mail server could not complete that request. Try again.');
    }
}
