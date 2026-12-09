<?php

namespace App\Services\Outreach;

use App\Models\EmailAccount;
use Throwable;

/**
 * Reading a mailbox, spoken by hand.
 *
 * No dependency and no `ext-imap`: what is needed here is four commands.
 * LOGIN, SELECT, UID SEARCH, UID FETCH, and a library would be a dependency
 * plus a deprecated extension for the sake of code that fits on two screens.
 * The connection test already speaks IMAP the same way, so this is the same
 * conversation continued rather than a second approach.
 *
 * PEEK on purpose: fetching with `BODY[]` sets `\Seen`, which would silently
 * mark the user's own mail as read in their own inbox. Nobody would forgive
 * that, and it is one word.
 */
class ImapClient
{
    private const TIMEOUT = 20;

    /** Never read the whole mailbox: a first run on a busy address would hang. */
    private const MAX_PER_FETCH = 50;

    /**
     * Everything above the last UID we read, oldest first.
     *
     * @return array<int, InboundMail>
     *
     * @throws ImapFailure
     */
    public function fetchSince(EmailAccount $account, ?int $lastUid): array
    {
        $socket = $this->connect($account);

        try {
            $this->authenticate($socket, $account);

            // `UID SEARCH UID n:*` always returns at least one UID. The last
            // one: even when nothing is above it, so the result is filtered
            // rather than trusted.
            $from = ($lastUid ?? 0) + 1;
            $found = $this->search($socket, 'a3', 'UID '.$from.':*');
            $fresh = array_values(array_filter($found, fn (int $uid): bool => $uid >= $from));

            sort($fresh);

            $mails = [];

            foreach (array_slice($fresh, 0, self::MAX_PER_FETCH) as $uid) {
                $mail = $this->fetchOne($socket, $uid);

                if ($mail !== null) {
                    $mails[] = $mail;
                }
            }

            return $mails;
        } catch (ImapFailure $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ImapFailure($e->getMessage());
        } finally {
            @fwrite($socket, "a9 LOGOUT\r\n");
            @fclose($socket);
        }
    }

    /**
     * One named mail, read again regardless of where `last_inbound_uid`
     * stands: the recovery path for a reply a `MailParser` bug mangled the
     * first time. `null` means the server no longer has it - deleted, or
     * past the mailbox's own retention - not that nothing was ever received.
     *
     * PEEK here too: a recovery read must not be the thing that finally marks
     * the user's own mail read in their own inbox.
     *
     * @throws ImapFailure
     */
    public function fetchByMessageId(EmailAccount $account, string $messageId): ?InboundMail
    {
        $socket = $this->connect($account);

        try {
            $this->authenticate($socket, $account);

            $uids = $this->search($socket, 'a3', 'HEADER "Message-ID" "<'.mb_trim($messageId, '<> ').'>"');

            if ($uids === []) {
                return null;
            }

            // The most recent copy, on the rare chance the server holds more
            // than one (a delivered-twice mail, a moved folder re-indexed).
            return $this->fetchOne($socket, (int) end($uids));
        } catch (ImapFailure $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ImapFailure($e->getMessage());
        } finally {
            @fwrite($socket, "a9 LOGOUT\r\n");
            @fclose($socket);
        }
    }

    /**
     * @param  resource  $socket
     *
     * @throws ImapFailure
     */
    private function authenticate($socket, EmailAccount $account): void
    {
        // Resolved here rather than injected: tests stand in their own
        // subclasses of this client with constructors of their own.
        $this->command($socket, 'a1', app(MailboxLogin::class)->imapCommand($account));
        $this->command($socket, 'a2', 'SELECT INBOX');
    }

    /**
     * @return resource
     *
     * @throws ImapFailure
     */
    protected function connect(EmailAccount $account)
    {
        $encrypted = $account->imap_encryption !== null && $account->imap_encryption !== '';
        $address = ($encrypted ? 'ssl://' : 'tcp://').$account->imap_host.':'.$account->imap_port;

        $socket = @stream_socket_client($address, $errno, $errstr, self::TIMEOUT);

        if ($socket === false) {
            throw new ImapFailure($errstr !== '' ? $errstr : 'Could not connect to '.$address);
        }

        stream_set_timeout($socket, self::TIMEOUT);

        $greeting = (string) fgets($socket, 2048);

        if (! str_starts_with($greeting, '* OK')) {
            @fclose($socket);

            throw new ImapFailure($greeting !== '' ? mb_trim($greeting) : 'Server closed the connection before greeting');
        }

        return $socket;
    }

    /**
     * @param  resource  $socket
     * @return array<int, int>
     */
    private function search($socket, string $tag, string $criteria): array
    {
        $reply = $this->command($socket, $tag, 'UID SEARCH '.$criteria);

        preg_match('/^\* SEARCH([0-9 ]*)/m', $reply, $matches);

        if (! isset($matches[1])) {
            return [];
        }

        return array_map('intval', array_filter(explode(' ', trim($matches[1])), fn (string $part): bool => $part !== ''));
    }

    /**
     * @param  resource  $socket
     */
    private function fetchOne($socket, int $uid): ?InboundMail
    {
        $raw = $this->command($socket, 'a4', 'UID FETCH '.$uid.' (BODY.PEEK[])');

        $headers = MailParser::headers($raw);
        $messageId = $headers['message-id'] ?? null;

        // Nothing to attribute a reply with, and nothing to deduplicate on:
        // a mail with no Message-ID cannot be answered or recorded safely.
        if ($messageId === null) {
            return null;
        }

        return new InboundMail(
            uid: $uid,
            messageId: mb_trim($messageId, '<> '),
            // `References` is the fallback because some clients drop
            // `In-Reply-To` on a reply-all or a forward-then-reply.
            inReplyTo: MailParser::firstReference($headers),
            referenceIds: MailParser::referenceIds($headers),
            from: MailParser::address($headers['from'] ?? ''),
            subject: $headers['subject'] ?? '(no subject)',
            body: MailParser::body($raw),
            rawSource: MailParser::stripFetchEnvelope($raw),
            isAutoReply: MailParser::looksAutomatic($headers),
            // A bounce is not an answer, and treating one as a reply would pause
            // a sequence because a mail server said an address does not exist.
            bounce: MailParser::deliveryStatus($raw),
        );
    }

    /**
     * One command, and everything up to its tagged answer.
     *
     * @param  resource  $socket
     *
     * @throws ImapFailure
     */
    private function command($socket, string $tag, string $command): string
    {
        fwrite($socket, $tag.' '.$command."\r\n");

        $reply = '';

        while (($line = fgets($socket, 8192)) !== false) {
            $reply .= $line;

            // `{n}` announces n raw bytes: the mail itself. Read them as one
            // block, or a body line that happens to start with our tag (an
            // HTML `<a4 ...` split by quoted-printable) passes for the answer.
            if (preg_match('/\{(\d+)\}\r\n$/', $line, $literal) === 1) {
                $bytes = (int) $literal[1];
                $chunk = (string) stream_get_contents($socket, $bytes);

                if (strlen($chunk) < $bytes) {
                    throw new ImapFailure('Connection dropped while reading a message');
                }

                $reply .= $chunk;

                continue;
            }

            // A refused XOAUTH2 answers with a challenge and waits for the
            // client: an empty line gets the tagged refusal back.
            if (str_starts_with($line, '+')) {
                fwrite($socket, "\r\n");

                continue;
            }

            if (str_starts_with($line, $tag.' ')) {
                if (! str_starts_with($line, $tag.' OK')) {
                    throw new ImapFailure(mb_trim($line));
                }

                break;
            }
        }

        return $reply;
    }
}
