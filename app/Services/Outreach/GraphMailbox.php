<?php

namespace App\Services\Outreach;

use App\Models\EmailAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Sending from and reading a mailbox connected with Microsoft, over Graph.
 *
 * Whole MIME messages both ways, so the rest of the app sees no difference:
 * what leaves is the same plain text mail `Sender` builds for SMTP, and what
 * comes in goes through the same `MailParser` as an IMAP mail. Reading never
 * marks anything as read.
 */
class GraphMailbox
{
    private const BASE = 'https://graph.microsoft.com/v1.0/me';

    private const TIMEOUT = 20;

    /** Never read the whole mailbox at once, same as `ImapClient`. */
    private const MAX_PER_FETCH = 50;

    /** The most Graph lists in one call, for the rare second holding more than a page. */
    private const MAX_PER_SECOND = 1000;

    /**
     * A mail is only read once it is this old. The cursor is a second, and a
     * second must be over, with every mail of it filed, before moving past it.
     */
    private const SETTLE_SECONDS = 60;

    public function __construct(private MicrosoftMail $microsoft) {}

    /**
     * The Message-ID the mail really left with, bare.
     *
     * Created as a draft and then sent, rather than `sendMail` in one call:
     * the draft says which Message-ID it carries, and Microsoft does not
     * promise to keep ours. A reply is attributed on that id alone.
     */
    public function send(EmailAccount $account, Email $mail): string
    {
        $graph = $this->graph($account);

        $draft = $this->checked($graph->withBody(base64_encode($mail->toString()), 'text/plain')->post(self::BASE.'/messages'));
        $url = self::BASE.'/messages/'.rawurlencode((string) $draft->json('id'));

        // `send()` and not `post()`, which would add a JSON body Graph does not want.
        $sent = $this->graph($account)->send('POST', $url.'/send');

        if (! $sent->successful()) {
            // Not left behind in the user's drafts.
            rescue(fn () => $this->graph($account)->delete($url), report: false);
        }

        $this->checked($sent);

        return mb_trim((string) $draft->json('internetMessageId'), '<> ');
    }

    /**
     * Everything received after the cursor, oldest first. The cursor is the
     * second the last mail was received, as a Unix timestamp: Graph has no
     * ever-growing number like an IMAP UID.
     *
     * Without one, from the day the mailbox was connected: nothing older can
     * answer a mail we sent.
     *
     * @return array<int, InboundMail>
     *
     * @throws ImapFailure
     */
    public function fetchSince(EmailAccount $account, ?int $cursor): array
    {
        try {
            $from = $cursor === null ? ($account->created_at ?? now()) : Carbon::createFromTimestamp($cursor + 1);

            $found = $this->received($account, $from, now()->subSeconds(self::SETTLE_SECONDS), self::MAX_PER_FETCH);

            // A full page may stop in the middle of a second, and the cursor
            // would skip the rest of it. That second waits for the next read,
            // or is read whole when it fills the page on its own.
            if ($found->count() >= self::MAX_PER_FETCH) {
                $last = $found->last()['second'];

                $found = $found->first()['second'] === $last
                    ? $this->received($account, Carbon::createFromTimestamp($last), Carbon::createFromTimestamp($last + 1), self::MAX_PER_SECOND)
                    : $found->where('second', '!=', $last);
            }

            $mails = $found
                ->map(fn (array $message): ?InboundMail => $this->read($account, $message['id'], $message['second']))
                ->filter()
                ->values();

            // The caller saves the cursor after each mail. Only the last one of
            // a second may move it past that second: were the worker to stop
            // before, the others are read again rather than lost.
            return $mails
                ->map(fn (InboundMail $mail, int $index): InboundMail => $mails->get($index + 1)?->uid === $mail->uid
                    ? $mail->withUid($mail->uid - 1)
                    : $mail)
                ->all();
        } catch (Throwable $e) {
            throw new ImapFailure($e->getMessage());
        }
    }

    /**
     * What the inbox received in a span of time, oldest first.
     *
     * @return Collection<int, array{id: string, second: int}>
     */
    private function received(EmailAccount $account, \DateTimeInterface $from, \DateTimeInterface $until, int $limit): Collection
    {
        return $this->checked($this->graph($account)->get(self::BASE.'/mailFolders/inbox/messages', [
            '$filter' => 'receivedDateTime ge '.$this->date($from).' and receivedDateTime lt '.$this->date($until),
            '$orderby' => 'receivedDateTime asc',
            '$select' => 'id,receivedDateTime',
            '$top' => $limit,
        ]))->collect('value')->map(fn (array $message): array => [
            'id' => (string) $message['id'],
            'second' => Carbon::parse($message['receivedDateTime'])->getTimestamp(),
        ])->values();
    }

    /**
     * One named mail, wherever it was filed since. Null when it is gone.
     *
     * @throws ImapFailure
     */
    public function fetchByMessageId(EmailAccount $account, string $messageId): ?InboundMail
    {
        try {
            $id = $this->checked($this->graph($account)->get(self::BASE.'/messages', [
                '$filter' => "internetMessageId eq '<".str_replace("'", "''", mb_trim($messageId, '<> ')).">'",
                '$select' => 'id',
                '$top' => 1,
            ]))->json('value.0.id');

            return is_string($id) ? $this->read($account, $id, 0) : null;
        } catch (Throwable $e) {
            throw new ImapFailure($e->getMessage());
        }
    }

    private function read(EmailAccount $account, string $id, int $second): ?InboundMail
    {
        $source = $this->graph($account)->get(self::BASE.'/messages/'.rawurlencode($id).'/$value');

        // Deleted or moved between the list and here.
        if ($source->notFound()) {
            return null;
        }

        return InboundMail::fromSource($second, $this->checked($source)->body());
    }

    private function graph(EmailAccount $account): PendingRequest
    {
        return Http::withToken($this->microsoft->accessToken($account))->timeout(self::TIMEOUT);
    }

    private function date(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * The messages are worded for `SendFailure`, like the token ones. Only
     * Microsoft's error code is quoted, never its prose: a number in it would
     * be read as an SMTP reply code and suppress an innocent address.
     */
    private function checked(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $code = (string) ($response->json('error.code') ?? 'no code');

        throw new RuntimeException(match (true) {
            $code === 'ErrorSendAsDenied' => 'Microsoft will not send as this From address: sender not authorized. Use the address of the connected account, or one it may send as.',
            $code === 'ErrorInvalidRecipients' => 'Microsoft: recipient rejected, the address is not valid.',
            in_array($response->status(), [401, 403], true), $code === 'MailboxNotEnabledForRESTAPI' => "Microsoft authentication was refused for this mailbox ({$code}). Connect it with Microsoft again.",
            default => "Microsoft could not take the request (HTTP {$response->status()}, {$code}). It will be retried.",
        });
    }
}
