<?php

namespace App\Services\Mailbox;

use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * Sends one message through the Laravel mailer, then saves the exact bytes
 * that were sent into the mailbox's Sent folder over IMAP, so the message
 * also shows in webmail. Addresses arrive already validated (see
 * MailboxController::recipients) and Symfony Mime encodes every header, so
 * nothing a user types can add a header line.
 */
class MailboxSender
{
    public function __construct(private readonly Mailbox $mailbox) {}

    /**
     * @param  array{to: list<array{name: string, email: string}>, cc: list<array{name: string, email: string}>, bcc: list<array{name: string, email: string}>, subject: string, body: string, in_reply_to: ?string, references: list<string>}  $mail
     * @param  list<UploadedFile>  $uploads
     * @param  list<array{name: string, type: string, content: string}>  $forwarded
     * @return array{saved_to_sent: bool}
     */
    public function send(array $mail, array $uploads = [], array $forwarded = []): array
    {
        $from = new Address($this->mailbox->address(), $this->clean((string) config('mailbox.name')));
        $addresses = fn (array $list) => array_map(fn ($a) => new Address($a['email'], $this->clean($a['name'])), $list);

        try {
            $sent = Mail::mailer((string) config('mailbox.mailer', 'smtp'))->raw($mail['body'], function (Message $message) use ($mail, $uploads, $forwarded, $from, $addresses) {
                $message->from($from->getAddress(), $from->getName());
                $symfony = $message->getSymfonyMessage();
                $symfony->to(...$addresses($mail['to']));
                if ($mail['cc'] !== []) {
                    $symfony->cc(...$addresses($mail['cc']));
                }
                if ($mail['bcc'] !== []) {
                    $symfony->bcc(...$addresses($mail['bcc']));
                }
                $message->subject($this->clean($mail['subject']));
                $headers = $symfony->getHeaders();
                if ($mail['in_reply_to']) {
                    $headers->addIdHeader('In-Reply-To', $mail['in_reply_to']);
                }
                if ($mail['references'] !== []) {
                    $headers->addIdHeader('References', $mail['references']);
                }
                foreach ($uploads as $file) {
                    $message->attach($file->getRealPath(), ['as' => $this->fileName($file->getClientOriginalName()), 'mime' => $file->getMimeType() ?: 'application/octet-stream']);
                }
                foreach ($forwarded as $attachment) {
                    $message->attachData($attachment['content'], $this->fileName($attachment['name']), ['mime' => $attachment['type']]);
                }
            });
        } catch (Throwable $e) {
            // The class only: transport errors can echo addresses and server replies.
            Log::warning('Mailbox send failed', ['error' => class_basename($e)]);
            throw new MailboxUnavailable('The message could not be sent. The mail server did not accept it; nothing was sent. Try again in a minute.');
        }

        $saved = false;
        if ($sent !== null) {
            try {
                $saved = $this->mailbox->appendSent($sent->toString());
            } catch (MailboxUnavailable) {
                $saved = false;
            }
        }

        return ['saved_to_sent' => $saved];
    }

    /** A display name or subject on one line. */
    private function clean(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));
    }

    /** A safe attachment file name: no paths, no control characters. */
    public function fileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $this->clean($name)));
        $name = trim((string) preg_replace('/[<>:"|?*]+/', '_', $name), ' .');

        return mb_substr($name !== '' ? $name : 'attachment', 0, 150);
    }
}
