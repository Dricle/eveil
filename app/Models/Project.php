<?php

namespace App\Models;

use App\Casts\EncryptedCredential;
use App\Enums\AdAccountStatus;
use App\Enums\AdStatus;
use App\Enums\AnalysisStatus;
use App\Enums\AnalysisType;
use App\Enums\ArticleFrequency;
use App\Enums\AutonomyLevel;
use App\Enums\BrandAssetKind;
use App\Enums\InsightKind;
use App\Enums\InsightStatus;
use App\Enums\OrganizationRole;
use App\Enums\RecommendationKind;
use App\Enums\RecommendationStatus;
use App\Enums\RedditScanFrequency;
use App\Enums\ReviewFrequency;
use App\Enums\SocialPostFrequency;
use App\Models\Concerns\HasSlug;
use App\Support\Media\StoresMediaInterface;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One product to promote. Everything the Sales agent touches hangs off this.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $slug
 * @property string $url
 * @property string|null $github_token
 * @property array<string, mixed>|null $knowledge_base
 * @property bool $knowledge_base_edited_by_user
 * @property array{colors: array<int, string>, fonts: array<int, string>}|null $brand_style
 * @property array{styles?: array<int, string>, voice_mode?: string, voice_id?: string|null, captions?: bool}|null $video_preferences
 * @property string|null $default_language
 * @property list<string>|null $launch_tags
 * @property list<array{name: string, text: string, max_characters: int}>|null $launch_kit
 * @property int|null $launch_kit_run_id
 * @property-read AgentRun|null $launchKitRun
 * @property string|null $prompt_instructions
 * @property string|null $linkedin_prompt_instructions
 * @property AutonomyLevel $email_autonomy_level
 * @property bool $email_enabled
 * @property AutonomyLevel $linkedin_autonomy_level
 * @property int|null $daily_lead_limit
 * @property int|null $lead_limit
 * @property SocialPostFrequency $linkedin_post_frequency
 * @property Carbon|null $linkedin_next_post_at
 * @property RedditScanFrequency $reddit_scan_frequency
 * @property Carbon|null $reddit_next_scan_at
 * @property ArticleFrequency $article_frequency
 * @property Carbon|null $article_next_at
 * @property SocialPostFrequency $x_post_frequency
 * @property Carbon|null $x_next_post_at
 * @property SocialPostFrequency $bluesky_post_frequency
 * @property Carbon|null $bluesky_next_post_at
 * @property AutonomyLevel $bluesky_autonomy_level
 * @property AutonomyLevel $ads_autonomy_level
 * @property ReviewFrequency $ads_review_frequency
 * @property Carbon|null $ads_review_next_at
 * @property ReviewFrequency $outreach_review_frequency
 * @property Carbon|null $outreach_review_next_at
 * @property bool $ads_enabled
 * @property int $ads_monthly_budget_micros
 * @property string|null $ads_currency
 * @property string|null $x_prompt_instructions
 * @property string|null $bluesky_prompt_instructions
 * @property SocialPostFrequency $instagram_post_frequency
 * @property Carbon|null $instagram_next_post_at
 * @property AutonomyLevel $instagram_autonomy_level
 * @property string|null $instagram_prompt_instructions
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['organization_id', 'name', 'slug', 'url', 'github_token', 'knowledge_base', 'knowledge_base_edited_by_user', 'brand_style', 'video_preferences', 'default_language', 'prompt_instructions', 'linkedin_prompt_instructions', 'email_autonomy_level', 'email_enabled', 'linkedin_autonomy_level', 'daily_lead_limit', 'lead_limit', 'linkedin_post_frequency', 'linkedin_next_post_at', 'reddit_scan_frequency', 'reddit_next_scan_at', 'article_frequency', 'article_next_at', 'x_post_frequency', 'x_next_post_at', 'bluesky_post_frequency', 'bluesky_next_post_at', 'bluesky_autonomy_level', 'ads_autonomy_level', 'ads_enabled', 'ads_monthly_budget_micros', 'ads_currency', 'x_prompt_instructions', 'bluesky_prompt_instructions', 'instagram_post_frequency', 'instagram_next_post_at', 'instagram_autonomy_level', 'instagram_prompt_instructions', 'launch_tags', 'launch_kit', 'launch_kit_run_id', 'ads_review_frequency', 'ads_review_next_at', 'outreach_review_frequency', 'outreach_review_next_at'])]
#[Hidden(['github_token'])]
class Project extends Model implements HasMedia, StoresMediaInterface
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, InteractsWithMedia;

    use HasSlug {
        HasSlug::slugExists as private slugTakenInDatabase;
    }

    /**
     * The project's visual identity library: its logo, its official
     * illustrations, examples of its visual style, every one an image the
     * user holds the rights to. Each carries its `kind` (`BrandAssetKind`)
     * and a `description` in its custom properties. The image generator gets
     * them as references, the source of truth for how the brand looks, so it
     * reuses rather than invents. Screenshots of the product are the
     * exception: only the videos show them (`videoAssets()`).
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('brand_assets');
    }

    /**
     * @return Collection<int, Media>
     */
    public function brandAssets(BrandAssetKind $kind): Collection
    {
        return $this->getMedia('brand_assets', ['kind' => $kind->value])->values();
    }

    public function logo(): ?Media
    {
        return $this->brandAssets(BrandAssetKind::Logo)->first();
    }

    /**
     * What `ImageGenerator` draws from: the logo, the latest style examples,
     * and the illustrations picked for this image. At most `$perKind`
     * examples and illustrations each: with the logo, seven references,
     * within what every image provider takes.
     *
     * @param  array<int, int>  $illustrationIds
     * @return array<int, Media>
     */
    public function imageReferences(array $illustrationIds = [], int $perKind = 3): array
    {
        $illustrations = $this->brandAssets(BrandAssetKind::Illustration)
            ->filter(fn (Media $media): bool => in_array($media->id, $illustrationIds, true))
            ->take($perKind);

        return collect([$this->logo()])
            ->filter()
            ->concat($this->brandAssets(BrandAssetKind::Example)->sortByDesc('id')->take($perKind))
            ->concat($illustrations)
            ->values()
            ->all();
    }

    /**
     * What a video composition can show, by the name it calls it: the latest
     * screenshots as `screen-{id}`, at most `$screenshots` of them since a
     * model reads each one, and the logo as `logo`. Given a composition, the
     * screenshots it already films too, however many were added since.
     *
     * @return array<string, Media>
     */
    public function videoAssets(int $screenshots = 6, ?string $composition = null): array
    {
        preg_match_all('/screen-(\d+)/', (string) $composition, $filmed);

        $all = $this->brandAssets(BrandAssetKind::Screenshot)->sortByDesc('id');
        $assets = $all->take($screenshots)
            ->merge($all->whereIn('id', array_map('intval', $filmed[1])))
            ->keyBy(fn (Media $media): string => "screen-{$media->id}")
            ->all();

        if ($logo = $this->logo()) {
            $assets['logo'] = $logo;
        }

        // A row whose file is gone would stop the render: the video does without it.
        return array_filter($assets, fn (Media $media): bool => Storage::disk($media->disk)->exists($media->getPathRelativeToRoot()));
    }

    public function mediaOrganizationId(): int
    {
        return $this->organization_id;
    }

    public function mediaFeature(): string
    {
        return 'branding';
    }

    /**
     * Top-level `/app/...` path segments registered outside the
     * `{project:slug}` route group (`routes/app.php`) - a project slugged to
     * match one of these would be indistinguishable from that literal route.
     * Treating them as taken routes the normal `-2`/`-3` suffix around the
     * collision instead of needing a second validation path.
     *
     * @var list<string>
     */
    private const RESERVED_SLUGS = ['projects', 'organizations', 'app-settings', 'account', 'setup', 'invitations', 'oauth', 'video'];

    /**
     * What a new project starts with in its writing instructions.
     *
     * Dash punctuation is one of the cheapest tells that a machine wrote a
     * sentence, and everything this product sends is supposed to read as though
     * a person typed it. It lives in the box the user can see and edit rather
     * than buried in a prompt, because it is a style choice and not a law.
     */
    public const DEFAULT_INSTRUCTIONS = 'Never use dash punctuation: no em dash, no en dash, and no hyphen standing in for one. Use a comma, a colon, a full stop, or start a new sentence. Hyphens inside words are fine.';

    /**
     * On the model rather than as a column default, so a project that was just
     * created carries it in memory too. A database default is invisible until
     * the row is read back, and an agent built from the instance returned by
     * `create()` would have been given nothing.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'ads_review_frequency' => 'weekly',
        'outreach_review_frequency' => 'weekly',
        'prompt_instructions' => self::DEFAULT_INSTRUCTIONS,
        'email_enabled' => true,
        'ads_enabled' => true,
    ];

    /**
     * The projects a user may see. Access follows the organization until
     * per-project grants get a screen of their own.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        // Owner and Admin see every project in an organization they hold
        // that role in; `member` needs an explicit grant on `project_user`
        // for each one. `ProjectPolicy::view()` enforces the same split on a
        // single project, so a listing here never surfaces something the
        // switcher would then 404 on.
        $unrestrictedOrganizationIds = $user->organizations()
            ->wherePivotIn('role', [OrganizationRole::Owner->value, OrganizationRole::Admin->value])
            ->pluck('organizations.id');

        $query->where(fn (Builder $query) => $query
            ->whereIn('organization_id', $unrestrictedOrganizationIds)
            ->orWhereHas('users', fn (Builder $members) => $members->whereKey($user->id)));
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Everyone `ProjectPolicy::view()` lets in: every Owner/Admin of this
     * project's organization (implicit access, no `project_user` row for
     * them) plus anyone with an explicit grant via `users()`. A project
     * notification (a drafted post, a paused mailbox) must go to this, never
     * to `users` alone - a single-owner organization has nobody in
     * `project_user` at all, so `users` is silently empty for the one person
     * who can actually see the project.
     *
     * @return Collection<int, User>
     */
    public function notifiableUsers(): Collection
    {
        $unrestricted = $this->organization->users()
            ->wherePivotIn('role', [OrganizationRole::Owner->value, OrganizationRole::Admin->value])
            ->get();

        return $unrestricted->merge($this->users)->unique('id')->values();
    }

    /**
     * @return HasMany<TargetProfile, $this>
     */
    public function targetProfiles(): HasMany
    {
        return $this->hasMany(TargetProfile::class);
    }

    /**
     * This project's launch checklist, one row per venue.
     *
     * @return HasMany<LaunchItem, $this>
     */
    public function launchItems(): HasMany
    {
        return $this->hasMany(LaunchItem::class);
    }

    /**
     * The run writing the listing kit, or the last one that did.
     *
     * @return BelongsTo<AgentRun, $this>
     */
    public function launchKitRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'launch_kit_run_id');
    }

    /**
     * What the product is, for picking its launch venues: the tags the user
     * ticked, or else the website analysis's guess, with `dev` added when a
     * repository is linked. Plain software before any analysis.
     *
     * @return list<string>
     */
    public function launchTags(): array
    {
        if ($this->launch_tags !== null) {
            return $this->launch_tags;
        }

        $guessed = $this->knowledge_base['launch_tags'] ?? ['software'];

        if (! empty($this->knowledge_base['repositories'])) {
            $guessed[] = 'dev';
        }

        return array_values(array_unique(array_intersect($guessed, array_keys(LaunchVenue::TAGS))));
    }

    /**
     * The repositories behind the product. A front end and an API are two
     * rows describing one project.
     *
     * @return HasMany<CodeRepository, $this>
     */
    public function codeRepositories(): HasMany
    {
        return $this->hasMany(CodeRepository::class);
    }

    /**
     * @return HasMany<ProjectAnalysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(ProjectAnalysis::class);
    }

    /** @return HasMany<ProjectAnalysis, $this> */
    public function websiteAnalyses(): HasMany
    {
        return $this->analyses()->where('type', AnalysisType::Website);
    }

    public function hasProductDescription(): bool
    {
        return filled($this->knowledge_base['what_it_does'] ?? null);
    }

    public function emailVoiceSuggestion(): ?string
    {
        $summary = $this->websiteAnalyses()
            ->whereIn('status', [AnalysisStatus::Succeeded, AnalysisStatus::Partial])
            ->where('summary->email_voice_site', $this->url)
            ->latest('id')
            ->value('summary');
        $suggestion = $summary['email_voice_suggestion'] ?? null;

        return is_string($suggestion) && filled($suggestion) ? mb_substr(mb_trim($suggestion), 0, 2000) : null;
    }

    /**
     * What the site already covers, from the latest website reading: what
     * an article must not repeat.
     *
     * @return Collection<int, array{url: string, title: string}>
     */
    public function sitePages(): Collection
    {
        $raw = $this->websiteAnalyses()->latest('id')->value('raw');

        return collect(is_array($raw['pages'] ?? null) ? $raw['pages'] : [])
            ->filter(fn (mixed $page): bool => is_array($page) && isset($page['url']))
            ->map(fn (array $page): array => ['url' => (string) $page['url'], 'title' => (string) ($page['title'] ?? '')])
            ->values();
    }

    /**
     * The most recent run, which is what the project page reports on. A
     * failed one is the only place the user learns the site could not be read.
     *
     * @return HasOne<ProjectAnalysis, $this>
     */
    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(ProjectAnalysis::class)->latestOfMany();
    }

    /**
     * @return HasMany<Company, $this>
     */
    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    /**
     * @return HasMany<Lead, $this>
     */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /**
     * Mailboxes this project may send through. Owned by the organization and
     * granted here, so a new project starts unable to send until one is
     * attached on purpose.
     *
     * @return BelongsToMany<EmailAccount, $this>
     */
    public function emailAccounts(): BelongsToMany
    {
        return $this->belongsToMany(EmailAccount::class)->withTimestamps();
    }

    /**
     * @return HasMany<Campaign, $this>
     */
    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /**
     * The LinkedIn, Bluesky and Instagram accounts this project may post through. Owned
     * by the organization and granted here, same reasoning as
     * `emailAccounts()`.
     *
     * @return BelongsToMany<SocialAccount, $this>
     */
    public function socialAccounts(): BelongsToMany
    {
        return $this->belongsToMany(SocialAccount::class)->withTimestamps();
    }

    /**
     * @return HasMany<AdAccount, $this>
     */
    public function adAccounts(): HasMany
    {
        return $this->hasMany(AdAccount::class);
    }

    /**
     * The accounts the ads budget may be spent on: connected, switched on,
     * and billed in the budget's currency.
     *
     * @return HasMany<AdAccount, $this>
     */
    public function usableAdAccounts(): HasMany
    {
        return $this->adAccounts()
            ->where('status', AdAccountStatus::Active)
            ->where('enabled', true)
            ->where('currency', $this->ads_currency);
    }

    /**
     * Whose scheduled review of this kind is owed today.
     *
     * @param  Builder<Project>  $query
     * @param  'ads'|'outreach'  $review
     */
    #[Scope]
    protected function dueForReview(Builder $query, string $review): void
    {
        $query->where("{$review}_review_frequency", '!=', ReviewFrequency::Off->value)
            ->where(fn (Builder $due) => $due
                ->whereNull("{$review}_review_next_at")
                ->orWhere("{$review}_review_next_at", '<=', now()));
    }

    /**
     * Whether Eveil may run ads: the channel switched on, a budget, and
     * somewhere to spend it.
     */
    public function runsAds(): bool
    {
        return $this->ads_enabled && $this->ads_monthly_budget_micros > 0 && $this->usableAdAccounts()->exists();
    }

    /**
     * Spent on ads since the first of the month, every account billed in the
     * budget's currency together, switched on or not, in micros. Another
     * currency's spend is not this budget's: its campaigns are paused
     * (`EnforceAdBudget`), and its amounts would be read in the wrong unit.
     * The month is the instance's: accounts can sit in different time zones,
     * the budget has one.
     */
    public function adsSpentThisMonthMicros(): int
    {
        return (int) AdMetric::query()
            ->whereIn('ad_id', Ad::query()->whereIn('ad_campaign_id', AdCampaign::query()->whereIn('ad_account_id', $this->budgetAdAccountIds())->select('id'))->select('id'))
            ->where('date', '>=', now()->startOfMonth()->toDateString())
            ->sum('cost_micros');
    }

    /**
     * The accounts whose spend counts against the budget: those billed in
     * its currency.
     *
     * @return HasMany<AdAccount, $this>
     */
    private function budgetAdAccountIds(): HasMany
    {
        return $this->adAccounts()->where('currency', $this->ads_currency)->select('id');
    }

    /**
     * What every campaign running now would spend in a day, every account
     * billed in the budget's currency together.
     */
    public function adsActiveDailyBudgetMicros(): int
    {
        return (int) AdCampaign::query()
            ->whereIn('ad_account_id', $this->budgetAdAccountIds())
            ->where('status', AdStatus::Active)
            ->sum('daily_budget_micros');
    }

    /**
     * @return HasMany<AdDecision, $this>
     */
    public function adDecisions(): HasMany
    {
        return $this->hasMany(AdDecision::class);
    }

    /**
     * @return HasMany<SocialPost, $this>
     */
    public function socialPosts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /**
     * @return HasMany<RedditReply, $this>
     */
    public function redditReplies(): HasMany
    {
        return $this->hasMany(RedditReply::class);
    }

    /**
     * Everything in the Insights feed, the recommendations included.
     *
     * @return HasMany<Insight, $this>
     */
    public function insights(): HasMany
    {
        return $this->hasMany(Insight::class);
    }

    /**
     * @return HasMany<AgentRun, $this>
     */
    public function agentRuns(): HasMany
    {
        return $this->hasMany(AgentRun::class);
    }

    /**
     * The questions the reading of the site left open, in one shape whatever
     * the analysis that wrote them: `key` is the identity, `answer` is null
     * until the user types one.
     *
     * Normalised here rather than at each screen because an earlier analysis
     * stored them as plain sentences, and a page reading `question` on a
     * string gets nothing with no error to say why.
     *
     * @return list<array{key: string, question: string, answer: string|null}>
     */
    public function openQuestions(): array
    {
        $gaps = $this->knowledge_base['gaps'] ?? [];

        if (! is_array($gaps)) {
            return [];
        }

        return array_values(collect($gaps)
            ->map(function (mixed $gap, int|string $index): ?array {
                if (is_string($gap)) {
                    return ['key' => 'q'.$index, 'question' => $gap, 'answer' => null];
                }

                if (! is_array($gap) || ! isset($gap['key'], $gap['question'])) {
                    return null;
                }

                return [
                    'key' => (string) $gap['key'],
                    'question' => (string) $gap['question'],
                    'answer' => is_string($gap['answer'] ?? null) && $gap['answer'] !== '' ? $gap['answer'] : null,
                ];
            })
            ->filter()
            ->all());
    }

    /**
     * Every recommendation ever proposed, in the shape the API, Evie's tools
     * and the Dashboard card read: the `insights` rows of the two recommendation
     * kinds, keyed by `key` (their `source_ref`), with the status in the
     * recommendation vocabulary.
     *
     * @return list<array{key: string, idea: string, evidence: string, impact: mixed, effort: mixed, status: string, kind: string}>
     */
    public function recommendations(): array
    {
        return array_values($this->insights()
            ->whereIn('kind', InsightKind::recommendations())
            ->oldest('id')
            ->get()
            ->map(fn (Insight $idea): array => [
                'key' => $idea->source_ref,
                'idea' => $idea->title,
                'evidence' => $idea->angle,
                'impact' => $idea->details['impact'] ?? null,
                'effort' => $idea->details['effort'] ?? null,
                'status' => RecommendationStatus::fromInsightStatus($idea->status)->value,
                'kind' => $idea->kind->value,
            ])
            ->all());
    }

    /**
     * The ones still waiting on a decision: what the Dashboard card and
     * `GetKnowledgeBase` show. A `done` or `archived` idea has already been
     * decided and stays out of both.
     *
     * @return list<array<string, mixed>>
     */
    public function openRecommendations(): array
    {
        return array_values(array_filter(
            $this->recommendations(),
            fn (array $r): bool => $r['status'] === RecommendationStatus::Proposed->value,
        ));
    }

    /**
     * Brings the knowledge base's key features up to date with the missing
     * features marked done. Nothing to do before the first reading.
     */
    public function syncBuiltFeatures(): void
    {
        if ($this->knowledge_base === null) {
            return;
        }

        $this->update(['knowledge_base' => [
            ...$this->knowledge_base,
            'key_features' => $this->withBuiltFeatures($this->knowledge_base['key_features'] ?? []),
        ]]);
    }

    /**
     * The key features, plus every missing feature the user marked done: it
     * is built now, and the writers and the Reddit triage read the portrait
     * to know what the product does. Applied when a feature is marked done
     * and again on every re-reading of the site, which rewrites the list
     * from the site alone and would otherwise drop it.
     *
     * @param  array<int, mixed>  $keyFeatures
     * @return list<string>
     */
    public function withBuiltFeatures(array $keyFeatures): array
    {
        $features = array_values(array_filter($keyFeatures, fn (mixed $feature): bool => is_string($feature) && trim($feature) !== ''));
        $known = array_map(mb_strtolower(...), $features);

        foreach ($this->insights()->where('kind', InsightKind::Feature)->where('status', InsightStatus::Used)->oldest('updated_at')->pluck('title') as $built) {
            if (! in_array(mb_strtolower($built), $known, true)) {
                $features[] = $built;
                $known[] = mb_strtolower($built);
            }
        }

        return $features;
    }

    /**
     * A fresh reading's own recommendations of one kind replace the open ones
     * of that kind. A `done` or `archived` one is never rewritten or proposed
     * again (ADR-032's "archived never comes back"). An open one the reading
     * proposes again keeps its row, so it stays read if it was. Shared by the
     * full website analysis, the recommendations-only re-read
     * (`App\Actions\RefreshAcquisitionIdeas`) and the feature-gap pass
     * (`App\Actions\FindFeatureGaps`): each touches only its own kind, and
     * only what that writer itself proposed. A feature idea the Reddit scan
     * noted, or one Evie added, is not a re-analysis's to drop.
     */
    public function replaceOpenRecommendations(mixed $recommendations, RecommendationKind $kind): void
    {
        $source = $kind === RecommendationKind::Feature ? 'competitors' : 'website';
        $existing = $this->insights()->where('kind', $kind->toInsightKind())->get()->keyBy('source_ref');

        $fresh = collect(is_array($recommendations) ? $recommendations : [])
            ->filter(fn (mixed $r): bool => is_array($r) && isset($r['key'], $r['idea'], $r['evidence'], $r['impact'], $r['effort']))
            ->keyBy(fn (array $r): string => (string) $r['key']);

        foreach ($fresh as $key => $r) {
            /** @var Insight|null $idea */
            $idea = $existing->get($key);

            if ($idea !== null && $idea->status !== InsightStatus::Open) {
                continue;
            }

            $this->insights()->updateOrCreate(['kind' => $kind->toInsightKind(), 'source_ref' => (string) $key], [
                'source' => $source,
                'title' => (string) $r['idea'],
                'angle' => (string) $r['evidence'],
                // Reddit threads asking for the same feature joined it
                // (`NoteFeatureIdeas`): a re-reading keeps them.
                'details' => array_filter([
                    'impact' => (string) $r['impact'],
                    'effort' => (string) $r['effort'],
                    'threads' => $idea?->details['threads'] ?? null,
                ]),
                'status' => InsightStatus::Open,
            ]);
        }

        // Nor does a re-reading that no longer proposes a feature drop it
        // while people on Reddit still ask for it.
        $this->insights()
            ->where('kind', $kind->toInsightKind())
            ->where('source', $source)
            ->where('status', InsightStatus::Open)
            ->whereNotIn('source_ref', $fresh->keys()->map(fn (int|string $key): string => (string) $key)->all())
            ->whereNull('details->threads')
            ->delete();
    }

    /**
     * Whether today's new leads have already reached the daily cap. Counted
     * against every lead on the project, whatever found it: the setting says
     * "how many new people today", not "how many the scheduler added".
     */
    public function hasReachedDailyLeadLimit(): bool
    {
        return $this->daily_lead_limit !== null
            && $this->leads()->whereDate('discovered_at', today())->count() >= $this->daily_lead_limit;
    }

    /**
     * Whether the project has ever discovered as many leads as it is allowed,
     * ever. Unlike the daily cap this never resets: once true, continuous
     * discovery stops for this project until the limit is raised.
     */
    public function hasReachedLeadLimit(): bool
    {
        return $this->lead_limit !== null && $this->leads()->count() >= $this->lead_limit;
    }

    /**
     * Whether a token is stored, without exposing it: `github_token` is
     * `#[Hidden]` so the front end never gets the value back to tell.
     */
    public function hasGithubToken(): bool
    {
        return $this->github_token !== null;
    }

    protected function slugExists(string $slug): bool
    {
        return in_array($slug, self::RESERVED_SLUGS, true) || $this->slugTakenInDatabase($slug);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'knowledge_base' => 'array',
            'knowledge_base_edited_by_user' => 'boolean',
            'brand_style' => 'array',
            'video_preferences' => 'array',
            'launch_tags' => 'array',
            'launch_kit' => 'array',
            'email_autonomy_level' => AutonomyLevel::class,
            'email_enabled' => 'boolean',
            'linkedin_autonomy_level' => AutonomyLevel::class,
            'github_token' => EncryptedCredential::class,
            'linkedin_post_frequency' => SocialPostFrequency::class,
            'linkedin_next_post_at' => 'datetime',
            'reddit_scan_frequency' => RedditScanFrequency::class,
            'reddit_next_scan_at' => 'datetime',
            'article_frequency' => ArticleFrequency::class,
            'article_next_at' => 'datetime',
            'x_post_frequency' => SocialPostFrequency::class,
            'x_next_post_at' => 'datetime',
            'bluesky_post_frequency' => SocialPostFrequency::class,
            'bluesky_next_post_at' => 'datetime',
            'bluesky_autonomy_level' => AutonomyLevel::class,
            'instagram_post_frequency' => SocialPostFrequency::class,
            'instagram_next_post_at' => 'datetime',
            'instagram_autonomy_level' => AutonomyLevel::class,
            'ads_autonomy_level' => AutonomyLevel::class,
            'ads_review_frequency' => ReviewFrequency::class,
            'ads_review_next_at' => 'datetime',
            'outreach_review_frequency' => ReviewFrequency::class,
            'outreach_review_next_at' => 'datetime',
            'ads_enabled' => 'boolean',
            'ads_monthly_budget_micros' => 'integer',
        ];
    }
}
