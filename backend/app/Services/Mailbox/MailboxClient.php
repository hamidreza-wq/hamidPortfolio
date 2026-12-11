<?php

namespace App\Services\Mailbox;

/**
 * The IMAP operations the Mailbox needs, kept small so tests can swap in a
 * fake. Folder names passed in have already been checked against folders()
 * and UIDs are positive integers; implementations must still quote every
 * value they send to the server.
 *
 * Every method throws MailboxUnavailable when the server cannot be reached
 * or refuses the login.
 */
interface MailboxClient
{
    /** @return list<array{path: string, delimiter: string, attributes: list<string>}> */
    public function folders(): array;

    /** @return array{messages: int, unseen: int} */
    public function status(string $folder): array;

    /**
     * UIDs in the folder, optionally only those whose From, Subject or body
     * contains $term.
     *
     * @return list<int>
     */
    public function search(string $folder, ?string $term = null): array;

    /**
     * Raw headers, flags and size for each UID, without marking anything read.
     *
     * @param  list<int>  $uids
     * @return array<int, array{header: string, flags: list<string>, size: int}>
     */
    public function overview(string $folder, array $uids): array;

    /** The full RFC 822 source, without marking it read. Null when the UID does not exist. */
    public function source(string $folder, int $uid): ?string;

    /** @return list<string> */
    public function flags(string $folder, int $uid): array;

    public function setFlag(string $folder, int $uid, string $flag, bool $on): void;

    public function move(string $folder, int $uid, string $target): void;

    /** Permanently removes the message. */
    public function delete(string $folder, int $uid): void;

    /** @param  list<string>  $flags */
    public function append(string $folder, string $source, array $flags = []): void;
}
