<?php

namespace App\Actions;

use App\Enums\SocialAccountStatus;
use App\Enums\SocialPlatform;
use App\Enums\SocialPostFrequency;
use App\Jobs\GenerateSocialPost;
use App\Models\CodeRepository;
use App\Services\RepoReader;
use Illuminate\Support\Str;

/**
 * A new GitHub release on a linked repo becomes a "we just shipped" draft on
 * every network the project posts on, written from its release notes exactly
 * as if the user had told Evie about it. A draft only: nothing is published,
 * and the user can ask for a video on it like any other.
 *
 * The first check of a repo records its latest release without announcing
 * it, so linking a repo never posts about old news.
 *
 * A repo that has never published a release (work lands as merged pull
 * requests) gets a digest of them instead, with the same first-check rule.
 * Never both: once a repo has a release, its pull requests are ignored.
 */
class AnnounceReleases
{
    private const DIGEST_MIN_PULL_REQUESTS = 3;

    private const DIGEST_MAX_WAIT_DAYS = 7;

    public function __construct(private RepoReader $reader) {}

    /**
     * How many drafts were queued.
     */
    public function handle(): int
    {
        $queued = 0;

        CodeRepository::query()->with('project')->each(function (CodeRepository $codeRepository) use (&$queued): void {
            $release = $this->reader->latestRelease($codeRepository->url, $codeRepository->project->github_token);

            if ($release === null && $codeRepository->last_release_id === null) {
                $queued += $this->announceMergedPullRequests($codeRepository);

                return;
            }

            if ($release === null || $release['id'] === $codeRepository->last_release_id) {
                return;
            }

            $isFirstCheck = $codeRepository->last_release_id === null;

            $codeRepository->update(['last_release_id' => $release['id']]);

            if ($isFirstCheck) {
                return;
            }

            $brief = "We just shipped {$release['name']} ({$codeRepository->name}). Write about what changed for the people using the product, not about the code. Release notes:\n\n"
                .Str::limit($release['notes'], 4000)
                ."\n\n{$release['url']}";

            $queued += $this->dispatch($codeRepository, $brief);
        });

        return $queued;
    }

    /**
     * One digest of everything merged since the last one, sent only once
     * enough has piled up to be worth a post: a draft per merged typo fix
     * would bury the queue. The cursor only moves when a digest is queued,
     * so what is held back is still there on the next daily run.
     */
    private function announceMergedPullRequests(CodeRepository $codeRepository): int
    {
        $pulls = $this->reader->mergedPullRequests($codeRepository->url, $codeRepository->project->github_token);

        if ($pulls === null) {
            return 0;
        }

        $pulls = collect($pulls);
        $cursor = $codeRepository->last_merged_pr_at;

        if ($cursor === null) {
            $codeRepository->update(['last_merged_pr_at' => $pulls->max('merged_at') ?? now()]);

            return 0;
        }

        $pending = $pulls->filter(fn (array $pull): bool => $pull['merged_at']->greaterThan($cursor));
        $byPeople = $pending->reject(fn (array $pull): bool => $this->isBot($pull));

        if ($byPeople->isEmpty()) {
            return 0;
        }

        $waitedLongEnough = $byPeople->min('merged_at')->lessThanOrEqualTo(now()->subDays(self::DIGEST_MAX_WAIT_DAYS));

        if ($byPeople->count() < self::DIGEST_MIN_PULL_REQUESTS && ! $waitedLongEnough) {
            return 0;
        }

        $codeRepository->update(['last_merged_pr_at' => $pending->max('merged_at')]);

        $changes = $byPeople
            ->map(fn (array $pull): string => "- {$pull['title']}\n".Str::limit(trim($pull['body']), 500))
            ->implode("\n\n");

        $brief = "We just shipped these changes to {$codeRepository->name}. Write one post about what changed for the people using the product, not about the code. Leave out chores, dependency bumps and internal refactors. Merged pull requests:\n\n"
            .Str::limit($changes, 4000);

        return $this->dispatch($codeRepository, $brief);
    }

    /**
     * @param  array{author: string, is_bot: bool}  $pull
     */
    private function isBot(array $pull): bool
    {
        $login = mb_strtolower($pull['author']);

        return $pull['is_bot']
            || str_ends_with($login, '[bot]')
            || in_array($login, ['dependabot', 'renovate'], true);
    }

    /**
     * How many drafts were queued: one per network the project posts on.
     */
    private function dispatch(CodeRepository $codeRepository, string $brief): int
    {
        $platforms = $this->platformsOf($codeRepository);

        foreach ($platforms as $platform) {
            GenerateSocialPost::dispatch($codeRepository->project, $platform, $brief);
        }

        return count($platforms);
    }

    /**
     * The networks the project posts on: a cadence set and, where Eveil
     * publishes, a working account, as for the regular cadence.
     *
     * @return array<int, SocialPlatform>
     */
    private function platformsOf(CodeRepository $codeRepository): array
    {
        $project = $codeRepository->project;

        return array_values(array_filter(
            SocialPlatform::cases(),
            fn (SocialPlatform $platform): bool => $project->getAttribute($platform->frequencyColumn()) !== SocialPostFrequency::Off
                && (! $platform->publishesThroughApi() || $project->socialAccounts()
                    ->where('platform', $platform)
                    ->where('status', SocialAccountStatus::Active)
                    ->exists()),
        ));
    }
}
