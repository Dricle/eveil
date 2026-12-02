<?php

use App\Actions\FetchReplies;
use App\Actions\RemindAwaitingReplies;
use App\Actions\SetOutreachStatus;
use App\Ai\Agents\ReplyHandler;
use App\Ai\Tools\IgnoreReply;
use App\Ai\Tools\MarkNeedsHuman;
use App\Ai\Tools\RescheduleFollowUp;
use App\Ai\Tools\SuppressLead;
use App\Enums\CampaignLeadStatus;
use App\Enums\EmailAccountStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\OutreachStatus;
use App\Enums\ReplyClassification;
use App\Enums\SuppressionLayer;
use App\Jobs\HandleReply;
use App\Models\CampaignLead;
use App\Models\Company;
use App\Models\EmailAccount;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Project;
use App\Models\Suppression;
use App\Models\User;
use App\Notifications\RepliesAwaiting;
use App\Services\Outreach\ImapClient;
use App\Services\Outreach\ImapFailure;
use App\Services\Outreach\InboundMail;
use App\Services\Outreach\MailParser;
use App\Services\Outreach\OptOutPhrases;
use App\Services\Outreach\ReplyOutcomes;
use App\Services\Outreach\Sender;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request as ToolRequest;

/**
 * A mailbox with one mail already sent to one lead: the state every reply
 * arrives into.
 *
 * @return array{0: EmailAccount, 1: CampaignLead, 2: Message}
 */
function awaitingReply(): array
{
    [, $project, $mailbox] = sender();

    $lead = contactable($project, 'marcel@friterie.test');
    $campaign = sequence($project);

    $membership = CampaignLead::query()->create([
        'campaign_id' => $campaign->id,
        'lead_id' => $lead->id,
        'email_account_id' => $mailbox->id,
        'current_step_position' => 1,
        'status' => CampaignLeadStatus::Running,
        'next_action_at' => now()->addHours(72),
    ]);

    $sent = Message::query()->create([
        'lead_id' => $lead->id,
        'campaign_lead_id' => $membership->id,
        'email_account_id' => $mailbox->id,
        'direction' => MessageDirection::Outbound,
        'message_id' => 'ours-1@abcreche.test',
        'subject' => 'vos commandes',
        'body' => "Bonjour,\n\nRépondez STOP si ce n'est pas pertinent.",
        'status' => MessageStatus::Sent,
        'sent_at' => now()->subDay(),
    ]);

    return [$mailbox, $membership, $sent];
}

/**
 * An IMAP that hands back the mails a test names, instead of opening a socket.
 */
function fakeImap(array $mails): void
{
    app()->instance(ImapClient::class, new class($mails) extends ImapClient
    {
        public function __construct(private array $mails) {}

        public function fetchSince(EmailAccount $account, ?int $lastUid): array
        {
            return $this->mails;
        }
    });
}

function inbound(string $body, array $overrides = []): InboundMail
{
    return new InboundMail(
        uid: $overrides['uid'] ?? 12,
        messageId: $overrides['messageId'] ?? 'theirs-1@friterie.test',
        // `array_key_exists`, not `??`: a mail that answers nothing passes an
        // explicit null, which `??` would replace with the default.
        inReplyTo: array_key_exists('inReplyTo', $overrides) ? $overrides['inReplyTo'] : 'ours-1@abcreche.test',
        referenceIds: $overrides['referenceIds'] ?? array_filter([
            array_key_exists('inReplyTo', $overrides) ? $overrides['inReplyTo'] : 'ours-1@abcreche.test',
        ]),
        from: $overrides['from'] ?? 'marcel@friterie.test',
        subject: $overrides['subject'] ?? 'Re: vos commandes',
        body: $body,
        rawSource: $overrides['rawSource'] ?? $body,
        isAutoReply: $overrides['isAutoReply'] ?? false,
        bounce: $overrides['bounce'] ?? null,
    );
}

it('attributes a reply by header, records it, and pauses before deciding anything', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();

    fakeImap([inbound('Bonjour, oui ça m\'intéresse. Quels sont vos tarifs ?')]);

    expect(app(FetchReplies::class)->handle($mailbox))->toBe(1);

    $reply = Message::query()->where('direction', MessageDirection::Inbound)->sole();

    expect($reply->campaign_lead_id)->toBe($membership->id)
        ->and($reply->in_reply_to)->toBe('ours-1@abcreche.test')
        ->and($reply->received_at)->not->toBeNull()
        // The pause is deterministic and happens BEFORE the agent: the next
        // follow-up must not leave while we work out what the answer meant.
        ->and($membership->refresh()->status)->toBe(CampaignLeadStatus::Paused)
        ->and($membership->pause_reason)->toBe('replied')
        ->and($membership->lead->refresh()->status)->toBe(OutreachStatus::Replied)
        ->and($mailbox->refresh()->last_inbound_uid)->toBe(12);

    Queue::assertPushed(HandleReply::class, 1);
    Queue::assertPushed(fn (HandleReply $job): bool => $job->queue === 'ai');
});

it('attributes a reply two hops into a thread, whose In-Reply-To points at a mail we never sent', function () {
    // A second reply on the thread: `In-Reply-To` is the intermediate mail
    // (someone's manual answer in between, never recorded as a `Message`),
    // but `References` still carries our original id further back.
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();

    fakeImap([inbound('Bon, on peut en discuter.', [
        'inReplyTo' => 'in-between@friterie.test',
        'referenceIds' => ['in-between@friterie.test', 'ours-1@abcreche.test'],
    ])]);

    expect(app(FetchReplies::class)->handle($mailbox))->toBe(1);

    expect(Message::query()->where('direction', MessageDirection::Inbound)->sole()->campaign_lead_id)
        ->toBe($membership->id)
        ->and($membership->refresh()->status)->toBe(CampaignLeadStatus::Paused);
});

it('keeps the untouched raw message alongside the parsed body', function () {
    // The safety net: a body a `MailParser` bug got wrong stays reparseable
    // from `raw_source` instead of being gone for good.
    Queue::fake();

    [$mailbox] = awaitingReply();

    fakeImap([inbound("C'est très intéressant.", ['rawSource' => 'raw multipart bytes, not the parsed text'])]);

    app(FetchReplies::class)->handle($mailbox);

    $reply = Message::query()->where('direction', MessageDirection::Inbound)->sole();

    expect($reply->body)->toBe("C'est très intéressant.")
        ->and($reply->raw_source)->toBe('raw multipart bytes, not the parsed text');
});

it('leaves alone anything that does not answer one of our own mails', function () {
    Queue::fake();

    [$mailbox] = awaitingReply();

    fakeImap([
        // A newsletter, an invoice, a colleague: the mailbox is the user's own.
        inbound('Votre facture est disponible.', ['inReplyTo' => null, 'messageId' => 'invoice@ovh.test']),
        inbound('Re: something else', ['inReplyTo' => 'not-ours@elsewhere.test', 'messageId' => 'x@elsewhere.test', 'uid' => 13]),
    ]);

    expect(app(FetchReplies::class)->handle($mailbox))->toBe(0)
        ->and(Message::query()->where('direction', MessageDirection::Inbound)->count())->toBe(0)
        // The UID still advances, or every poll would re-read them for ever.
        ->and($mailbox->refresh()->last_inbound_uid)->toBe(13);

    Queue::assertNothingPushed();
});

it('never pauses on an out-of-office, and never pays a model call for one', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();

    fakeImap([inbound('Je suis absent jusqu\'au 30 août.', ['isAutoReply' => true])]);

    app(FetchReplies::class)->handle($mailbox);

    // A fortnight's holiday is not a reply. The headers say so, so the agent
    // is never asked and the sequence never stops.
    expect($membership->refresh()->status)->toBe(CampaignLeadStatus::Running)
        ->and(Message::query()->where('direction', MessageDirection::Inbound)->sole()->classification)
        ->toBe(ReplyClassification::AutoReply);

    Queue::assertNothingPushed();
});

it('suppresses an unmistakable opt-out without waiting for the agent', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();

    fakeImap([inbound('Désinscrivez-moi de votre liste, merci.')]);

    app(FetchReplies::class)->handle($mailbox);

    // The net under the agent: compliance cannot depend on a provider being up.
    expect(Suppression::query()->where('layer', SuppressionLayer::OptOut)->count())->toBe(1)
        ->and($membership->lead->refresh()->status)->toBe(OutreachStatus::Suppressed)
        ->and($membership->refresh()->status)->toBe(CampaignLeadStatus::Stopped);

    // And the agent still runs: "stop, and send it to my colleague instead"
    // needs both halves.
    Queue::assertPushed(HandleReply::class, 1);
});

it('records the same reply once, however many times it is fetched', function () {
    Queue::fake();

    [$mailbox] = awaitingReply();

    fakeImap([inbound('Merci, je regarde ça.')]);

    app(FetchReplies::class)->handle($mailbox);
    app(FetchReplies::class)->handle($mailbox);

    expect(Message::query()->where('direction', MessageDirection::Inbound)->count())->toBe(1);
});

it('puts the mailbox in error when its inbox cannot be read', function () {
    [$mailbox] = awaitingReply();

    app()->instance(ImapClient::class, new class extends ImapClient
    {
        public function fetchSince(EmailAccount $account, ?int $lastUid): array
        {
            throw new ImapFailure('a1 NO [AUTHENTICATIONFAILED] Invalid credentials');
        }
    });

    expect(app(FetchReplies::class)->handle($mailbox))->toBe(0);

    // The same two fields the send half and the connection test use: one broken
    // mailbox is one problem to the user, not two.
    expect($mailbox->refresh()->status)->toBe(EmailAccountStatus::Error)
        ->and($mailbox->last_error)->toContain('IMAP')
        ->and($mailbox->last_error)->toContain('AUTHENTICATIONFAILED')
        ->and($mailbox->imap_failures)->toBe(1);
});

it('puts a mailbox back to sending when its inbox answers again after a blip', function () {
    [$mailbox] = awaitingReply();
    $mailbox->update(['status' => EmailAccountStatus::Error, 'last_error' => 'IMAP: Server closed the connection before greeting', 'imap_failures' => 2]);

    fakeImap([]);
    app(FetchReplies::class)->handle($mailbox);

    expect($mailbox->refresh()->status)->toBe(EmailAccountStatus::Active)
        ->and($mailbox->last_error)->toBeNull()
        ->and($mailbox->imap_failures)->toBe(0);
});

it('stops healing a mailbox by itself after three failed reads in a row', function () {
    [$mailbox] = awaitingReply();
    $mailbox->update(['status' => EmailAccountStatus::Error, 'last_error' => 'IMAP: Server closed the connection before greeting', 'imap_failures' => 3]);

    fakeImap([]);
    app(FetchReplies::class)->handle($mailbox);

    expect($mailbox->refresh()->status)->toBe(EmailAccountStatus::Error)
        ->and($mailbox->imap_failures)->toBe(3);
});

it('never lifts an SMTP error because the inbox happens to answer', function () {
    [$mailbox] = awaitingReply();
    $mailbox->update(['status' => EmailAccountStatus::Error, 'last_error' => '535 Authentication failed', 'imap_failures' => 1]);

    fakeImap([]);
    app(FetchReplies::class)->handle($mailbox);

    expect($mailbox->refresh()->status)->toBe(EmailAccountStatus::Error);
});

/**
 * The reply row a tool acts on, with its sequence already paused. Which is the
 * state every tool is called in, because the pause happens before the agent.
 */
function pausedReply(string $body = 'Merci, je regarde.'): Message
{
    Queue::fake();

    [$mailbox] = awaitingReply();

    fakeImap([inbound($body)]);

    app(FetchReplies::class)->handle($mailbox);

    return Message::query()->where('direction', MessageDirection::Inbound)->sole();
}

it('suppresses through the tool, and stops the sequence for good', function () {
    $reply = pausedReply('Please take me off your list.');

    // The deterministic net already fired on that sentence, so the state is
    // asserted after the tool to prove the tool alone is sufficient.
    Suppression::query()->delete();
    $reply->lead->update(['status' => OutreachStatus::Replied]);

    (new SuppressLead($reply))->handle(new ToolRequest(['reason' => 'asked to be removed']));

    expect(Suppression::query()->sole()->layer)->toBe(SuppressionLayer::OptOut)
        ->and(Suppression::query()->sole()->project_id)->toBe($reply->lead->project_id)
        ->and($reply->refresh()->classification)->toBe(ReplyClassification::Unsubscribe)
        ->and($reply->lead->refresh()->status)->toBe(OutreachStatus::Suppressed)
        ->and($reply->campaignLead->refresh()->status)->toBe(CampaignLeadStatus::Stopped)
        ->and($reply->campaignLead->next_action_at)->toBeNull();
});

it('escalates an opt-out to the whole organization on the second project', function () {
    $reply = pausedReply('Stop.');

    $organizationId = $reply->lead->project->organization_id;
    $email = $reply->lead->email;

    // The same person told a second project of this organization the same
    // thing. There is no unsubscribe page to click, so the scope widens by
    // itself rather than waiting for a complaint.
    $second = Project::factory()->create(['organization_id' => $organizationId]);
    Suppression::query()->create([
        'layer' => SuppressionLayer::OptOut,
        'project_id' => $second->id,
        'organization_id' => $organizationId,
        'email' => $email,
        'reason' => 'replied STOP',
    ]);

    app(ReplyOutcomes::class)->suppress($reply);

    expect(Suppression::query()
        ->where('layer', SuppressionLayer::OptOut)
        ->where('organization_id', $organizationId)
        ->whereNull('project_id')
        ->where('email', $email)
        ->exists())->toBeTrue();
});

it('resumes the sequence when the agent recognises a machine', function () {
    $reply = pausedReply('Je suis en congé jusqu\'au 30.');

    expect($reply->campaignLead->refresh()->status)->toBe(CampaignLeadStatus::Paused);

    (new IgnoreReply($reply))->handle(new ToolRequest(['kind' => 'out of office']));

    // The pause is deterministic, so ignoring is what must undo it. Otherwise
    // a fortnight's holiday would end the sequence.
    expect($reply->campaignLead->refresh()->status)->toBe(CampaignLeadStatus::Running)
        ->and($reply->campaignLead->paused_at)->toBeNull()
        ->and($reply->refresh()->classification)->toBe(ReplyClassification::AutoReply);
});

it('holds an interested reply for a human and never answers it itself', function () {
    $reply = pausedReply('Oui, ça m\'intéresse. Quels sont vos tarifs ?');

    (new MarkNeedsHuman($reply))->handle(new ToolRequest(['interested' => true, 'summary' => 'Wants pricing.', 'draft' => "Bonjour Marcel,\n\nMerci !"]));

    expect($reply->refresh()->classification)->toBe(ReplyClassification::Interested)
        ->and($reply->classification->isPositive())->toBeTrue()
        ->and($reply->campaignLead->refresh()->status)->toBe(CampaignLeadStatus::Paused)
        ->and($reply->campaignLead->pause_reason)->toBe('awaiting_human')
        // Drafted for the reply box, not sent.
        ->and($reply->campaignLead->reply_draft)->toBe("Bonjour Marcel,\n\nMerci !")
        // Nothing was written back: the promise is that these read as one
        // person writing to another.
        ->and(Message::query()->where('direction', MessageDirection::Outbound)->count())->toBe(1);
});

it('never saves a draft for a reply that is no longer the last word', function () {
    $reply = pausedReply('Oui, appelons-nous.');

    // The user answered before the queued job got to this reply.
    Message::factory()->create([
        'lead_id' => $reply->lead_id,
        'campaign_lead_id' => $reply->campaign_lead_id,
        'email_account_id' => $reply->email_account_id,
    ]);

    (new MarkNeedsHuman($reply))->handle(new ToolRequest(['interested' => true, 'summary' => 'Wants a call.', 'draft' => 'Mardi 10h ?']));

    expect($reply->campaignLead->refresh()->reply_draft)->toBeNull();
});

it('drops the draft written for an earlier reply when a new one arrives', function () {
    [$mailbox, $membership] = awaitingReply();
    $membership->update(['reply_draft' => 'Written for their first answer.']);

    Queue::fake();
    fakeImap([inbound('En fait, rappelez-moi en janvier.')]);
    app(FetchReplies::class)->handle($mailbox);

    expect($membership->refresh()->reply_draft)->toBeNull();
});

it('counts an ambiguous reply as needing a person, not as a positive', function () {
    $reply = pausedReply('Peut-être, dites-moi en plus.');

    (new MarkNeedsHuman($reply))->handle(new ToolRequest(['interested' => false, 'summary' => 'Asked for more.']));

    // The number the whole product is judged on: calling everything that is not
    // a refusal positive is the inflation this metric exists to refuse.
    expect($reply->refresh()->classification)->toBe(ReplyClassification::NeedsHuman)
        ->and($reply->classification->isPositive())->toBeFalse()
        ->and($reply->classification->needsAttention())->toBeTrue();
});

it('puts a postponed lead back in the queue months later instead of dropping it', function () {
    $reply = pausedReply('Rappelez-moi en septembre, budget pas voté.');

    (new RescheduleFollowUp($reply))->handle(new ToolRequest(['months' => 4, 'summary' => 'Budget in September.']));

    $membership = $reply->campaignLead->refresh();

    expect($reply->refresh()->classification)->toBe(ReplyClassification::NotNow)
        ->and($membership->pause_reason)->toBe('not_now')
        ->and($membership->next_action_at->diffInDays(now()->addMonths(4), absolute: true))->toBeLessThan(2);
});

it('hands the project email voice to the reply agent as draft data', function () {
    [, $project] = sender();
    $project->update(['prompt_instructions' => 'Vouvoyez, phrases courtes.']);
    $reply = Message::factory()->create([
        'lead_id' => Lead::factory()->create(['project_id' => $project->id])->id,
        'email_account_id' => EmailAccount::factory()->create()->id,
        'direction' => MessageDirection::Inbound,
    ]);
    ReplyHandler::fake(['']);

    (new ReplyHandler($project, $reply))->decide();

    ReplyHandler::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, '"draft_voice": "Vouvoyez, phrases courtes."'));
});

it('gives the agent every decision and no way to write a reply', function () {
    [, $project] = sender();

    $reply = Message::factory()->create([
        'lead_id' => Lead::factory()->create(['project_id' => $project->id])->id,
        'email_account_id' => EmailAccount::factory()->create()->id,
        'direction' => MessageDirection::Inbound,
    ]);

    $tools = collect((new ReplyHandler($project, $reply))->tools())
        ->map(fn (object $tool): string => class_basename($tool))
        ->all();

    expect($tools)->toBe([
        'SuppressLead',
        'MarkNotInterested',
        'MarkNeedsHuman',
        'RescheduleFollowUp',
        'AskForRightContact',
        'IgnoreReply',
    ]);
});

it('reads an opt-out however it is written, and leaves a sales objection alone', function () {
    $phrases = app(OptOutPhrases::class);

    // The mail was written in the prospect's language, so this has to work in
    // theirs. Missing one costs a complaint, not a lead.
    expect($phrases->found('STOP'))->toBeTrue()
        ->and($phrases->found('Désinscrivez-moi de votre liste, merci.'))->toBeTrue()
        ->and($phrases->found('je me desabonne'))->toBeTrue()
        ->and($phrases->found('Please remove me from your list'))->toBeTrue()
        ->and($phrases->found('Gelieve mij uit te schrijven'))->toBeTrue()
        ->and($phrases->found('Bitte keine weiteren E-Mails'))->toBeTrue()
        ->and($phrases->found('ne plus me contacter svp'))->toBeTrue()
        // And the ones that only mean "no", which are the agent's to judge:
        // suppressing these would throw away leads for nothing.
        ->and($phrases->found('We stopped using that supplier last year.'))->toBeFalse()
        ->and($phrases->found('Not interested for now, thanks.'))->toBeFalse()
        ->and($phrases->found('Unstoppable growth this year!'))->toBeFalse();
});

it('parses a real reply out of what a mail server actually sends', function () {
    $raw = "* 12 FETCH (BODY[] {480}\r\n"
        ."From: Marcel Dupont <marcel@friterie.test>\r\n"
        ."To: clement@abcreche.test\r\n"
        ."Subject: =?UTF-8?Q?Re=3A_vos_commandes_=C3=A9t=C3=A9?=\r\n"
        ."In-Reply-To: <ours-1@abcreche.test>\r\n"
        ."References: <older@abcreche.test> <ours-1@abcreche.test>\r\n"
        ."Message-ID: <theirs-1@friterie.test>\r\n"
        ."Content-Type: text/plain; charset=UTF-8\r\n"
        ."Content-Transfer-Encoding: quoted-printable\r\n"
        ."\r\n"
        ."Bonjour, c'est tr=C3=A8s int=C3=A9ressant.\r\n"
        ."\r\n"
        ."Le 18 août 2026, Clement a écrit :\r\n"
        ."> Bonjour, votre carte est sur Facebook\r\n"
        .")\r\n";

    $headers = MailParser::headers($raw);

    expect($headers['message-id'])->toBe('<theirs-1@friterie.test>')
        // Accented subjects arrive encoded; leaving them encoded would put
        // mojibake in front of the agent deciding somebody's opt-out.
        ->and($headers['subject'])->toBe('Re: vos commandes été')
        ->and(MailParser::address($headers['from']))->toBe('marcel@friterie.test')
        ->and(MailParser::firstReference($headers))->toBe('ours-1@abcreche.test')
        // Nearest first: `In-Reply-To`, then `References` read newest to
        // oldest, so a later hop finds an ancestor even when the immediate
        // parent was never one of ours.
        ->and(MailParser::referenceIds($headers))->toBe(['ours-1@abcreche.test', 'older@abcreche.test'])
        // Quoted-printable decoded, and the quoted original kept: it is part
        // of what was actually received, and context for whatever reads it.
        ->and(MailParser::body($raw))->toBe("Bonjour, c'est très intéressant.\r\n\r\nLe 18 août 2026, Clement a écrit :\r\n> Bonjour, votre carte est sur Facebook")
        ->and(MailParser::looksAutomatic($headers))->toBeFalse()
        ->and(MailParser::looksAutomatic(['auto-submitted' => 'auto-replied']))->toBeTrue()
        ->and(MailParser::looksAutomatic(['x-auto-response-suppress' => 'All']))->toBeTrue();
});

it('reads the plain-text part out of a flat multipart/alternative reply', function () {
    $raw = "* 12 FETCH (BODY[] {400}\r\n"
        ."From: Marcel Dupont <marcel@friterie.test>\r\n"
        ."Subject: Re: vos commandes\r\n"
        ."In-Reply-To: <ours-1@abcreche.test>\r\n"
        ."Message-ID: <theirs-2@friterie.test>\r\n"
        ."Content-Type: multipart/alternative; boundary=\"b1\"\r\n"
        ."\r\n"
        ."--b1\r\n"
        ."Content-Type: text/plain; charset=UTF-8\r\n"
        ."\r\n"
        ."C'est très intéressant.\r\n"
        ."--b1\r\n"
        ."Content-Type: text/html; charset=UTF-8\r\n"
        ."\r\n"
        ."<p>C'est très intéressant.</p>\r\n"
        ."--b1--\r\n"
        .")\r\n";

    expect(MailParser::body($raw))->toBe("C'est très intéressant.");
});

it('reads the plain-text part out of a multipart/related reply wrapping a nested multipart/alternative', function () {
    // What a signature with an inline logo actually looks like on the wire:
    // multipart/related (the images) wrapping multipart/alternative (plain +
    // html). Treating the nested part as opaque - matching neither
    // `text/plain` nor `text/` - is what returned an empty body for every
    // reply shaped this way.
    $raw = "* 12 FETCH (BODY[] {700}\r\n"
        ."From: Patrice Schellekens <patrice@viseeon.test>\r\n"
        ."Subject: Re: des clients horeca\r\n"
        ."In-Reply-To: <ours-1@dricle.be>\r\n"
        ."Message-ID: <theirs-3@viseeon.test>\r\n"
        ."Content-Type: multipart/related; boundary=\"outer\"\r\n"
        ."\r\n"
        ."--outer\r\n"
        ."Content-Type: multipart/alternative; boundary=\"inner\"\r\n"
        ."\r\n"
        ."--inner\r\n"
        ."Content-Type: text/plain; charset=UTF-8\r\n"
        ."\r\n"
        ."Bonjour, merci pour votre message.\r\n"
        ."--inner\r\n"
        ."Content-Type: text/html; charset=UTF-8\r\n"
        ."\r\n"
        ."<p>Bonjour, merci pour votre message.</p>\r\n"
        ."--inner--\r\n"
        ."--outer\r\n"
        ."Content-Type: image/png\r\n"
        ."Content-Transfer-Encoding: base64\r\n"
        ."Content-ID: <logo>\r\n"
        ."\r\n"
        ."iVBORw0KGgo=\r\n"
        ."--outer--\r\n"
        .")\r\n";

    expect(MailParser::body($raw))->toBe('Bonjour, merci pour votre message.');
});

it('shows only conversations somebody actually answered, ordered by what needs a person', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();
    $project = $membership->campaign->project;

    // Written to, said nothing: a sequence still running, not an inbox entry.
    $silent = contactable($project, 'muet@friterie.test');
    CampaignLead::query()->create([
        'campaign_id' => $membership->campaign_id,
        'lead_id' => $silent->id,
        'email_account_id' => $mailbox->id,
        'current_step_position' => 1,
        'status' => CampaignLeadStatus::Running,
    ]);

    fakeImap([inbound('Oui, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);

    $reply = Message::query()->where('direction', MessageDirection::Inbound)->sole();
    (new MarkNeedsHuman($reply))->handle(new ToolRequest(['interested' => true, 'summary' => 'Wants pricing.']));

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('inbox'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            // Paginated, so the rows are under `data`. The envelope carries
            // the meta the pager needs.
            ->has('conversations.data', 1)
            ->where('conversations.data.0.lead.email', 'marcel@friterie.test')
            ->where('conversations.data.0.classification', 'interested')
            ->where('conversations.data.0.needs_attention', true)
            // The thread reads newest first, both directions.
            ->has('conversations.data.0.messages', 2)
            ->where('conversations.data.0.messages.0.direction', 'inbound')
            ->where('conversations.data.0.messages.1.direction', 'outbound'));
});

it('stops asking for attention the moment the user decides where the lead stands', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();
    $project = $membership->campaign->project;

    fakeImap([inbound('Oui, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);

    $reply = Message::query()->where('direction', MessageDirection::Inbound)->sole();
    (new MarkNeedsHuman($reply))->handle(new ToolRequest(['interested' => true, 'summary' => 'Wants pricing.']));

    $this->actingAs($user)->withSession(['current_project_id' => $project->id]);

    $this->get(route('inbox'))
        ->assertInertia(fn ($page) => $page->where('conversations.data.0.needs_attention', true));

    // The classification never changes - it is a record of what the reply
    // said. Only the user's own verdict on the lead should silence it, or
    // the modal keeps reopening on every visit no matter what they picked.
    $this->put(route('contacts.status', $membership->lead_id), ['status' => 'lost'])
        ->assertRedirect();

    // Filed into its own folder now, not sitting in `replied` waiting on
    // anyone: that is the whole point of a status also being where it lives.
    $this->get(route('inbox'))
        ->assertInertia(fn ($page) => $page->has('conversations.data', 0));

    $this->get(route('inbox', ['folder' => 'lost']))
        ->assertInertia(fn ($page) => $page->where('conversations.data.0.needs_attention', false));
});

it('marks a fresh reply as a todo immediately, before the agent has classified it', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();
    $project = $membership->campaign->project;

    fakeImap([inbound('Oui, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);

    // Nothing has classified it yet - `HandleReply` only dispatched, `Queue::fake()`
    // never ran it - and it must already read as a todo. `HandleReply` runs on a
    // queue, and waiting for its verdict before showing the reply at all would mean
    // a fresh answer is invisible for however long the worker takes to get to it.
    expect(Message::query()->where('direction', MessageDirection::Inbound)->sole()->classification)->toBeNull();

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('inbox'))
        ->assertInertia(fn ($page) => $page->where('conversations.data.0.needs_attention', true));
});

it('counts the sidebar badge as todos, not every reply that ever arrived', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();
    $project = $membership->campaign->project;

    fakeImap([inbound('Oui, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);

    $reply = Message::query()->where('direction', MessageDirection::Inbound)->sole();
    (new MarkNeedsHuman($reply))->handle(new ToolRequest(['interested' => true, 'summary' => 'Wants pricing.']));

    $visit = fn () => $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('dashboard'));

    $visit()->assertInertia(fn ($page) => $page->where('navCounts.inbox', 1));

    // Resolved, not deleted: the reply still exists, but nobody has to act
    // on it any more, and the badge is a todo count, not a history count.
    $this->put(route('inbox.attention', $membership->id), ['resolved' => true])->assertRedirect();

    $visit()->assertInertia(fn ($page) => $page->where('navCounts.inbox', 0));
});

it('lets the user mark a conversation done, and put it back, independent of status', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();
    $project = $membership->campaign->project;

    fakeImap([inbound('Oui, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);

    $reply = Message::query()->where('direction', MessageDirection::Inbound)->sole();
    (new MarkNeedsHuman($reply))->handle(new ToolRequest(['interested' => true, 'summary' => 'Wants pricing.']));

    $this->actingAs($user)->withSession(['current_project_id' => $project->id]);

    $this->put(route('inbox.attention', $membership->id), ['resolved' => true])
        ->assertRedirect();

    $this->get(route('inbox'))
        ->assertInertia(fn ($page) => $page
            ->where('conversations.data.0.resolved', true)
            ->where('conversations.data.0.needs_attention', false));

    // The one path that can reopen a resolved conversation by hand: the
    // status is unchanged, only the user's own verdict moved.
    $this->put(route('inbox.attention', $membership->id), ['resolved' => false])
        ->assertRedirect();

    $this->get(route('inbox'))
        ->assertInertia(fn ($page) => $page
            ->where('conversations.data.0.resolved', false)
            ->where('conversations.data.0.needs_attention', true));
});

it('never lets one project resolve another project\'s conversation', function () {
    [, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();

    // A second project of the SAME organization the user legitimately owns:
    // the scope has something real to filter against, rather than a project
    // this user cannot see at all, which 404s before the scope is even reached.
    $other = Project::factory()->for($user->organizations()->sole())->create();

    // Named directly in the URL: `$other` is a project this user CAN reach,
    // but the conversation belongs to a different one - `BelongsToProject`
    // must still 404 rather than resolve it across projects.
    $this->actingAs($user)
        ->put(route('inbox.attention', ['project' => $other->slug, 'conversation' => $membership->id]), ['resolved' => true])
        ->assertNotFound();

    expect($membership->fresh()->attention_resolved_at)->toBeNull();
});

it('reopens attention on a fresh reply even if the last one was resolved', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();

    fakeImap([inbound('Oui, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);

    $membership->update(['attention_resolved_at' => now()]);

    // A second, unrelated reply - not a re-send of the first one.
    fakeImap([inbound('Une autre question.', ['uid' => 13, 'messageId' => 'theirs-2@friterie.test'])]);
    app(FetchReplies::class)->handle($mailbox);

    expect($membership->fresh()->attention_resolved_at)->toBeNull();
});

it('resolves attention across the whole company when the company itself is set aside', function () {
    [$user, $project] = sender();
    $company = Company::factory()->create(['project_id' => $project->id]);
    $lead = Lead::factory()->create(['project_id' => $project->id, 'company_id' => $company->id]);
    $campaign = sequence($project);

    $membership = CampaignLead::query()->create([
        'campaign_id' => $campaign->id,
        'lead_id' => $lead->id,
        'status' => CampaignLeadStatus::Paused,
        'attention_resolved_at' => null,
    ]);

    // Through the real route: `SetOutreachStatus::forCompany()` alone does
    // NOT resolve attention (see the class doc - it is shared with the
    // automatic reply pipeline), only `CompanyStatusController` does, right
    // after it, because that route is the only one a genuine user click hits.
    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->put(route('companies.status', $company->id), ['status' => 'rejected'])
        ->assertRedirect();

    expect($membership->fresh()->attention_resolved_at)->not->toBeNull();
});

it('orders conversations by the last message, not by whatever last touched the row', function () {
    Queue::fake();

    [$mailbox, $older] = awaitingReply();
    $user = User::query()->firstOrFail();
    $project = $older->campaign->project;

    $newerLead = contactable($project, 'newer@friterie.test');
    $newer = CampaignLead::query()->create([
        'campaign_id' => $older->campaign_id,
        'lead_id' => $newerLead->id,
        'email_account_id' => $mailbox->id,
        'current_step_position' => 1,
        'status' => CampaignLeadStatus::Running,
    ]);
    Message::query()->create([
        'lead_id' => $newerLead->id,
        'campaign_lead_id' => $newer->id,
        'email_account_id' => $mailbox->id,
        'direction' => MessageDirection::Outbound,
        'message_id' => 'ours-2@abcreche.test',
        'subject' => 'vos commandes',
        'body' => 'Bonjour,',
        'status' => MessageStatus::Sent,
        'sent_at' => now()->subDay(),
    ]);

    fakeImap([inbound('Merci, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);

    fakeImap([inbound('Oui, envoyez vos tarifs.', [
        'inReplyTo' => 'ours-2@abcreche.test',
        'referenceIds' => ['ours-2@abcreche.test'],
        'from' => 'newer@friterie.test',
        'messageId' => 'theirs-newer@friterie.test',
        'uid' => 13,
    ])]);
    app(FetchReplies::class)->handle($mailbox);

    Message::query()->where('campaign_lead_id', $older->id)->where('direction', MessageDirection::Inbound)
        ->update(['received_at' => now()->subHours(2)]);
    Message::query()->where('campaign_lead_id', $newer->id)->where('direction', MessageDirection::Inbound)
        ->update(['received_at' => now()->subHour()]);

    // Exactly what a status change or an `attention_resolved_at` toggle does
    // to `updated_at`, on the conversation whose reply is actually the older
    // one: it must not put a stale conversation back on top.
    $older->refresh()->touch();

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('inbox'))
        ->assertInertia(fn ($page) => $page
            ->has('conversations.data', 2)
            ->where('conversations.data.0.lead.email', 'newer@friterie.test')
            ->where('conversations.data.1.lead.email', 'marcel@friterie.test'));
});

it('never shows another project\'s replies', function () {
    Queue::fake();

    [$mailbox] = awaitingReply();
    $user = User::query()->firstOrFail();

    fakeImap([inbound('Merci.')]);
    app(FetchReplies::class)->handle($mailbox);

    // A second project of the same organization, with its own empty inbox.
    $other = Project::factory()->for($user->organizations()->sole())->create();

    $this->actingAs($user);
    forProject($other);

    $this->get(route('inbox'))
        ->assertInertia(fn ($page) => $page->has('conversations.data', 0));
});

it('answers from the mailbox the sequence pinned, in the same thread, and stops the follow-ups', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();
    $project = $membership->campaign->project;

    $fake = fakeSender();

    fakeImap([inbound('Quels sont vos tarifs ?', ['messageId' => 'theirs-9@friterie.test'])]);
    app(FetchReplies::class)->handle($mailbox);
    $membership->update(['reply_draft' => 'Bonjour Marcel,']);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->post(route('inbox.reply', $membership), ['body' => "Bonjour Marcel,\n\nVoici nos tarifs."])
        ->assertRedirect();

    expect($fake->sent)->toHaveCount(1)
        ->and($fake->sent[0]['to'])->toBe('marcel@friterie.test')
        // Threaded onto their reply, and prefixed once, "Re: Re: Re:" is what
        // a machine looks like.
        ->and($fake->sent[0]['in_reply_to'])->toBe('theirs-9@friterie.test')
        ->and($fake->sent[0]['subject'])->toBe('Re: vos commandes')
        // Quoted underneath, the way a hand-typed reply would be: their own
        // words, attributed to them, not left to arrive as a standalone mail.
        ->and($fake->sent[0]['quote'])->toContain('marcel@friterie.test')
        ->and($fake->sent[0]['quote'])->toContain('> Quels sont vos tarifs ?')
        // Somebody being written to by hand must not also receive the queued
        // automated follow-up.
        ->and($membership->refresh()->status)->toBe(CampaignLeadStatus::Stopped)
        ->and($membership->pause_reason)->toBe('answered_by_hand')
        ->and($membership->next_action_at)->toBeNull()
        ->and($membership->reply_draft)->toBeNull();
});

it('reports the positive reply rate and the funnel, never a raw rate', function () {
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();
    $project = $membership->campaign->project;

    fakeImap([inbound('Pas intéressé, merci.')]);
    app(FetchReplies::class)->handle($mailbox);

    $reply = Message::query()->where('direction', MessageDirection::Inbound)->sole();
    app(ReplyOutcomes::class)->notInterested($reply);

    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.sent', 1)
            ->where('stats.replies', 1)
            // One reply, and it was a refusal: the raw rate would say 100%.
            ->where('stats.positive', 0)
            ->where('stats.positive_rate', 0)
            ->where('pipeline.stopped', 1));
});

/**
 * What a mail server sends back hours later when an address does not exist.
 */
function bounceMail(string $status = '5.1.1', string $diagnostic = 'smtp;550 5.1.1 user unknown'): string
{
    return "* 20 FETCH (BODY[] {700}\r\n"
        ."From: MAILER-DAEMON@friterie.test\r\n"
        ."To: clement@abcreche.test\r\n"
        ."Subject: Undelivered Mail Returned to Sender\r\n"
        ."Message-ID: <dsn-1@friterie.test>\r\n"
        ."Content-Type: multipart/report; report-type=delivery-status; boundary=\"b1\"\r\n"
        ."\r\n"
        ."--b1\r\n"
        ."Content-Type: text/plain\r\n"
        ."\r\n"
        ."This is the mail system at host friterie.test.\r\n"
        ."--b1\r\n"
        ."Content-Type: message/delivery-status\r\n"
        ."\r\n"
        ."Final-Recipient: rfc822; marcel@friterie.test\r\n"
        ."Action: failed\r\n"
        ."Status: {$status}\r\n"
        ."Diagnostic-Code: {$diagnostic}\r\n"
        ."--b1\r\n"
        ."Content-Type: message/rfc822\r\n"
        ."\r\n"
        ."Message-ID: <ours-1@abcreche.test>\r\n"
        ."Subject: vos commandes\r\n"
        ."--b1--\r\n"
        .")\r\n";
}

it('reads a bounce that comes back by mail, and suppresses the dead address', function () {
    Queue::fake();

    [$mailbox, $membership, $sent] = awaitingReply();

    $report = MailParser::deliveryStatus(bounceMail());

    expect($report)->not->toBeNull()
        ->and($report->recipient)->toBe('marcel@friterie.test')
        // The original id is what says WHICH send failed; the recipient alone
        // cannot.
        ->and($report->originalMessageId)->toBe('ours-1@abcreche.test')
        ->and($report->isHard)->toBeTrue();

    fakeImap([inbound('', ['uid' => 20, 'messageId' => 'dsn-1@friterie.test', 'inReplyTo' => null, 'bounce' => $report])]);

    app(FetchReplies::class)->handle($mailbox);

    expect($sent->refresh()->status)->toBe(MessageStatus::Bounced)
        ->and(Suppression::query()->where('layer', SuppressionLayer::Bounce)->count())->toBe(1)
        ->and($membership->lead->refresh()->status)->toBe(OutreachStatus::Suppressed)
        ->and($membership->refresh()->status)->toBe(CampaignLeadStatus::Stopped)
        ->and($membership->pause_reason)->toBe('bounced')
        // Not a reply: nothing is paused pending a decision and no agent runs.
        ->and(Message::query()->where('direction', MessageDirection::Inbound)->count())->toBe(0);

    Queue::assertNothingPushed();
});

it('stores a bounce diagnostic longer than 255 characters instead of crashing the fetch', function () {
    Queue::fake();

    [$mailbox, , $sent] = awaitingReply();

    $diagnostic = 'smtp;550 5.1.1 '.rtrim(str_repeat('the recipient address was rejected. ', 20));
    expect(mb_strlen($diagnostic))->toBeGreaterThan(255);

    $report = MailParser::deliveryStatus(bounceMail(diagnostic: $diagnostic));

    fakeImap([inbound('', ['uid' => 20, 'messageId' => 'dsn-1@friterie.test', 'inReplyTo' => null, 'bounce' => $report])]);

    app(FetchReplies::class)->handle($mailbox);

    expect($sent->refresh()->status)->toBe(MessageStatus::Bounced)
        ->and(Suppression::query()->where('layer', SuppressionLayer::Bounce)->value('reason'))->toBe($diagnostic);
});

it('waits a day on a soft bounce instead of throwing the lead away', function () {
    Queue::fake();

    [$mailbox, $membership, $sent] = awaitingReply();

    $report = MailParser::deliveryStatus(bounceMail('4.2.2', 'smtp;452 4.2.2 mailbox full'));

    expect($report->isHard)->toBeFalse();

    fakeImap([inbound('', ['uid' => 21, 'messageId' => 'dsn-2@friterie.test', 'inReplyTo' => null, 'bounce' => $report])]);

    app(FetchReplies::class)->handle($mailbox);

    // A full mailbox is somebody's holiday backlog, not a dead address.
    expect(Suppression::query()->count())->toBe(0)
        ->and($membership->lead->refresh()->status)->not->toBe(OutreachStatus::Suppressed)
        ->and($sent->refresh()->status)->toBe(MessageStatus::Sent)
        ->and($membership->refresh()->next_action_at->isFuture())->toBeTrue();
});

/**
 * What Zoho actually sends back on a real Apple/iCloud rejection: a bare
 * three-digit `Status:` instead of the RFC 3464 extended code, and the
 * quoted original headers indented by one space. Both broke this parser on
 * a real bounce - the second one fatally, since it made the DSN's own
 * Message-Id look like the original that failed, matching nothing sent.
 */
function zohoBounceMail(): string
{
    return "* 22 FETCH (BODY[] {700}\r\n"
        ."From: mailer-daemon@mail.zoho.eu\r\n"
        ."To: clement@abcreche.test\r\n"
        ."Message-Id: <report-1@zohomail.eu>\r\n"
        ."Subject: Undelivered Mail Returned to Sender\r\n"
        ."Content-Type: multipart/report; report-type=delivery-status; boundary=\"b2\"\r\n"
        ."\r\n"
        ."--b2\r\n"
        ."Content-Type: text/plain\r\n"
        ."\r\n"
        ."This message was created automatically by mail delivery software.\r\n"
        ."\r\n"
        ."marcel@friterie.test, ERROR CODE :554 - 5.7.1 [CS01] Message rejected due to local policy.\r\n"
        ."--b2\r\n"
        ."Content-Type: message/delivery-status\r\n"
        ."\r\n"
        ."Final-Recipient: rfc822; marcel@friterie.test\r\n"
        ."Status: 554\r\n"
        ."Action: failed\r\n"
        ."Diagnostic-Code: 5.7.1 [CS01] Message rejected due to local policy.\r\n"
        ."--b2\r\n"
        ."Content-Type: text/rfc822\r\n"
        ."\r\n"
        ." Message-ID:<ours-1@abcreche.test>\r\n"
        ." Subject:vos commandes\r\n"
        ."--b2--\r\n"
        .")\r\n";
}

it('reads a Zoho-style bounce: a bare status code and an indented quoted original', function () {
    Queue::fake();

    [$mailbox, $membership, $sent] = awaitingReply();

    $report = MailParser::deliveryStatus(zohoBounceMail());

    expect($report)->not->toBeNull()
        ->and($report->recipient)->toBe('marcel@friterie.test')
        // The indentation used to hide this line entirely, leaving the
        // report's OWN Message-Id as "the original" instead.
        ->and($report->originalMessageId)->toBe('ours-1@abcreche.test')
        // `Status: 554` has no dot in it - Zoho puts the extended code in
        // Diagnostic-Code instead.
        ->and($report->isHard)->toBeTrue();

    fakeImap([inbound('', ['uid' => 22, 'messageId' => 'zoho-report-1@zohomail.eu', 'inReplyTo' => null, 'bounce' => $report])]);

    app(FetchReplies::class)->handle($mailbox);

    expect($sent->refresh()->status)->toBe(MessageStatus::Bounced)
        ->and($membership->lead->refresh()->status)->toBe(OutreachStatus::Suppressed)
        ->and($membership->refresh()->status)->toBe(CampaignLeadStatus::Stopped);
});

it('is not fooled into treating an ordinary reply as a bounce', function () {
    expect(MailParser::deliveryStatus("* 1 FETCH (BODY[] {90}\r\nFrom: marcel@friterie.test\r\nSubject: Re: vos commandes\r\n\r\nNon merci.\r\n)\r\n"))
        ->toBeNull();
});

it('matches a reply against the id sending actually writes, brackets or not', function () {
    // The pause is deterministic and happens before the agent is queued, which
    // is the whole point of that ordering: it must not depend on a model call.
    Queue::fake();

    [$mailbox, $membership] = awaitingReply();

    // What the real sender puts on the wire, rather than a shape a fixture
    // chose. The two used to differ by exactly the angle brackets, and no
    // fixture could show it because both of its sides were written by hand.
    $id = (new ReflectionMethod(Sender::class, 'messageId'))->invoke(app(Sender::class), $mailbox);

    expect($id)->not->toStartWith('<')
        ->and($id)->toContain('@');

    Message::query()->where('direction', MessageDirection::Outbound)->update(['message_id' => $id]);

    // And a server that leaves the brackets on must not break attribution
    // either: they belong to the header syntax, not to the id.
    fakeImap([inbound('Oui, envoyez-moi vos tarifs.', [
        'inReplyTo' => '<'.$id.'>',
        'messageId' => 'theirs-brackets@friterie.test',
    ])]);

    app(FetchReplies::class)->handle($mailbox->fresh());

    $reply = Message::query()->where('direction', MessageDirection::Inbound)->sole();

    expect($reply->campaign_lead_id)->toBe($membership->id)
        ->and($membership->fresh()->status)->toBe(CampaignLeadStatus::Paused);
});

it('shows what was sent as well as what came back, in their own folders', function () {
    [$mailbox, $membership] = awaitingReply();
    $user = User::factory()->create();
    $membership->campaign->project->organization->users()->attach($user, ['role' => 'owner']);

    $visit = fn (?string $folder = null) => test()->actingAs($user)
        ->withSession(['current_project_id' => $membership->campaign->project_id])
        ->get(route('inbox', $folder === null ? [] : ['folder' => $folder]));

    // Written to and silent: a sequence still running, and never an inbox
    // entry. That is what keeps the default (`replied`) folder worth opening.
    // `contacted` is declared first (`OutreachStatus::reachableByReply()`),
    // `sent` last.
    $visit()->assertInertia(fn ($page) => $page
        ->has('conversations.data', 0)
        ->where('folders.0.key', 'contacted')
        ->where('folders.0.total', 0)
        ->where('folders.1.key', 'replied')
        ->where('folders.1.total', 0)
        ->where('folders.8.key', 'sent')
        ->where('folders.8.total', 1));

    // And the same person in the other folder, because "did anything
    // actually go out" could otherwise only be answered one contact sheet at
    // a time.
    $visit('sent')->assertInertia(fn ($page) => $page
        ->where('filters.folder', 'sent')
        ->has('conversations.data', 1)
        ->where('conversations.data.0.id', $membership->id)
        ->where('conversations.data.0.messages.0.direction', 'outbound'));

    Queue::fake();
    fakeImap([inbound('Oui, envoyez vos tarifs.')]);
    app(FetchReplies::class)->handle($mailbox->fresh());

    $visit()->assertInertia(fn ($page) => $page
        ->has('conversations.data', 1)
        ->where('folders.1.total', 1)
        ->where('folders.8.total', 1));
});

it('files a reply into "in discussion" out of the replied catch-all', function () {
    [$mailbox, $membership] = awaitingReply();
    $user = User::factory()->create();
    $project = $membership->campaign->project;
    $project->organization->users()->attach($user, ['role' => 'owner']);

    Queue::fake();
    fakeImap([inbound('On en discute la semaine prochaine ?')]);
    app(FetchReplies::class)->handle($mailbox);

    $visit = fn (?string $folder = null) => test()->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->get(route('inbox', $folder === null ? [] : ['folder' => $folder]));

    // Filed by hand, exactly like `won`/`lost`/etc: it leaves the generic
    // "not yet decided" bucket even though it is not an excluded status.
    $this->actingAs($user)
        ->withSession(['current_project_id' => $project->id])
        ->put(route('contacts.status', $membership->lead), ['status' => 'in_discussion'])
        ->assertRedirect();

    $visit()->assertInertia(fn ($page) => $page->has('conversations.data', 0));

    $visit('in_discussion')->assertInertia(fn ($page) => $page
        ->has('conversations.data', 1)
        ->where('conversations.data.0.id', $membership->id));
});

it('never shows the sent folder for a status folder, or vice versa', function () {
    [, $membership] = awaitingReply();
    $user = User::factory()->create();
    $membership->campaign->project->organization->users()->attach($user, ['role' => 'owner']);

    test()->actingAs($user)
        ->withSession(['current_project_id' => $membership->campaign->project_id])
        ->get(route('inbox', ['folder' => 'not-a-real-folder']))
        ->assertNotFound();
});

it('never loses an auto-reply: it answered, and files under the status it actually left the lead at', function () {
    [$mailbox, $membership] = awaitingReply();
    $user = User::factory()->create();
    $membership->campaign->project->organization->users()->attach($user, ['role' => 'owner']);

    // The status an out-of-office finds the lead at in practice: a step
    // already went out, and nothing bumps it to `replied` for a machine
    // answer (`FetchReplies::record()` skips `pause()` for one on purpose).
    $membership->lead->update(['status' => OutreachStatus::Contacted]);

    fakeImap([inbound('Je suis absent jusqu\'au 30 août.', ['isAutoReply' => true])]);
    app(FetchReplies::class)->handle($mailbox);

    $visit = fn (?string $folder = null) => test()->actingAs($user)
        ->withSession(['current_project_id' => $membership->campaign->project_id])
        ->get(route('inbox', $folder === null ? [] : ['folder' => $folder]));

    // `contacted` is a real folder, not the generic "replied" bucket: the
    // lead's status never moved, so the reply is exactly where it stands.
    $visit()->assertInertia(fn ($page) => $page->has('conversations.data', 0));

    $visit('contacted')->assertInertia(fn ($page) => $page
        ->has('conversations.data', 1)
        ->where('conversations.data.0.id', $membership->id));
});

it('does not let a refused send look like one that arrived', function () {
    [, $membership, $sent] = awaitingReply();
    $user = User::factory()->create();
    $membership->campaign->project->organization->users()->attach($user, ['role' => 'owner']);

    // What a refusal leaves behind: a row that records the attempt, a synthetic
    // id because nothing was ever assigned one, and no delivery.
    $sent->update(['status' => MessageStatus::Failed, 'message_id' => 'failed-1-0-1']);

    test()->actingAs($user)
        ->withSession(['current_project_id' => $membership->campaign->project_id])
        ->get(route('inbox', ['folder' => 'sent']))
        ->assertInertia(fn ($page) => $page
            // Still listed: the attempt is a fact worth keeping, and hiding it
            // would tell somebody nothing happened when something did.
            ->has('conversations.data', 1)
            // But never as a mail that arrived.
            ->where('conversations.data.0.delivery', 'failed'));
});

it('reminds the project once a todo reply has waited a day, and only once', function () {
    Queue::fake();
    Notification::fake();

    [$mailbox, $membership] = awaitingReply();
    $user = User::query()->firstOrFail();
    $membership->campaign->project->users()->syncWithoutDetaching($user);

    fakeImap([inbound('Oui, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);

    // Same day: most replies get answered before a reminder would help.
    expect(app(RemindAwaitingReplies::class)->handle())->toBe(0);

    $this->travel(25)->hours();
    expect(app(RemindAwaitingReplies::class)->handle())->toBe(1);
    Notification::assertSentTo($user, RepliesAwaiting::class, fn (RepliesAwaiting $notification) => $notification->todoCount === 1);

    // The next morning's run: already reminded about this one.
    $this->travel(1)->day();
    expect(app(RemindAwaitingReplies::class)->handle())->toBe(0);
});

it('never reminds about a reply someone already dealt with', function () {
    Queue::fake();
    Notification::fake();

    [$mailbox, $membership] = awaitingReply();

    fakeImap([inbound('Oui, ça m\'intéresse.')]);
    app(FetchReplies::class)->handle($mailbox);
    $membership->update(['attention_resolved_at' => now()]);

    $this->travel(25)->hours();

    expect(app(RemindAwaitingReplies::class)->handle())->toBe(0);
    Notification::assertNothingSent();
});
