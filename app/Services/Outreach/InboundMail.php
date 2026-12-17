<?php

namespace App\Services\Outreach;

/**
 * One mail read out of a mailbox, reduced to what answering it needs.
 *
 * Not an Eloquent model: most of what is fetched belongs to nobody we wrote to
 *. Newsletters, invoices, a colleague, and only the ones that attribute to a
 * lead ever become rows.
 */
class InboundMail
{
    /**
     * @param  list<string>  $referenceIds  Every candidate parent id (In-Reply-To + References), nearest first. Used for attribution.
     */
    public function __construct(
        public readonly int $uid,
        public readonly string $messageId,
        public readonly ?string $inReplyTo,
        public readonly array $referenceIds,
        public readonly string $from,
        public readonly string $subject,
        public readonly string $body,
        /** The untouched RFC 5322 message: the safety net a `MailParser` bug backfills from. */
        public readonly string $rawSource,
        public readonly bool $isAutoReply,
        /** Set when the mail is a delivery failure rather than an answer. */
        public readonly ?BounceReport $bounce = null,
    ) {}

    /**
     * The same mail, leaving the reading cursor somewhere else.
     */
    public function withUid(int $uid): self
    {
        return new self(...[...get_object_vars($this), 'uid' => $uid]);
    }

    /**
     * Read out of a raw message, IMAP's own wrapper included or not.
     */
    public static function fromSource(int $uid, string $raw): ?self
    {
        $headers = MailParser::headers($raw);
        $messageId = $headers['message-id'] ?? null;

        // Nothing to attribute a reply with, and nothing to deduplicate on:
        // a mail with no Message-ID cannot be answered or recorded safely.
        if ($messageId === null) {
            return null;
        }

        return new self(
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
}
