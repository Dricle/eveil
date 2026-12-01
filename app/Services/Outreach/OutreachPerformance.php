<?php

namespace App\Services\Outreach;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\ReplyClassification;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What outreach actually earned, counted per person written to and not per
 * mail: a reply to the third follow-up still belongs to the segment and to the
 * first mail that opened the thread, and all arms of a test get the same
 * follow-ups.
 *
 * `matured` is the people whose first mail is old enough for silence to mean
 * something, and `positive` the interested ones among them: the pair every
 * judgement is made on. `contacted` and `interested` count everybody.
 *
 * @phpstan-type Tally array{contacted: int, matured: int, positive: int, interested: int, replied: int, unsubscribed: int}
 */
class OutreachPerformance
{
    private const EMPTY = ['contacted' => 0, 'matured' => 0, 'positive' => 0, 'interested' => 0, 'replied' => 0, 'unsubscribed' => 0];

    public function __construct(private Settings $settings) {}

    /**
     * @return Collection<int, Tally> keyed by campaign id
     */
    public function byCampaign(int $projectId): Collection
    {
        return $this->tally($projectId, 'campaign_id');
    }

    /**
     * @return Collection<int, Tally> keyed by target profile id
     */
    public function bySegment(int $projectId): Collection
    {
        return $this->tally($projectId, 'target_profile_id');
    }

    /**
     * @return Collection<int, Tally> keyed by the version of the FIRST mail
     */
    public function byOpener(int $projectId): Collection
    {
        return $this->tally($projectId, 'variant_id');
    }

    /**
     * @return Collection<string, Tally> keyed by the contact's job title
     */
    public function byTitle(int $projectId): Collection
    {
        return $this->tally($projectId, 'title');
    }

    /**
     * @return Tally
     */
    public static function none(): array
    {
        return self::EMPTY;
    }

    /**
     * Segments written to often enough to judge, that nobody ever answered
     * with interest.
     *
     * @return list<int> target profile ids
     */
    public function silentSegments(int $projectId): array
    {
        $enough = (int) $this->settings->array('outreach.optimizer')['min_segment_sample'];

        return array_values($this->bySegment($projectId)
            ->filter(fn (array $tally): bool => $tally['matured'] >= $enough && $tally['interested'] === 0)
            ->keys()
            ->all());
    }

    /**
     * @return Collection<array-key, Tally>
     */
    private function tally(int $projectId, string $key): Collection
    {
        $sent = "m.direction = '".MessageDirection::Outbound->value."' and m.status = '".MessageStatus::Sent->value."'";
        $inbound = "m.direction = '".MessageDirection::Inbound->value."'";

        $threads = DB::table('campaign_leads as cl')
            ->join('campaigns as c', 'c.id', '=', 'cl.campaign_id')
            ->join('leads as l', 'l.id', '=', 'cl.lead_id')
            ->join('messages as m', 'm.campaign_lead_id', '=', 'cl.id')
            ->where('c.project_id', $projectId)
            ->groupBy('cl.id', 'cl.campaign_id', 'c.target_profile_id', 'l.title')
            ->select('cl.campaign_id', 'c.target_profile_id', 'l.title')
            ->selectRaw("(array_agg(m.step_variant_id order by m.id) filter (where {$sent}))[1] as variant_id")
            ->selectRaw("min(m.sent_at) filter (where {$sent}) as first_sent_at")
            ->selectRaw('coalesce(bool_or(m.classification = ?), false) as positive', [ReplyClassification::Interested->value])
            ->selectRaw("coalesce(bool_or({$inbound} and coalesce(m.classification, '') <> ?), false) as replied", [ReplyClassification::AutoReply->value])
            ->selectRaw('coalesce(bool_or(m.classification = ?), false) as unsubscribed', [ReplyClassification::Unsubscribe->value]);

        $cutoff = now()->subDays((int) $this->settings->array('outreach.optimizer')['maturity_days']);

        return DB::query()
            ->fromSub($threads, 't')
            ->whereNotNull('first_sent_at')
            ->whereNotNull($key)
            ->groupBy($key)
            ->select("{$key} as key")
            ->selectRaw('count(*) as contacted')
            ->selectRaw('count(*) filter (where first_sent_at <= ?) as matured', [$cutoff])
            ->selectRaw('count(*) filter (where positive and first_sent_at <= ?) as positive', [$cutoff])
            ->selectRaw('count(*) filter (where positive) as interested')
            ->selectRaw('count(*) filter (where replied) as replied')
            ->selectRaw('count(*) filter (where unsubscribed) as unsubscribed')
            ->get()
            ->mapWithKeys(fn (object $row): array => [$row->key => [
                'contacted' => (int) $row->contacted,
                'matured' => (int) $row->matured,
                'positive' => (int) $row->positive,
                'interested' => (int) $row->interested,
                'replied' => (int) $row->replied,
                'unsubscribed' => (int) $row->unsubscribed,
            ]]);
    }
}
