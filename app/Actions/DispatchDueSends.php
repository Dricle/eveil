<?php

namespace App\Actions;

use App\Ai\Agents\MessagePersonalizer;
use App\Ai\Contracts\SpendGuardInterface;
use App\Enums\CampaignLeadStatus;
use App\Enums\CampaignStatus;
use App\Enums\EmailAccountStatus;
use App\Enums\OrganizationRole;
use App\Jobs\SendCampaignStep;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Models\EmailAccount;
use App\Notifications\MailboxPaused;
use App\Services\Outreach\OutreachAllocator;
use App\Services\Outreach\RecipientTimezone;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

/**
 * Deciding what may go out right now: the daily cap and the spread, which are
 * the two things standing between a working mailbox and a blocked one.
 *
 * Driven per MAILBOX and not per campaign, because that is the unit the
 * receiving server counts. Three projects sharing one address share one
 * allowance; count per campaign and an address rated for thirty sends ninety.
 *
 * Called on a schedule rather than looping: a tick that sends a couple and stops
 * IS the spread. Nothing here sends anything itself: each due row becomes one
 * queued job, so a provider timeout costs one mail and not the batch.
 */
class DispatchDueSends
{
    public function __construct(private Settings $settings, private RecipientTimezone $timezones, private SpendGuardInterface $spendGuard, private OutreachAllocator $allocator) {}

    /**
     * How many sends were queued.
     */
    public function handle(): int
    {
        $queued = 0;

        // Random order: several accounts can serve the same unassigned lead
        // (see `due()`), and whichever one asks first is the one it pins to.
        // A fixed order would always feed the lowest-id mailbox first and
        // starve the rest.
        EmailAccount::query()
            ->where('status', EmailAccountStatus::Active)
            ->inRandomOrder()
            ->each(function (EmailAccount $account) use (&$queued): void {
                // The circuit breaker, ahead of any allowance arithmetic: a
                // mailbox bouncing right now must stop whatever the project's
                // autonomy level says.
                if ($account->recentBounceRate() > $account->maxBounceRate()) {
                    $account->update([
                        'status' => EmailAccountStatus::Paused,
                        'last_error' => 'Paused automatically: too many recent sends bounced.',
                    ]);

                    $this->notifyOwners($account);

                    return;
                }

                if ($account->remainingToday() < 1 || ! $account->readyToSend()) {
                    return;
                }

                $due = $this->due($account);

                if ($due === null) {
                    return;
                }

                SendCampaignStep::dispatch($due);

                // One per mailbox per tick, deliberately. The gap between two
                // mails from one address is the whole point of pacing, and a
                // batch dispatched together would arrive together.
                $queued++;
            });

        return $queued;
    }

    /**
     * Whether the sending window is open right now.
     *
     * Public because a screen has to explain a campaign that is active and
     * quiet, and asking the hour against the same setting somewhere else is how
     * a screen ends up disagreeing with what the scheduler actually does.
     */
    /**
     * The window on the instance clock, or on the recipient's when it is
     * known: a 04:00 mail reads as a machine before it reads as anything else,
     * and 04:00 in Montreal is 10:00 in Brussels.
     */
    public function windowIsOpen(?string $timezone = null): bool
    {
        $sending = $this->settings->array('sending');
        $hour = (int) now($timezone)->format('G');

        return $hour >= (int) $sending['window_start'] && $hour < (int) $sending['window_end'];
    }

    /**
     * The breaker trips silently otherwise: nothing else watches the mailboxes
     * screen, so the owners are the only people who can reactivate it.
     */
    private function notifyOwners(EmailAccount $account): void
    {
        $owners = $account->organization->users()
            ->wherePivot('role', OrganizationRole::Owner->value)
            ->get();

        Notification::send($owners, MailboxPaused::for($account));
    }

    /**
     * What this mailbox sends next, pinning it in if it isn't yet.
     *
     * `EnrolCampaign` leaves `email_account_id` null: this is where a lead
     * actually gets a mailbox, at its first send, so leads spread across
     * every mailbox the project has instead of all landing on whichever one
     * enrolment happened to see first.
     *
     * Follow-ups first, oldest first: one promised for Tuesday is not
     * overtaken by a lead enrolled this morning. What is left of the quota
     * goes to new people, in the campaign the allocator picks.
     */
    private function due(EmailAccount $account): ?CampaignLead
    {
        $affordable = [];

        $lead = $this->firstSendable($this->owed($account)->where('current_step_position', '>', 0), $affordable)
            ?? $this->newPerson($account, $affordable);

        if ($lead !== null && $lead->email_account_id === null) {
            $lead->update(['email_account_id' => $account->id]);
        }

        return $lead;
    }

    /**
     * A project at random among those with somebody waiting, then its
     * campaigns in the order the allocator draws them until one has a person
     * who can be written to right now.
     *
     * @param  array<int, bool>  $affordable
     */
    private function newPerson(EmailAccount $account, array &$affordable): ?CampaignLead
    {
        $waiting = Campaign::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $this->owed($account)->where('current_step_position', 0)->select('campaign_id'))
            ->get(['id', 'project_id'])
            ->groupBy('project_id')
            ->shuffle();

        foreach ($waiting as $campaigns) {
            $ids = $campaigns->pluck('id');

            while ($ids->isNotEmpty()) {
                $id = $this->allocator->pickCampaign($campaigns->first()->project_id, $ids);

                $lead = $this->firstSendable($this->owed($account)->where('current_step_position', 0)->where('campaign_id', $id), $affordable);

                if ($lead !== null) {
                    return $lead;
                }

                $ids = $ids->reject(fn (int $other): bool => $other === $id)->values();
            }
        }

        return null;
    }

    /**
     * Everything due on this mailbox, or on no mailbox yet in a project it
     * serves.
     *
     * @return Builder<CampaignLead>
     */
    private function owed(EmailAccount $account): Builder
    {
        return CampaignLead::query()
            ->where(fn (Builder $query) => $query
                ->where('email_account_id', $account->id)
                ->orWhere(fn (Builder $unassigned) => $unassigned
                    ->whereNull('email_account_id')
                    ->whereHas('campaign', fn (Builder $campaign) => $campaign
                        ->withoutGlobalScopes()
                        ->whereHas('project', fn (Builder $project) => $project
                            ->withoutGlobalScopes()
                            ->whereHas('emailAccounts', fn (Builder $accounts) => $accounts->whereKey($account->id))))))
            ->whereIn('status', [CampaignLeadStatus::Pending, CampaignLeadStatus::Running])
            ->whereNotNull('next_action_at')
            ->where('next_action_at', '<=', now())
            ->whereHas('campaign', fn (Builder $campaign) => $campaign
                ->withoutGlobalScopes()
                ->where('status', CampaignStatus::Active));
    }

    /**
     * The oldest one whose recipient is inside the window and whose
     * organization can pay for the personalisation. One that cannot is left
     * where it is and goes out on the first tick after a top-up.
     *
     * @param  Builder<CampaignLead>  $query
     * @param  array<int, bool>  $affordable
     */
    private function firstSendable(Builder $query, array &$affordable): ?CampaignLead
    {
        return $query
            ->oldest('next_action_at')
            ->orderBy('id')
            ->with(['lead.company', 'campaign' => fn ($campaign) => $campaign->withoutGlobalScopes()->with(['project' => fn ($project) => $project->withoutGlobalScopes()])])
            // ponytail: scans the 50 oldest due rows per tick; a stored
            // timezone column filtered in SQL if backlogs grow past that.
            ->limit(50)
            ->get()
            ->first(function (CampaignLead $due) use (&$affordable): bool {
                return $this->windowIsOpen($this->timezones->for($due->lead?->company))
                    && ($affordable[$due->campaign->project_id] ??= $this->spendGuard->refusal($due->campaign->project, MessagePersonalizer::slug()) === null);
            });
    }
}
