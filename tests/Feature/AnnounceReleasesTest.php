<?php

use App\Actions\AnnounceReleases;
use App\Enums\SocialAccountStatus;
use App\Enums\SocialPlatform;
use App\Enums\SocialPostFrequency;
use App\Jobs\GenerateSocialPost;
use App\Models\CodeRepository;
use App\Models\Project;
use App\Models\SocialAccount;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function fakeLatestRelease(int $id): void
{
    Http::swap(new Factory);
    Http::fake(['api.github.com/repos/dricle/app/releases/latest' => Http::response([
        'id' => $id,
        'name' => 'v2.0',
        'tag_name' => 'v2.0',
        'body' => '- Export leads to CSV',
        'html_url' => 'https://github.com/dricle/app/releases/tag/v2.0',
    ])]);
}

it('announces a new release once, on every network the project posts on', function () {
    Queue::fake();
    $project = Project::factory()->create([
        'x_post_frequency' => SocialPostFrequency::Weekly,
        'bluesky_post_frequency' => SocialPostFrequency::Weekly,
        'linkedin_post_frequency' => SocialPostFrequency::Weekly,
    ]);
    SocialAccount::factory()->create(['organization_id' => $project->organization_id, 'status' => SocialAccountStatus::Active])->projects()->attach($project);
    $repo = CodeRepository::factory()->for($project)->create(['url' => 'https://github.com/dricle/app', 'name' => 'app']);

    // First check: a release that predates linking the repo is only recorded.
    fakeLatestRelease(1);
    expect(app(AnnounceReleases::class)->handle())->toBe(0)
        ->and($repo->fresh()->last_release_id)->toBe(1);

    fakeLatestRelease(2);
    expect(app(AnnounceReleases::class)->handle())->toBe(2)
        ->and(app(AnnounceReleases::class)->handle())->toBe(0);

    // X needs no account, Bluesky has one, LinkedIn has none.
    Queue::assertPushed(GenerateSocialPost::class, 2);
    Queue::assertPushed(GenerateSocialPost::class, fn (GenerateSocialPost $job): bool => $job->platform === SocialPlatform::Bluesky
        && str_contains($job->brief, 'Export leads to CSV')
        && str_contains($job->brief, 'releases/tag/v2.0'));
    Queue::assertNotPushed(GenerateSocialPost::class, fn (GenerateSocialPost $job): bool => $job->platform === SocialPlatform::Linkedin);
});

it('leaves a repo without releases alone', function () {
    Queue::fake();
    Http::fake(['api.github.com/*' => Http::response(['message' => 'Not Found'], 404)]);
    $repo = CodeRepository::factory()->for(Project::factory()->create(['x_post_frequency' => SocialPostFrequency::Weekly]))->create();

    expect(app(AnnounceReleases::class)->handle())->toBe(0)
        ->and($repo->fresh()->last_release_id)->toBeNull();
    Queue::assertNothingPushed();
});

/**
 * @param  array<int, array{title: string, login: string, merged_at: string}>  $pulls
 */
function fakeMergedPulls(array $pulls): void
{
    Http::swap(new Factory);
    Http::fake([
        'api.github.com/repos/dricle/app/releases/latest' => Http::response(['message' => 'Not Found'], 404),
        'api.github.com/repos/dricle/app/pulls*' => Http::response(array_map(fn (array $pull): array => [
            'title' => $pull['title'],
            'body' => "Details of {$pull['title']}",
            'user' => ['login' => $pull['login'], 'type' => str_ends_with($pull['login'], '[bot]') ? 'Bot' : 'User'],
            'merged_at' => $pull['merged_at'],
        ], $pulls)),
        'api.github.com/repos/dricle/app' => Http::response(['default_branch' => 'main']),
    ]);
}

it('announces merged pull requests as one digest when the repo has no release', function () {
    Queue::fake();
    $this->freezeSecond();
    $repo = CodeRepository::factory()
        ->for(Project::factory()->create(['x_post_frequency' => SocialPostFrequency::Weekly]))
        ->create(['url' => 'https://github.com/dricle/app', 'name' => 'app']);

    // First check: what was merged before linking is only recorded.
    fakeMergedPulls([['title' => 'Old work', 'login' => 'alice', 'merged_at' => now()->subDays(30)->toIso8601String()]]);
    expect(app(AnnounceReleases::class)->handle())->toBe(0)
        ->and($repo->fresh()->last_merged_pr_at->equalTo(now()->subDays(30)))->toBeTrue();

    // Two by people and a bot bump: below the threshold, nothing moves.
    $pulls = [
        ['title' => 'Bump lodash', 'login' => 'dependabot[bot]', 'merged_at' => now()->subDays(2)->toIso8601String()],
        ['title' => 'Export leads to CSV', 'login' => 'alice', 'merged_at' => now()->subDays(2)->toIso8601String()],
        ['title' => 'Dark mode', 'login' => 'bob', 'merged_at' => now()->subDay()->toIso8601String()],
        ['title' => 'Old work', 'login' => 'alice', 'merged_at' => now()->subDays(30)->toIso8601String()],
    ];
    fakeMergedPulls($pulls);
    expect(app(AnnounceReleases::class)->handle())->toBe(0)
        ->and($repo->fresh()->last_merged_pr_at->equalTo(now()->subDays(30)))->toBeTrue();
    Queue::assertNothingPushed();

    // A third one tips it over: one digest, bots left out, then nothing twice.
    fakeMergedPulls([['title' => 'Faster search', 'login' => 'carol', 'merged_at' => now()->toIso8601String()], ...$pulls]);
    expect(app(AnnounceReleases::class)->handle())->toBe(1)
        ->and(app(AnnounceReleases::class)->handle())->toBe(0);

    Queue::assertPushed(GenerateSocialPost::class, 1);
    Queue::assertPushed(GenerateSocialPost::class, fn (GenerateSocialPost $job): bool => str_contains($job->brief, 'Export leads to CSV')
        && str_contains($job->brief, 'Faster search')
        && ! str_contains($job->brief, 'Bump lodash')
        && ! str_contains($job->brief, 'Old work'));
});

it('sends a small digest once its oldest change has waited a week', function () {
    Queue::fake();
    $this->freezeSecond();
    CodeRepository::factory()
        ->for(Project::factory()->create(['x_post_frequency' => SocialPostFrequency::Weekly]))
        ->create(['url' => 'https://github.com/dricle/app', 'name' => 'app', 'last_merged_pr_at' => now()->subDays(30)]);

    fakeMergedPulls([['title' => 'Export leads to CSV', 'login' => 'alice', 'merged_at' => now()->subDays(7)->toIso8601String()]]);

    expect(app(AnnounceReleases::class)->handle())->toBe(1);
});

it('ignores merged pull requests on a repo that publishes releases', function () {
    Queue::fake();
    $repo = CodeRepository::factory()
        ->for(Project::factory()->create(['x_post_frequency' => SocialPostFrequency::Weekly]))
        ->create(['url' => 'https://github.com/dricle/app', 'name' => 'app', 'last_release_id' => 1]);

    fakeLatestRelease(1);

    expect(app(AnnounceReleases::class)->handle())->toBe(0)
        ->and($repo->fresh()->last_merged_pr_at)->toBeNull();
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/pulls'));
});
