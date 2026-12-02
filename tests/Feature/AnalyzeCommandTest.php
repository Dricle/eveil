<?php

use App\Actions\AnalyzeWebsite;
use App\Ai\Agents\WebsiteAnalyst;
use App\Enums\AnalysisStatus;
use App\Enums\ArticleFrequency;
use App\Enums\BrandAssetKind;
use App\Enums\InsightStatus;
use App\Enums\RedditScanFrequency;
use App\Enums\SocialPostFrequency;
use App\Models\AgentRun;
use App\Models\Insight;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectAnalysis;
use App\Services\Video\SiteCapture;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

function knowledgeBase(): array
{
    return [
        'what_it_does' => 'Sells widgets to small factories.',
        'who_it_is_for' => 'Operations managers in manufacturing.',
        'value_proposition' => 'Cheaper widgets, next-day delivery.',
        'positioning' => 'The affordable alternative to industrial suppliers.',
        'key_features' => ['Next-day delivery', 'Bulk pricing'],
        'pricing_model' => 'Per unit, volume discounts.',
        'competitors' => [],
        'proof_points' => ['300 factories served'],
        'language' => 'fr',
        'confidence' => 80,
        'gaps' => [['key' => 'minimum_order_size', 'question' => 'Is there a minimum order size?']],
        'recommendations' => [],
    ];
}

function fakeSite(): void
{
    app(Settings::class)->set('crawl.delay_ms', 0);

    Http::fake([
        '*/robots.txt' => Http::response('', 404),
        'https://acme.test/' => Http::response(
            '<!doctype html><html lang="fr"><head><title>Acme</title><meta name="theme-color" content="#0a7"></head>'
            .'<body><p>Acme vend des widgets.</p><a href="/about">A propos</a></body></html>'
        ),
        'https://acme.test/about' => Http::response(
            '<!doctype html><html lang="fr"><head><title>A propos</title></head>'
            .'<body><p>Fondee a Namur en 2019.</p></body></html>'
        ),
    ]);
}

it('creates the project, builds the knowledge base and records the run', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    $project = Project::sole();

    expect($project->name)->toBe('acme.test')
        ->and($project->url)->toBe('https://acme.test/')
        ->and($project->knowledge_base['what_it_does'])->toBe('Sells widgets to small factories.')
        ->and($project->default_language)->toBe('fr')
        ->and(ProjectAnalysis::sole()->status)->toBe(AnalysisStatus::Succeeded)
        ->and(AgentRun::sole()->project_id)->toBe($project->id);
});

it('makes the site voice available as a suggestion without changing the saved voice', function () {
    fakeSite();
    WebsiteAnalyst::fake([[...knowledgeBase(), 'email_voice_suggestion' => 'Vouvoyez. Parlez de livraison.']]);
    $project = Project::factory()->create(['url' => 'https://acme.test/', 'prompt_instructions' => null]);

    app(AnalyzeWebsite::class)->handle($project);

    expect($project->fresh()->emailVoiceSuggestion())->toBe('Vouvoyez. Parlez de livraison.')
        ->and($project->fresh()->prompt_instructions)->toBeNull()
        ->and($project->fresh()->knowledge_base)->not->toHaveKey('email_voice_suggestion');
});

it('keeps the homepage\'s colours and fonts for the videos, from the page the crawl already read', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    expect(Project::sole()->brand_style)->toEqual(['colors' => ['#00aa77'], 'fonts' => []])
        ->and(Http::recorded(fn (Request $request): bool => $request->url() === 'https://acme.test/'))->toHaveCount(1);
});

function pngOf(int $size): string
{
    $image = imagecreatetruecolor($size, $size);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

it('adds the site\'s logo and sharing image to the visual identity, never over the user\'s own', function () {
    Storage::fake();
    app(Settings::class)->set('crawl.delay_ms', 0);
    Http::fake([
        '*/robots.txt' => Http::response('', 404),
        'https://acme.test/' => Http::response('<html lang="fr"><head><title>Acme</title><meta property="og:image" content="https://cdn.acme.test/share.jpg"><link rel="apple-touch-icon" href="/touch.png"></head>'
            .'<body><img src="/tiny-logo.png" alt="Acme logo"><img src="/img/brand-logo.png"><p>'.str_repeat('Acme vend des widgets. ', 40).'</p></body></html>'),
        // Too small to be a logo: the next candidate is taken.
        'https://acme.test/tiny-logo.png' => Http::response(pngOf(16)),
        'https://acme.test/img/brand-logo.png' => Http::response(pngOf(200)),
        'https://cdn.acme.test/share.jpg' => Http::response(pngOf(600)),
    ]);
    WebsiteAnalyst::fake([knowledgeBase(), knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    $project = Project::sole();
    $logo = $project->brandAssets(BrandAssetKind::Logo)->sole();

    expect($logo->getCustomProperty('source'))->toBe('site')
        ->and(getimagesizefromstring((string) stream_get_contents($logo->stream()))[0])->toBe(200)
        ->and($project->brandAssets(BrandAssetKind::Example)->sole()->getCustomProperty('description'))->toBe('Your site\'s sharing image');

    $logo->delete();
    $project->addMediaFromString(pngOf(100))->usingFileName('mine.png')->withCustomProperties(['kind' => BrandAssetKind::Logo->value])->toMediaCollection('brand_assets');

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test', '--fresh' => true])->assertSuccessful();

    expect($project->fresh()->brandAssets(BrandAssetKind::Logo)->sole()->file_name)->toBe('mine.png')
        ->and($project->fresh()->brandAssets(BrandAssetKind::Example))->toHaveCount(1);
});

it('photographs the site when the project has no screenshots, and draws an SVG-only logo', function () {
    Storage::fake();
    app(Settings::class)->set('crawl.delay_ms', 0);
    Http::fake([
        '*/robots.txt' => Http::response('', 404),
        'https://acme.test/' => Http::response('<html lang="fr"><head><title>Acme</title><link rel="icon" href="/icon.svg" type="image/svg+xml"></head><body><p>'.str_repeat('Acme vend des widgets. ', 40).'</p></body></html>'),
    ]);
    $this->mock(SiteCapture::class, fn (MockInterface $mock) => $mock->shouldReceive('capture')->once()->with('https://acme.test/', 'https://acme.test/icon.svg')->andReturn([
        'shots' => [['bytes' => pngOf(300), 'view' => 'desktop, top of the page'], ['bytes' => pngOf(300), 'view' => 'phone, top of the page']],
        'logo' => pngOf(512),
    ]));
    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    $project = Project::sole();

    expect($project->brandAssets(BrandAssetKind::Screenshot)->map->getCustomProperty('description')->all())
        ->toBe(['The acme.test homepage, desktop, top of the page', 'The acme.test homepage, phone, top of the page'])
        ->and(getimagesizefromstring((string) stream_get_contents($project->brandAssets(BrandAssetKind::Logo)->sole()->stream()))[0])->toBe(512);
});

it('leaves the browser closed when the project already has its screenshots and logo', function () {
    Storage::fake();
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase(), knowledgeBase()]);
    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();
    $project = Project::sole();

    foreach ([BrandAssetKind::Screenshot, BrandAssetKind::Logo] as $kind) {
        $project->addMediaFromString(pngOf(100))->usingFileName("{$kind->value}.png")->withCustomProperties(['kind' => $kind->value])->toMediaCollection('brand_assets');
    }

    $this->mock(SiteCapture::class, fn (MockInterface $mock) => $mock->shouldNotReceive('capture'));

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test', '--fresh' => true])->assertSuccessful();

    expect($project->fresh()->brandAssets(BrandAssetKind::Screenshot))->toHaveCount(1);
});

it('creates the implicit organization on a fresh install', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    // Self-hosted single-user still gets an organization, so there is
    // one code path rather than two.
    expect(Organization::sole()->slug)->toBe('default')
        ->and(Project::sole()->organization_id)->toBe(Organization::sole()->id);
});

it('records which pages were read', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    expect(ProjectAnalysis::sole()->raw['pages'])->toHaveCount(2);
});

it('refuses to rebuild an existing knowledge base without --fresh', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();
    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    expect(ProjectAnalysis::count())->toBe(1)
        ->and(Project::count())->toBe(1);
});

it('never overwrites a knowledge base the user edited', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase(), knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    Project::sole()->update([
        'knowledge_base' => ['what_it_does' => 'Corrected by hand.'],
        'knowledge_base_edited_by_user' => true,
    ]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test', '--fresh' => true])->assertSuccessful();

    // Story 3.2: the user corrected us once and should not have to again. The
    // analysis is still recorded, it just does not clobber their edit.
    expect(Project::sole()->knowledge_base['what_it_does'])->toBe('Corrected by hand.')
        ->and(ProjectAnalysis::count())->toBe(2);
});

it('still builds a portrait when part of the site will not open', function () {
    app(Settings::class)->set('crawl.delay_ms', 0);

    Http::fake([
        '*/robots.txt' => Http::response('', 404),
        'https://acme.test/' => Http::response(
            '<!doctype html><html lang="fr"><head><title>Acme</title><meta name="theme-color" content="#0a7"></head>'
            .'<body><p>Acme vend des widgets.</p><a href="/about">A propos</a></body></html>'
        ),
        'https://acme.test/about' => Http::response('', 404),
    ]);

    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    // A lost page costs a slice of the site, never the run, and the status
    // says the portrait was written from part of it.
    expect(Project::sole()->knowledge_base['what_it_does'])->toBe('Sells widgets to small factories.')
        ->and(ProjectAnalysis::sole()->status)->toBe(AnalysisStatus::Partial)
        ->and(ProjectAnalysis::sole()->failures)->toBe([
            ['url' => 'https://acme.test/about', 'reason' => 'The server answered 404.'],
        ]);
});

it('writes what it has read before the crawl is over', function () {
    app(Settings::class)->set('crawl.delay_ms', 0);

    Http::fake(function ($request) {
        if (str_ends_with($request->url(), '/robots.txt')) {
            return Http::response('', 404);
        }

        if (str_ends_with($request->url(), '/about')) {
            // The homepage is already recorded by the time the second page is
            // fetched: a crawl runs for minutes, and a screen with nothing on
            // it cannot be told from a broken one.
            expect(ProjectAnalysis::sole()->raw['pages'])->toHaveCount(1)
                ->and(ProjectAnalysis::sole()->raw['max_pages'])->toBe(15);

            return Http::response('<html><head><title>A propos</title></head><body>Namur.</body></html>');
        }

        return Http::response(
            '<!doctype html><html lang="fr"><head><title>Acme</title><meta name="theme-color" content="#0a7"></head>'
            .'<body><p>Acme vend des widgets.</p><a href="/about">A propos</a></body></html>'
        );
    });

    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    expect(ProjectAnalysis::sole()->raw['pages'])->toHaveCount(2);
});

it('fails cleanly when nothing can be read', function () {
    app(Settings::class)->set('crawl.delay_ms', 0);
    Http::fake(['*' => Http::response('', 500)]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertFailed();

    // The exact cause, not a list of things it might have been: "the server
    // answered 500" is something the person who owns that site can act on.
    expect(ProjectAnalysis::sole()->status)->toBe(AnalysisStatus::Failed)
        ->and(ProjectAnalysis::sole()->error)->toContain('500')
        ->and(ProjectAnalysis::sole()->failures)->toBe([
            ['url' => 'https://acme.test/', 'reason' => 'The server answered 500.'],
        ]);
});

it('rejects something that is not a url', function () {
    $this->artisan('eveil:analyze', ['url' => 'not-a-url'])->assertFailed();

    expect(Project::count())->toBe(0);
});

it('honours the page limit', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test', '--pages' => 1])->assertSuccessful();

    expect(ProjectAnalysis::sole()->raw['pages'])->toHaveCount(1);
});

it('stops with a readable message when no provider key is configured', function () {
    config()->set('ai.providers.anthropic.key', null);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])
        ->expectsOutputToContain('ANTHROPIC_API_KEY')
        ->assertFailed();

    // Nothing was created: a missing key must not leave a half-built project.
    expect(Project::count())->toBe(0);
});

it('carries recommendations and a linked repo\'s findings through', function () {
    fakeSite();
    WebsiteAnalyst::fake([[...knowledgeBase(), 'recommendations' => [
        ['key' => 'referral_program', 'idea' => 'A referral scheme', 'evidence' => 'No competitor names one either.', 'impact' => 'medium', 'effort' => 'low'],
    ]]]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    expect(Project::sole()->recommendations()[0]['idea'])->toBe('A referral scheme')
        // Rows of their own now, never back in the JSON column.
        ->and(Project::sole()->knowledge_base)->not->toHaveKey('recommendations');
});

it('keeps a linked repo\'s findings across a website re-analysis', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase(), knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    $project = Project::sole();
    $project->update(['knowledge_base' => [
        ...$project->knowledge_base,
        'repositories' => [['code_repository_id' => 1, 'name' => 'acme/widgets', 'tech_stack' => ['PHP']]],
    ]]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test', '--fresh' => true])->assertSuccessful();

    // Not `toBe`: `knowledge_base` is `jsonb` (`.ai/rules/database.md`), and
    // jsonb does not round-trip key order, only content.
    $repositories = $project->fresh()->knowledge_base['repositories'];

    expect($repositories)->toHaveCount(1)
        ->and($repositories[0]['code_repository_id'])->toBe(1)
        ->and($repositories[0]['name'])->toBe('acme/widgets')
        ->and($repositories[0]['tech_stack'])->toBe(['PHP']);
});

it('switches on the channels the first reading recommends, and only those', function () {
    fakeSite();
    WebsiteAnalyst::fake([
        [...knowledgeBase(), 'channel_fit' => [
            ['channel' => 'reddit', 'recommended' => true, 'reason' => 'Factory owners ask for suppliers on r/manufacturing.'],
            ['channel' => 'linkedin', 'recommended' => true, 'reason' => 'Operations managers are on LinkedIn.'],
            ['channel' => 'email', 'recommended' => false, 'reason' => 'Buyers order through marketplaces.'],
        ]],
        [...knowledgeBase(), 'channel_fit' => [
            ['channel' => 'email', 'recommended' => true, 'reason' => 'B2B buyers.'],
        ]],
    ]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    $project = Project::sole();
    expect($project->reddit_scan_frequency)->toBe(RedditScanFrequency::Weekly)
        ->and($project->linkedin_post_frequency)->toBe(SocialPostFrequency::Weekly)
        ->and($project->article_frequency)->toBe(ArticleFrequency::Off)
        ->and($project->email_enabled)->toBeFalse();

    // A later reading updates the reasons, never the switches: by then they
    // are the user's.
    $this->artisan('eveil:analyze', ['url' => 'https://acme.test', '--fresh' => true])->assertSuccessful();

    $project->refresh();
    expect($project->email_enabled)->toBeFalse()
        ->and($project->reddit_scan_frequency)->toBe(RedditScanFrequency::Weekly)
        ->and($project->knowledge_base['channel_fit'][0]['channel'])->toBe('email');
});

it('leaves the channels as they are when the reading recommends none', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();

    $project = Project::sole();
    expect($project->email_enabled)->toBeTrue()
        ->and($project->reddit_scan_frequency)->toBe(RedditScanFrequency::Off);
});

it('leaves alone a channel the user switched while the site was being read', function () {
    fakeSite();
    WebsiteAnalyst::fake([[...knowledgeBase(), 'channel_fit' => [
        ['channel' => 'email', 'recommended' => true, 'reason' => 'B2B buyers.'],
        ['channel' => 'linkedin', 'recommended' => true, 'reason' => 'Operations managers are on LinkedIn.'],
        ['channel' => 'reddit', 'recommended' => true, 'reason' => 'Factory owners ask on r/manufacturing.'],
    ]]]);

    $project = Project::factory()->create(['url' => 'https://acme.test/', 'knowledge_base' => null]);

    // Switched from Settings and from the LinkedIn queue after the job loaded
    // the project, before it wrote anything.
    Project::query()->whereKey($project->id)->update([
        'email_enabled' => false,
        'linkedin_post_frequency' => SocialPostFrequency::Daily->value,
    ]);

    app(AnalyzeWebsite::class)->handle($project);

    $project->refresh();
    expect($project->email_enabled)->toBeFalse()
        ->and($project->linkedin_post_frequency)->toBe(SocialPostFrequency::Daily)
        ->and($project->reddit_scan_frequency)->toBe(RedditScanFrequency::Weekly);
});

it('keeps a missing feature marked done among the key features when it reads the site again', function () {
    fakeSite();
    WebsiteAnalyst::fake([knowledgeBase(), knowledgeBase()]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test'])->assertSuccessful();
    Insight::factory()->for(Project::sole())->featureRequest()->create(['title' => 'Export invoices to accounting software', 'status' => InsightStatus::Used]);

    $this->artisan('eveil:analyze', ['url' => 'https://acme.test', '--fresh' => true])->assertSuccessful();

    expect(Project::sole()->knowledge_base['key_features'])->toBe(['Next-day delivery', 'Bulk pricing', 'Export invoices to accounting software']);
});
