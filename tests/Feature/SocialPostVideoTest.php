<?php

use App\Actions\DirectSocialPostVideo;
use App\Ai\Agents\SocialPostWriter;
use App\Ai\Agents\VideoCritic;
use App\Ai\Agents\VideoDirector;
use App\Ai\ProviderCredentials;
use App\Ai\Tools\RequestSocialPostVideo;
use App\Enums\AutonomyLevel;
use App\Enums\BrandAssetKind;
use App\Enums\ImageFormat;
use App\Enums\PlatformAppKind;
use App\Enums\SocialPlatform;
use App\Enums\SocialPostStatus;
use App\Enums\VideoStyle;
use App\Enums\VideoVoiceMode;
use App\Jobs\GenerateSocialPost;
use App\Jobs\GenerateSocialPostVideo;
use App\Models\CrawledPage;
use App\Models\Organization;
use App\Models\PlatformApp;
use App\Models\Project;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\Discovery\PageFetcher;
use App\Services\Video\BrandStyle;
use App\Services\Video\SiteCapture;
use App\Services\Video\VideoAudio;
use App\Services\Video\VideoRenderer;
use App\Services\Video\VideoRenderFailed;
use App\Support\CurrentProject;
use App\Support\SocialPostProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Sleep;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Image;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredTextResponse;
use Laravel\Ai\Tools\Request as ToolRequest;
use Mockery\MockInterface;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

// The director reads the project's homepage for its colours and fonts: never
// over the network in a test.
beforeEach(fn () => $this->mock(PageFetcher::class)->shouldReceive('fetch')->andReturnNull()->byDefault());

/**
 * @return array{0: User, 1: Project}
 */
function videoSetup(): array
{
    $user = User::factory()->create();
    $organization = Organization::factory()->create(['composio_api_key' => 'ak_composio-test-key']);
    $organization->users()->attach($user, ['role' => 'owner']);
    $project = Project::factory()->for($organization)->create();

    app(CurrentProject::class)->set($project);

    return [$user, $project];
}

function videoStructured(array $structured): StructuredTextResponse
{
    return new StructuredTextResponse($structured, '{}', new TextUsage(inputTokens: 10, outputTokens: 5), new Meta('anthropic', 'claude-opus-5'));
}

function videoScript(string $title = 'Hello'): array
{
    return ['composition' => "v.scene(3, (s) => s.title('{$title}'));", 'summary' => "A title saying {$title}.", 'concept' => "A single title, {$title}."];
}

/**
 * A rendered video, as the renderer hands it over: a file the caller owns.
 */
function renderedVideo(): string
{
    $path = sys_get_temp_dir().'/'.uniqid('video-', true).'.mp4';
    file_put_contents($path, 'mp4-bytes');

    return $path;
}

function screenshotOf(Project $project, string $description = 'The dashboard'): Media
{
    $image = imagecreatetruecolor(40, 20);
    ob_start();
    imagepng($image);

    return $project->addMediaFromString((string) ob_get_clean())
        ->usingFileName('screen.png')
        ->withCustomProperties(['kind' => BrandAssetKind::Screenshot->value, 'description' => $description])
        ->toMediaCollection('brand_assets');
}

function videoOf(SocialPost $post): void
{
    $media = $post->addMediaFromString('mp4-bytes')->usingFileName('v.mp4')->toMediaCollection('videos');
    $post->update(['video_composition' => "v.scene(3, (s) => s.title('Hi'));", 'video_media_id' => $media->id]);
}

it('asks for a video when the writer wants one, on every network', function (SocialPlatform $platform) {
    Notification::fake();
    Storage::fake();
    Queue::fake([GenerateSocialPostVideo::class]);
    $project = Project::factory()->create();
    SocialPostWriter::fake([videoStructured(['source_type' => 'knowledge_base', 'evidence' => 'e', 'body' => 'A caption.', 'image_brief' => 'A brief.', 'video_brief' => 'Show the editor in action.'])]);
    Image::fake([base64_encode((string) file_get_contents(base_path('public/apple-touch-icon.png')))]);

    GenerateSocialPost::dispatchSync($project, $platform);

    $post = SocialPost::sole();

    expect($post->video_brief)->toBe('Show the editor in action.');
    Queue::assertPushed(GenerateSocialPostVideo::class, fn (GenerateSocialPostVideo $job): bool => $job->post->is($post) && ! $job->publishAfter);
})->with([
    'Instagram' => [SocialPlatform::Instagram],
    'LinkedIn' => [SocialPlatform::Linkedin],
    'X, posted by hand with the video attached' => [SocialPlatform::X],
]);

it('holds an autonomous post until its video is made, then publishes it with the video', function () {
    Notification::fake();
    Storage::fake();
    Queue::fake([GenerateSocialPostVideo::class]);
    Http::preventStrayRequests();
    $project = Project::factory()->create(['instagram_autonomy_level' => AutonomyLevel::Autonomous]);
    SocialAccount::factory()->instagram()->create(['organization_id' => $project->organization_id])->projects()->attach($project);
    SocialPostWriter::fake([videoStructured(['source_type' => 'knowledge_base', 'evidence' => 'e', 'body' => 'A caption.', 'image_brief' => 'A brief.', 'video_brief' => 'Show it.'])]);
    Image::fake([base64_encode((string) file_get_contents(base_path('public/apple-touch-icon.png')))]);

    GenerateSocialPost::dispatchSync($project, SocialPlatform::Instagram);

    expect(SocialPost::sole()->status)->toBe(SocialPostStatus::Draft);
    Queue::assertPushed(GenerateSocialPostVideo::class, fn (GenerateSocialPostVideo $job): bool => $job->publishAfter);
    Notification::assertNothingSent();
});

it('makes the video from the brief and the project\'s screenshots, and keeps what it did', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $screenshot = screenshotOf($project, 'The editor with a draft open');
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'body' => 'A caption.', 'video_brief' => 'Show the editor.']);
    VideoDirector::fake([videoStructured(videoScript())]);
    $this->mock(VideoRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')
        ->once()
        ->withArgs(fn (string $composition, ImageFormat $format, array $assets): bool => $composition === videoScript()['composition'] && $assets === ["screen-{$screenshot->id}" => $assets["screen-{$screenshot->id}"]] && $assets["screen-{$screenshot->id}"]->is($screenshot))
        ->andReturn(renderedVideo()));

    app(DirectSocialPostVideo::class)->handle($post);

    $post->refresh();

    expect($post->video_composition)->toBe(videoScript()['composition'])
        ->and($post->video->collection_name)->toBe('videos')
        ->and($post->video_revisions)->toHaveCount(1)
        ->and($post->video_revisions[0])->toMatchArray(['feedback' => null, 'at' => null, 'summary' => 'A title saying Hello.', 'concept' => 'A single title, Hello.']);

    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains('Show the editor.')
        && $prompt->contains("'screen-{$screenshot->id}' (40 by 20 px): The editor with a draft open")
        // A story and a look of its own, so videos do not all run the same way.
        && $prompt->contains("## Starting point for this one\n\n- It opens on ")
        && $prompt->contains("## Art direction for this one\n\n")
        && $prompt->attachments->count() === 1);
});

it('shows the director the concepts of the project\'s last videos, so the next one differs', function () {
    [, $project] = videoSetup();
    Storage::fake();
    SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'video_composition' => 'theWholeOldScript', 'video_revisions' => [
        ['feedback' => null, 'at' => null, 'summary' => 'First.', 'concept' => 'A manifesto in slow scenes.', 'created_at' => now()->toIso8601String()],
        ['feedback' => 'Faster.', 'at' => null, 'summary' => 'Faster.', 'concept' => 'A manifesto in fast cuts.', 'created_at' => now()->toIso8601String()],
    ]]);
    VideoDirector::fake([videoStructured(videoScript())]);
    $this->mock(VideoRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')->once()->andReturn(renderedVideo()));

    app(DirectSocialPostVideo::class)->handle(SocialPost::factory()->instagram()->create(['project_id' => $project->id]));

    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains("## This project's last videos, by their concept\n\n- A manifesto in fast cuts.")
        && ! $prompt->contains('A manifesto in slow scenes.')
        && ! $prompt->contains('theWholeOldScript'));
});

it('hands a script that does not build back to the director once, with the error', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([videoStructured(videoScript('Broken')), videoStructured(videoScript('Fixed'))]);
    $this->mock(VideoRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')
        ->twice()
        ->andReturnUsing(fn (string $composition): string => str_contains($composition, 'Broken') ? throw new VideoRenderFailed('ReferenceError: s.titel is not a function') : renderedVideo()));

    app(DirectSocialPostVideo::class)->handle($post);

    expect($post->fresh()->video_composition)->toContain('Fixed');
    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains('ReferenceError: s.titel is not a function') && $prompt->contains('Broken'));
});

it('leaves the draft without a video, saying why, when neither attempt builds', function () {
    [, $project] = videoSetup();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([videoStructured(videoScript()), videoStructured(videoScript())]);
    $this->mock(VideoRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')->twice()->andThrow(new VideoRenderFailed('Timed out')));

    GenerateSocialPostVideo::dispatchSync($post);

    expect($post->fresh())
        ->video_media_id->toBeNull()
        ->last_error->toBe('The video could not be made: Timed out')
        ->and(app(SocialPostProgress::class)->isDirecting($post))->toBeFalse();
});

it('revises the video from what the user said, showing the director the moment they paused at', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'video_revisions' => [['feedback' => null, 'at' => null, 'summary' => 'First cut.', 'created_at' => now()->toIso8601String()]]]);
    videoOf($post);
    $post->update(['publish_video' => false]);
    VideoDirector::fake([videoStructured(videoScript('Slower'))]);
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('stills')->once()->withArgs(fn (string $composition, ImageFormat $format, array $assets, array $times): bool => $times === [3.4, 4.0, 4.8])->andReturn(['png-1', 'png-2', 'png-3']);
        $mock->shouldReceive('render')->once()->andReturn(renderedVideo());
    });

    app(DirectSocialPostVideo::class)->handle($post, 'Too fast here.', 4.0);

    expect($post->fresh()->video_revisions)->toHaveCount(2)
        ->and($post->fresh()->video_revisions[1])->toMatchArray(['feedback' => 'Too fast here.', 'at' => 4.0, 'summary' => 'A title saying Slower.'])
        // Asked for again: it is what goes out again, even if the image had been picked.
        ->and($post->fresh()->publish_video)->toBeTrue();

    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains('Too fast here.')
        && $prompt->contains("s.title('Hi')")
        && $prompt->contains('First cut.')
        && ! $prompt->contains('## Starting point for this one')
        && $prompt->attachments->count() === 3);
});

it('queues a new version with the feedback and the second it is about', function () {
    [$user, $project] = videoSetup();
    Queue::fake([GenerateSocialPostVideo::class]);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);

    $this->actingAs($user)->post(route('social.posts.video.store', $post), ['feedback' => 'End on the pricing page.', 'at' => 7.25])
        ->assertSessionHasNoErrors();

    Queue::assertPushed(GenerateSocialPostVideo::class, fn (GenerateSocialPostVideo $job): bool => $job->post->is($post) && $job->feedback === 'End on the pricing page.' && $job->at === 7.25);
    expect(app(SocialPostProgress::class)->isDirecting($post))->toBeTrue();
});

it('refuses a new version while one is being made', function () {
    [$user, $project] = videoSetup();
    Queue::fake([GenerateSocialPostVideo::class]);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    app(SocialPostProgress::class)->startDirecting($post);

    $this->actingAs($user)->post(route('social.posts.video.store', $post), ['feedback' => 'Again.'])
        ->assertSessionHasErrors('feedback');

    Queue::assertNothingPushed();
});

it('renders each network\'s video in its own shape, and tells the director which', function (SocialPlatform $platform, ImageFormat $format, array $size) {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->create(['project_id' => $project->id, 'platform' => $platform]);
    VideoDirector::fake([videoStructured(videoScript())]);
    $this->mock(VideoRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')->once()
        ->withArgs(fn (string $composition, ImageFormat $given): bool => $given === $format)
        ->andReturnUsing(fn (): string => renderedVideo()));

    app(DirectSocialPostVideo::class)->handle($post);

    expect($format->videoSize())->toBe($size);
    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), "This one is {$size[0]} by {$size[1]} px"));
})->with([
    'Instagram, a full screen Reel' => [SocialPlatform::Instagram, ImageFormat::Story, [1080, 1920]],
    'Bluesky, tall' => [SocialPlatform::Bluesky, ImageFormat::Story, [1080, 1920]],
    'LinkedIn, 4:5 in the feed' => [SocialPlatform::Linkedin, ImageFormat::Portrait, [1080, 1350]],
    'X, landscape' => [SocialPlatform::X, ImageFormat::Wide, [1920, 1080]],
]);

it('keeps the video editor to this project\'s drafts', function () {
    [$user, $project] = videoSetup();
    Queue::fake([GenerateSocialPostVideo::class]);
    $foreign = SocialPost::factory()->instagram()->create();
    $published = SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'status' => SocialPostStatus::Published]);

    $this->actingAs($user)->get(route('social.posts.video.show', $foreign))->assertNotFound();
    $this->actingAs($user)->post(route('social.posts.video.store', $foreign))->assertNotFound();
    $this->actingAs($user)->post(route('social.posts.video.store', $published))->assertNotFound();
    $this->actingAs($user)->get(route('social.posts.video.preview', $foreign))->assertNotFound();
    $this->actingAs($user)->get(route('social.posts.video.file', $foreign))->assertNotFound();

    Queue::assertNothingPushed();
});

it('opens the editor on the draft with its versions', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'video_revisions' => [['feedback' => null, 'at' => null, 'summary' => 'First cut.', 'created_at' => now()->toIso8601String()]]]);
    videoOf($post);

    $this->actingAs($user)->get(route('social.posts.video.show', $post))
        ->assertInertia(fn ($page) => $page->component('social/VideoEditor')
            ->where('post.id', $post->id)
            ->where('post.video_revisions.0.summary', 'First cut.')
            ->where('post.video_preview_url', fn (string $url): bool => str_contains($url, "/posts/{$post->id}/video/preview")));
});

it('serves the preview sandboxed, with no network, and the images through signed links only', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    $screenshot = screenshotOf($project);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    videoOf($post);

    $response = $this->actingAs($user)->get(route('social.posts.video.preview', $post))->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toContain("connect-src 'none'")
        ->and($response->headers->get('Content-Security-Policy'))->toContain('sandbox allow-scripts')
        ->and($response->getContent())->toContain("s.title('Hi')")
        ->and($response->getContent())->toContain('signature=');

    // Signed, it serves the image without a session; unsigned, never.
    auth()->logout();
    $this->get(URL::temporarySignedRoute('video.assets.show', now()->addHour(), ['media' => $screenshot->id]))->assertOk();
    $this->get(route('video.assets.show', ['media' => $screenshot->id]))->assertForbidden();
});

it('serves the runtime files to the preview, and nothing else', function () {
    $this->get(route('video.runtime.show', ['file' => 'runtime.js']))->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
    $this->get(route('video.runtime.show', ['file' => 'fonts/Sora.ttf']))->assertOk();
    $this->get('/app/video/runtime/render.mjs')->assertNotFound();
    $this->get('/app/video/runtime/page.html')->assertNotFound();
});

it('keeps a closing script tag in a composition from ending the page\'s script', function () {
    $page = app(VideoRenderer::class)->page("v.scene(2, (s) => s.title('</script><img src=x>'));", ImageFormat::Story, [], 'https://app.test/');

    expect($page)->not->toContain("'</script>")
        ->and($page)->toContain("'<\\/script><img src=x>'");
});

it('refuses to approve a draft while its video is being made', function () {
    [$user, $project] = videoSetup();
    $account = SocialAccount::factory()->instagram()->create(['organization_id' => $project->organization_id]);
    $account->projects()->attach($project);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    app(SocialPostProgress::class)->startDirecting($post);
    Http::preventStrayRequests();

    $this->actingAs($user)->post(route('social.posts.approve', $post), ['social_account_id' => $account->id])
        ->assertSessionHasErrors('social_post');

    expect($post->fresh()->status)->toBe(SocialPostStatus::Draft);
});

it('publishes a draft with a video as a Reel through Composio', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    $account = SocialAccount::factory()->instagram()->create(['organization_id' => $project->organization_id, 'external_id' => '17841']);
    $account->projects()->attach($project);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'body' => 'A caption.']);
    $post->update(['image_media_id' => $post->addMediaFromString('jpeg')->usingFileName('a.jpg')->toMediaCollection('images')->id]);
    videoOf($post);
    Http::preventStrayRequests();
    Http::fake([
        'backend.composio.dev/api/v3.1/files/upload/request' => Http::response(['key' => 'uploads/v.mp4', 'new_presigned_url' => 'https://storage.composio.test/v', 'metadata' => ['storage_backend' => 's3']]),
        'storage.composio.test/*' => Http::response(),
        'backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH' => Http::response(['successful' => true, 'data' => ['id' => 'media-1']]),
        'backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response(['successful' => true, 'data' => ['id' => 'container-1']]),
        'backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_GET_IG_MEDIA' => Http::response(['successful' => true, 'data' => ['permalink' => 'https://www.instagram.com/reel/abc/']]),
    ]);

    $this->actingAs($user)->post(route('social.posts.approve', $post), ['social_account_id' => $account->id]);

    expect($post->fresh()->status)->toBe(SocialPostStatus::Published);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://storage.composio.test/') && $request->body() === 'mp4-bytes');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/INSTAGRAM_POST_IG_USER_MEDIA')
        && $request['arguments']['media_type'] === 'REELS'
        && $request['arguments']['video_file']['mimetype'] === 'video/mp4'
        && ! isset($request['arguments']['image_file']));
});

it('publishes the image instead when the user picks it over the video, and the video when they pick it back', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    $account = SocialAccount::factory()->instagram()->create(['organization_id' => $project->organization_id, 'external_id' => '17841']);
    $account->projects()->attach($project);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'body' => 'A caption.']);
    $image = $post->addMediaFromString('jpeg')->usingFileName('a.jpg')->toMediaCollection('images');
    $post->update(['image_media_id' => $image->id]);
    videoOf($post);

    $this->actingAs($user)->put(route('social.posts.images.update', [$post, $image->id]))->assertRedirect();
    expect($post->fresh()->publish_video)->toBeFalse();
    $this->actingAs($user)->put(route('social.posts.video.update', $post))->assertRedirect();
    expect($post->fresh()->publish_video)->toBeTrue();
    $this->actingAs($user)->put(route('social.posts.images.update', [$post, $image->id]));

    Http::preventStrayRequests();
    Http::fake([
        'backend.composio.dev/api/v3.1/files/upload/request' => Http::response(['key' => 'uploads/a.jpg', 'new_presigned_url' => 'https://storage.composio.test/a', 'metadata' => ['storage_backend' => 's3']]),
        'storage.composio.test/*' => Http::response(),
        'backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH' => Http::response(['successful' => true, 'data' => ['id' => 'media-1']]),
        'backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response(['successful' => true, 'data' => ['id' => 'container-1']]),
        'backend.composio.dev/api/v3.1/tools/execute/INSTAGRAM_GET_IG_MEDIA' => Http::response(['successful' => true, 'data' => ['permalink' => 'https://www.instagram.com/p/abc/']]),
    ]);

    $this->actingAs($user)->post(route('social.posts.approve', $post), ['social_account_id' => $account->id]);

    expect($post->fresh()->status)->toBe(SocialPostStatus::Published);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://storage.composio.test/') && $request->body() === 'jpeg');
    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/INSTAGRAM_POST_IG_USER_MEDIA') && ($request['arguments']['media_type'] ?? null) === 'REELS');
});

it('refuses to pick a video a draft does not have, or on a post already out', function () {
    [$user, $project] = videoSetup();
    $bare = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    $published = SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'status' => SocialPostStatus::Published]);
    videoOf($published);

    $this->actingAs($user)->put(route('social.posts.video.update', $bare))->assertNotFound();
    $this->actingAs($user)->put(route('social.posts.video.update', $published))->assertNotFound();
});

it('publishes a draft with a video as a Reel through the Meta app', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    Storage::disk()->buildTemporaryUrlsUsing(fn (string $path): string => "https://media.test/{$path}");
    Sleep::fake();
    $account = SocialAccount::factory()->instagram()->create([
        'organization_id' => $project->organization_id,
        'external_id' => '17841',
        'platform_app_id' => PlatformApp::factory()->create(['organization_id' => $project->organization_id, 'platform' => PlatformAppKind::Instagram])->id,
        'secret' => 'meta-token',
        'secret_expires_at' => now()->addDays(50),
    ]);
    $account->projects()->attach($project);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id, 'body' => 'A caption.']);
    videoOf($post);
    Http::preventStrayRequests();
    Http::fake([
        'graph.instagram.com/v23.0/17841/media_publish' => Http::response(['id' => 'media-1']),
        'graph.instagram.com/v23.0/17841/media' => Http::response(['id' => 'container-1']),
        'graph.instagram.com/v23.0/container-1*' => Http::sequence()->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'FINISHED']),
        'graph.instagram.com/v23.0/media-1*' => Http::response(['permalink' => 'https://www.instagram.com/reel/abc/']),
    ]);

    $this->actingAs($user)->post(route('social.posts.approve', $post), ['social_account_id' => $account->id]);

    expect($post->fresh())->status->toBe(SocialPostStatus::Published)->url->toBe('https://www.instagram.com/reel/abc/');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/17841/media')
        && $request['media_type'] === 'REELS'
        && str_starts_with($request['video_url'], 'https://media.test/'));
});

it('lets Evie ask for a new version of a video, behind approval, on this project\'s drafts only', function () {
    [, $project] = videoSetup();
    Queue::fake([GenerateSocialPostVideo::class]);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    $foreign = SocialPost::factory()->instagram()->create();

    expect(new RequestSocialPostVideo($project))->toBeInstanceOf(Approvable::class);

    (new RequestSocialPostVideo($project))->handle(new ToolRequest(['social_post_id' => $post->id, 'feedback' => 'The intro is too fast.', 'at' => 1.5]));
    Queue::assertPushed(GenerateSocialPostVideo::class, fn (GenerateSocialPostVideo $job): bool => $job->post->is($post) && $job->feedback === 'The intro is too fast.' && $job->at === 1.5);

    $answer = (string) (new RequestSocialPostVideo($project))->handle(new ToolRequest(['social_post_id' => $foreign->id]));
    expect($answer)->toContain('draft with that id exists on this project');
    Queue::assertPushed(GenerateSocialPostVideo::class, 1);
});

it('films a real composition to an MP4 and to stills', function () {
    // X's landscape, the shape furthest from the vertical the bricks were first made for.
    $video = app(VideoRenderer::class)->render("v.scene(1, (s) => { s.title('Hello **there**'); });", ImageFormat::Wide, []);
    // Every scene option and decoration, so a runtime error in any of them fails here.
    $stills = app(VideoRenderer::class)->stills(<<<'JS'
        v.scene(1, (s) => { s.title('Hello'); });
        v.scene({ duration: 1, background: 'accent', transition: 'wipe' }, (s) => { s.shape('blob', { spin: 30 }); s.marquee('Hi', { outline: true }); s.slam(['Hi']); });
        v.scene({ duration: 1, transition: 'push' }, (s) => { s.shape('band', { drift: 20 }); });
        v.theme({ emphasis: 'highlight', glow: true });
        v.scene(1, (s) => { s.draw('<svg viewBox="0 0 1080 1350"><path class="p" d="M0 0L9 9" pathLength="1" stroke-dasharray="1"/></svg>'); s.animate('.p', [{ strokeDashoffset: 1 }, { strokeDashoffset: 0 }], { stagger: 0.1, iterations: Infinity }); s.title('**Drawn**'); });
        JS, ImageFormat::Portrait, [], [0.5, 1.3, 2.5, 3.5]);

    expect(filesize($video))->toBeGreaterThan(1000)
        ->and($stills)->toHaveCount(4)
        ->and(substr($stills[3], 1, 3))->toBe('PNG');

    unlink($video);
})->skip(fn (): bool => ! is_executable((string) exec('command -v '.escapeshellarg((string) config('eveil.video.chrome')))) || ! is_executable((string) exec('command -v ffmpeg')), 'Chromium and ffmpeg are not installed here.');

it('photographs a page on a desktop and a phone, draws an SVG logo, and never opens an address on this machine\'s network', function () {
    // The real class: the base test case swaps it for one that does nothing.
    $capture = new SiteCapture;
    $svg = 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="red"/></svg>');

    $captured = $capture->capture('data:text/html,'.rawurlencode('<h1>Hello</h1>'), $svg);

    expect(array_column($captured['shots'], 'view'))->toBe(['desktop, top of the page', 'phone, top of the page'])
        ->and(getimagesizefromstring($captured['shots'][0]['bytes'])[0])->toBe(2880)
        ->and(getimagesizefromstring((string) $captured['logo'])[0])->toBe(512)
        ->and($capture->capture('http://127.0.0.1/'))->toBe(['shots' => [], 'logo' => null]);
})->skip(fn (): bool => ! is_executable((string) exec('command -v '.escapeshellarg((string) config('eveil.video.chrome')))), 'Chromium is not installed here.');

it('shrinks hand-drawn type that runs past the frame back inside its margins, keeping its left edge', function () {
    $still = app(VideoRenderer::class)->stills(<<<'JS'
        v.theme({ background: '#ffffff', ink: '#000000' });
        v.scene(1, (s) => {
            s.draw('<div style="position:absolute;left:80px;top:300px;font:900 260px Inter;white-space:nowrap;color:#000">OVERFLOWING</div>');
            s.draw('<svg viewBox="0 0 1080 1350" style="width:100%;height:100%"><text x="80" y="1000" font-family="Inter" font-weight="900" font-size="260">OVERFLOWING</text></svg>');
        });
        JS, ImageFormat::Portrait, [], [0.5])[0];
    $image = imagecreatefromstring($still);
    $inked = fn (int $x, int $fromY, int $toY): bool => collect(range($fromY, $toY, 4))->contains(fn (int $y): bool => (imagecolorat($image, $x, $y) & 0xFF) < 128);

    // Nothing past the right margin, and both still start where they were set.
    expect($inked(1060, 300, 560))->toBeFalse()
        ->and($inked(1060, 760, 1020))->toBeFalse()
        ->and(collect(range(70, 100))->contains(fn (int $x): bool => $inked($x, 300, 560)))->toBeTrue()
        ->and(collect(range(70, 100))->contains(fn (int $x): bool => $inked($x, 760, 1020)))->toBeTrue();
})->skip(fn (): bool => ! is_executable((string) exec('command -v '.escapeshellarg((string) config('eveil.video.chrome')))), 'Chromium is not installed here.');

it('never lets a composition show a file from outside its own staging directory', function () {
    $outside = sys_get_temp_dir().'/'.uniqid('outside-', true).'.html';
    file_put_contents($outside, '<body style="margin:0;background:#ff0000"></body>');

    $still = app(VideoRenderer::class)->stills(<<<JS
        v.scene(1, (s) => { s.title('Hello'); });
        const frame = document.createElement('iframe');
        frame.src = 'file://{$outside}';
        frame.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;border:0;z-index:9';
        document.body.appendChild(frame);
        JS, ImageFormat::Story, [], [0.8])[0];
    unlink($outside);

    $image = imagecreatefromstring($still);
    $pixel = imagecolorsforindex($image, (int) imagecolorat($image, 540, 300));

    expect([$pixel['red'], $pixel['green'], $pixel['blue']])->not->toBe([255, 0, 0]);
})->skip(fn (): bool => ! is_executable((string) exec('command -v '.escapeshellarg((string) config('eveil.video.chrome')))), 'Chromium is not installed here.');

it('gives the video a voice and music when the instance has a key, reuses them, and drops what a new version no longer says', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([videoStructured(videoScript('One')), videoStructured(videoScript('Two'))]);
    $this->mock(VideoAudio::class, function (MockInterface $mock): void {
        $mock->shouldReceive('available')->andReturnTrue();
        $mock->shouldReceive('speakWithTimestamps')->with('Meet Cargo.', 'Brian', null, null, 'Try it free.')->once()->andReturn(['bytes' => str_repeat('v', 32000), 'seconds' => 2.0, 'words' => [['word' => 'Meet', 'start' => 0.0, 'end' => 0.4]]]);
        $mock->shouldReceive('speakWithTimestamps')->with('Try it free.', 'Brian', null, 'Meet Cargo.', null)->once()->andReturn(['bytes' => 'voice-2', 'seconds' => 1.2, 'words' => []]);
        $mock->shouldReceive('compose')->with('warm lo-fi', 12.0)->once()->andReturn('music');
    });
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        // Each version asks twice: what to voice, then the length once voiced.
        $mock->shouldReceive('manifest')->times(4)->andReturn(
            ['duration' => 9.0, 'voices' => ['Meet Cargo.', 'Try it free.'], 'narrator' => 'Brian', 'music' => 'warm lo-fi'],
            ['duration' => 12.0, 'voices' => ['Meet Cargo.', 'Try it free.'], 'narrator' => 'Brian', 'music' => 'warm lo-fi'],
            ['duration' => 8.0, 'voices' => ['Meet Cargo.'], 'narrator' => 'Brian', 'music' => 'warm lo-fi'],
            ['duration' => 10.0, 'voices' => ['Meet Cargo.'], 'narrator' => 'Brian', 'music' => 'warm lo-fi'],
        );
        $mock->shouldReceive('render')->twice()
            ->withArgs(fn (string $composition, ImageFormat $format, array $assets, array $audio): bool => isset($audio['voices']['Meet Cargo.'], $audio['music']))
            ->andReturnUsing(fn (): string => renderedVideo());
    });

    app(DirectSocialPostVideo::class)->handle($post, style: VideoStyle::Product3D);
    app(DirectSocialPostVideo::class)->handle($post->fresh(), 'Shorter.');

    // The second version kept one line and the music, made nothing new, and
    // dropped the line it no longer says.
    expect($post->fresh()->getMedia('video_audio')->map(fn (Media $media): ?string => $media->getCustomProperty('voice') ?? $media->getCustomProperty('music'))->sort()->values()->all())
        ->toBe(['Meet Cargo.', 'warm lo-fi']);
    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), 's.voice(text'));
});

it('keeps the current voice and music when a new version fails, and times the stills by them', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    videoOf($post);
    $line = $post->addMediaFromString('voice')->usingFileName('v.mp3')->withCustomProperties(['voice' => 'Meet Cargo.', 'narrator' => 'Brian', 'seconds' => 2.1])->toMediaCollection('video_audio');
    $music = $post->addMediaFromString('music')->usingFileName('m.mp3')->withCustomProperties(['music' => 'warm lo-fi', 'seconds' => 12.0])->toMediaCollection('video_audio');
    VideoDirector::fake([videoStructured(videoScript('Two')), videoStructured(videoScript('Two'))]);
    $this->mock(VideoAudio::class, function (MockInterface $mock): void {
        $mock->shouldReceive('available')->andReturnTrue();
        // A new narrator: the same line, read again, for a version that never renders.
        $mock->shouldReceive('speakWithTimestamps')->with('Meet Cargo.', 'Alice', null, null, null)->andReturn(['bytes' => 'voice-alice', 'seconds' => 2.1, 'words' => []]);
    });
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('stills')->once()
            ->withArgs(fn (string $composition, ImageFormat $format, array $assets, array $times, array $voices): bool => array_keys($voices) === ['Meet Cargo.'])
            ->andReturn([]);
        $mock->shouldReceive('manifest')->andReturn(['duration' => 5.0, 'voices' => ['Meet Cargo.'], 'narrator' => 'Alice', 'music' => null]);
        $mock->shouldReceive('render')->twice()->andThrow(new VideoRenderFailed('Timed out'));
    });

    expect(fn () => app(DirectSocialPostVideo::class)->handle($post, 'Shorter.', 2.0))->toThrow(VideoRenderFailed::class);

    expect($post->fresh()->getMedia('video_audio')->pluck('id')->sort()->values()->all())->toBe([$line->id, $music->id]);
});

it('still makes the video when its voice cannot be made, says why, and keeps the audio it had', function () {
    [, $project] = videoSetup();
    Storage::fake();
    Exceptions::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    $old = $post->addMediaFromString('old')->usingFileName('a.mp3')->withCustomProperties(['voice' => 'Before.', 'narrator' => 'Eric', 'seconds' => 1.0])->toMediaCollection('video_audio');
    VideoDirector::fake([videoStructured(['composition' => "v.scene(3, (s) => s.voice('Hello there.'));", 'summary' => 'Hi.', 'concept' => 'Hi.'])]);
    $this->mock(VideoAudio::class, function (MockInterface $mock): void {
        $mock->shouldReceive('available')->andReturnTrue();
        $mock->shouldReceive('speakWithTimestamps')->andThrow(new RuntimeException('too_many_concurrent_requests'));
    });
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('manifest')->andReturn(['voices' => ['Hello there.'], 'narrator' => 'Alice', 'music' => null, 'duration' => 3.0]);
        $mock->shouldReceive('render')->once()->withArgs(fn (string $composition, ImageFormat $format, array $assets, array $audio): bool => $audio === [])->andReturn(renderedVideo());
    });

    app(DirectSocialPostVideo::class)->handle($post);

    expect($post->fresh())
        ->video_media_id->not->toBeNull()
        ->last_error->toBe('Made without its voice and music: too_many_concurrent_requests Ask for a new version to try again.')
        ->and($old->fresh())->not->toBeNull();
    Exceptions::assertReported(RuntimeException::class);
});

it('keeps the voice a video already has when a new version names no narrator', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    videoOf($post);
    $post->addMediaFromString('voice')->usingFileName('v.mp3')->withCustomProperties(['voice' => 'Meet Cargo.', 'narrator' => 'Alice', 'seconds' => 2.1])->toMediaCollection('video_audio');
    VideoDirector::fake([videoStructured(videoScript('Two'))]);
    $this->mock(VideoAudio::class, function (MockInterface $mock): void {
        $mock->shouldReceive('available')->andReturnTrue();
        $mock->shouldReceive('speakWithTimestamps')->with('Try it free.', 'Alice', null, 'Meet Cargo.', null)->once()->andReturn(['bytes' => 'voice-2', 'seconds' => 1.1, 'words' => []]);
    });
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('manifest')->andReturn(['duration' => 5.0, 'voices' => ['Meet Cargo.', 'Try it free.'], 'narrator' => null, 'music' => null]);
        $mock->shouldReceive('render')->once()->andReturnUsing(fn (): string => renderedVideo());
    });

    app(DirectSocialPostVideo::class)->handle($post);

    expect($post->fresh()->getMedia('video_audio')->map(fn (Media $media): string => $media->getCustomProperty('narrator'))->unique()->values()->all())->toBe(['Alice']);
});

it('previews a version with the screenshots it films, however many were added since', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    $filmed = screenshotOf($project);
    foreach (range(1, 6) as $i) {
        screenshotOf($project);
    }
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    videoOf($post);
    $post->update(['video_composition' => "v.scene(3, (s) => s.screen('screen-{$filmed->id}', { shots: [{ at: 0 }] }));"]);

    expect($this->actingAs($user)->get(route('social.posts.video.preview', $post))->assertOk()->getContent())
        ->toContain("\"screen-{$filmed->id}\":");
});

it('tells the director there is no voice when the instance has no key', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([videoStructured(videoScript())]);
    $this->mock(VideoRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')->once()->andReturn(renderedVideo()));

    app(DirectSocialPostVideo::class)->handle($post);

    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), 'This instance has no ElevenLabs key'));
});

it('publishes a LinkedIn draft with its video, uploaded in parts and processed first', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    Sleep::fake();
    $account = SocialAccount::factory()->linkedin()->create(['organization_id' => $project->organization_id, 'external_id' => 'urn:li:person:abc']);
    $account->projects()->attach($project);
    $post = SocialPost::factory()->linkedin()->create(['project_id' => $project->id, 'body' => 'A post.']);
    videoOf($post);
    Http::preventStrayRequests();
    Http::fake([
        'api.linkedin.com/rest/videos?action=initializeUpload' => Http::response(['value' => [
            'video' => 'urn:li:video:v1',
            'uploadToken' => 'token-1',
            'uploadInstructions' => [
                ['uploadUrl' => 'https://upload.linkedin.test/part-1', 'firstByte' => 0, 'lastByte' => 3],
                ['uploadUrl' => 'https://upload.linkedin.test/part-2', 'firstByte' => 4, 'lastByte' => 8],
            ],
        ]]),
        'upload.linkedin.test/part-1' => Http::response('', 200, ['ETag' => '"etag-1"']),
        'upload.linkedin.test/part-2' => Http::response('', 200, ['ETag' => '"etag-2"']),
        'api.linkedin.com/rest/videos?action=finalizeUpload' => Http::response(),
        'api.linkedin.com/rest/videos/*' => Http::sequence()->push(['status' => 'PROCESSING'])->push(['status' => 'AVAILABLE']),
        'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:1']),
    ]);

    $this->actingAs($user)->post(route('social.posts.approve', $post), ['social_account_id' => $account->id]);

    expect($post->fresh()->status)->toBe(SocialPostStatus::Published);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://upload.linkedin.test/part-1' && $request->body() === 'mp4-');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://upload.linkedin.test/part-2' && $request->body() === 'bytes');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'finalizeUpload') && $request['finalizeUploadRequest']['uploadedPartIds'] === ['etag-1', 'etag-2']);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/rest/posts') && $request['content'] === ['media' => ['id' => 'urn:li:video:v1']]);
});

it('publishes a Bluesky draft with its video, through the video service, instead of a link card', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    Sleep::fake();
    $account = SocialAccount::factory()->create(['organization_id' => $project->organization_id]);
    $account->projects()->attach($project);
    $post = SocialPost::factory()->create(['project_id' => $project->id, 'body' => 'A post https://cargo.example']);
    videoOf($post);
    Http::preventStrayRequests();
    Http::fake([
        'bsky.social/xrpc/com.atproto.server.createSession' => Http::response(['accessJwt' => 'jwt', 'did' => 'did:plc:acme', 'handle' => 'acme.bsky.social', 'didDoc' => ['service' => [['id' => '#atproto_pds', 'serviceEndpoint' => 'https://morel.us-east.host.bsky.network']]]]),
        'bsky.social/xrpc/com.atproto.server.getServiceAuth*' => Http::response(['token' => 'service-token']),
        'video.bsky.app/xrpc/app.bsky.video.uploadVideo*' => Http::response(['jobId' => 'job-1', 'state' => 'JOB_STATE_CREATED']),
        'video.bsky.app/xrpc/app.bsky.video.getJobStatus*' => Http::sequence()
            ->push(['jobStatus' => ['jobId' => 'job-1', 'state' => 'JOB_STATE_ENCODING']])
            ->push(['jobStatus' => ['jobId' => 'job-1', 'state' => 'JOB_STATE_COMPLETED', 'blob' => ['$type' => 'blob', 'ref' => ['$link' => 'bafy'], 'mimeType' => 'video/mp4', 'size' => 9]]]),
        'bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response(['uri' => 'at://did:plc:acme/app.bsky.feed.post/1']),
    ]);

    $this->actingAs($user)->post(route('social.posts.approve', $post), ['social_account_id' => $account->id]);

    expect($post->fresh()->status)->toBe(SocialPostStatus::Published);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'getServiceAuth') && $request['aud'] === 'did:web:morel.us-east.host.bsky.network');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'uploadVideo') && $request->hasHeader('Authorization', 'Bearer service-token') && $request->body() === 'mp4-bytes');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'createRecord')
        && $request['record']['embed']['$type'] === 'app.bsky.embed.video'
        && $request['record']['embed']['video']['ref']['$link'] === 'bafy');
});

it('lengthens a scene to fit its voice lines, one after the other, so they never talk over each other', function () {
    $script = "v.scene(2, (s) => { s.title('Hi'); s.voice('First line.', { at: 0.2 }); s.voice('Second line.', { at: 0.5 }); }); v.scene(1, (s) => s.title('Bye'));";

    Storage::fake();
    $post = SocialPost::factory()->instagram()->create();
    $line = fn (string $text, float $seconds): Media => $post->addMediaFromString('mp3')->usingFileName('a.mp3')->withCustomProperties(['voice' => $text, 'seconds' => $seconds])->toMediaCollection('video_audio');

    $manifest = app(VideoRenderer::class)->manifest($script, ImageFormat::Story, [], [
        'First line.' => $line('First line.', 2.0),
        'Second line.' => $line('Second line.', 1.5),
    ]);

    // 0.2 + 2.0 + 0.15, then 1.5 + 0.15, then 0.35 of air: 4.35 s, plus the 1 s scene.
    expect($manifest['duration'])->toBe(5.35);
})->skip(fn (): bool => ! is_executable((string) exec('command -v '.escapeshellarg((string) config('eveil.video.chrome')))), 'Chromium is not installed here.');

it('dresses the video in the brand: shows the director its logo and style examples, with their colours and the site\'s', function () {
    [$user, $project] = videoSetup();
    Storage::fake();
    $project->update(['url' => 'https://brand.test/']);
    $logo = imagecreatetruecolor(20, 20);
    imagefill($logo, 0, 0, imagecolorallocate($logo, 0xEE, 0x33, 0x11));
    ob_start();
    imagepng($logo);
    $project->addMediaFromString((string) ob_get_clean())->usingFileName('logo.png')->withCustomProperties(['kind' => BrandAssetKind::Logo->value])->toMediaCollection('brand_assets');
    $project->addMediaFromString((string) file_get_contents(base_path('public/apple-touch-icon.png')))->usingFileName('ex.png')->withCustomProperties(['kind' => BrandAssetKind::Example->value])->toMediaCollection('brand_assets');
    // Read for the first video only, for a project analysed before the style
    // was kept: once for the style, once for its pictures (the fetch cache's).
    $this->mock(PageFetcher::class)->shouldReceive('fetch')->with('https://brand.test/')->twice()->andReturn(new CrawledPage(['content' => '<meta name="theme-color" content="#0a7"><link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;700">']));
    VideoDirector::fake([videoStructured(videoScript()), videoStructured(videoScript())]);
    $this->mock(VideoRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')->twice()->andReturnUsing(fn (): string => renderedVideo()));

    app(DirectSocialPostVideo::class)->handle(SocialPost::factory()->instagram()->create(['project_id' => $project->id]));
    app(DirectSocialPostVideo::class)->handle(SocialPost::factory()->instagram()->create(['project_id' => $project->id]));

    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains('Logo colours, most present first: #ee3311')
        && $prompt->contains('Colours its homepage uses, most used first: #00aa77')
        && $prompt->contains('Fonts its homepage uses: Space Grotesk')
        && $prompt->contains('1 of its own published visuals are attached after the logo')
        && $prompt->attachments->count() === 2);
    // And shows the user what was read, in the visual identity settings.
    $this->actingAs($user)->get(route('settings.project.edit', $project))
        ->assertInertia(fn ($page) => $page->where('project.brand_style.colors', ['#00aa77'])
            ->where('project.brand_style.fonts', ['Space Grotesk'])
            ->where('project.brand_assets.0.colors', ['#ee3311']));
});

it('reads a homepage\'s colours and fonts, leaving generic ones out', function () {
    $site = app(BrandStyle::class)->site(<<<'HTML'
        <meta name="theme-color" content="#123456">
        <link href="https://fonts.bunny.net/css?family=bricolage-grotesque:400,700" rel="stylesheet">
        <style>body { font-family: 'Fraunces', serif; color: #333; } a { color: #ff6600 } .b { background: #ff6600 }</style>
        <script>const notAColour = '#abcdef';</script>
        <p>It&#039;s here, and so&#039;s this.</p>
        HTML);

    expect($site['colors'])->toBe(['#123456', '#ff6600', '#333333'])
        ->and($site['fonts'])->toBe(['Bricolage Grotesque', 'Fraunces']);
});

it('gives a new narrator\'s voice to the same line rather than reusing another narrator\'s', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    $post->addMediaFromString('old')->usingFileName('a.mp3')->withCustomProperties(['voice' => 'Meet Cargo.', 'narrator' => 'Eric', 'seconds' => 1.0])->toMediaCollection('video_audio');
    VideoDirector::fake([videoStructured(videoScript())]);
    $this->mock(VideoAudio::class, function (MockInterface $mock): void {
        $mock->shouldReceive('available')->andReturnTrue();
        $mock->shouldReceive('speakWithTimestamps')->with('Meet Cargo.', 'Alice', null, null, null)->once()->andReturn(['bytes' => 'new', 'seconds' => 1.0, 'words' => []]);
    });
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('manifest')->twice()->andReturn(['duration' => 5.0, 'voices' => ['Meet Cargo.'], 'narrator' => 'Alice', 'music' => null]);
        $mock->shouldReceive('render')->once()->andReturn(renderedVideo());
    });

    app(DirectSocialPostVideo::class)->handle($post);

    expect($post->fresh()->getMedia('video_audio')->sole()->getCustomProperty('narrator'))->toBe('Alice');
});

it('leaves out an image whose file is gone, instead of failing the video', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $kept = screenshotOf($project);
    $gone = screenshotOf($project);
    Storage::disk($gone->disk)->delete($gone->getPathRelativeToRoot());

    expect(array_keys($project->videoAssets()))->toBe(["screen-{$kept->id}"]);
});

it('rotates away from recently used archetypes and records style and voice mode on the revision', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $project->update(['video_preferences' => ['styles' => [VideoStyle::Kinetic->value, VideoStyle::SwissPoster->value]]]);
    SocialPost::factory()->instagram()->create([
        'project_id' => $project->id,
        'video_composition' => 'v.scene(2, () => {});',
        'video_revisions' => [['feedback' => null, 'at' => null, 'summary' => 'Old.', 'concept' => 'Old.', 'style' => VideoStyle::Kinetic->value, 'created_at' => now()->toIso8601String()]],
    ]);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([videoStructured(videoScript('Poster'))]);
    $this->mock(VideoRenderer::class, fn (MockInterface $mock) => $mock->shouldReceive('render')->once()->andReturn(renderedVideo()));

    app(DirectSocialPostVideo::class)->handle($post);

    expect($post->fresh()->video_revisions[0])
        ->style->toBe(VideoStyle::SwissPoster->value)
        ->voice_mode->toBe(VideoVoiceMode::MusicOnly->value);
    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), "v.style('swiss_poster')"));
});

it('runs one polish pass when VideoCritic flags visual defects on a fresh video', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([
        videoStructured(videoScript('First draft')),
        videoStructured(videoScript('Polished')),
    ]);
    VideoCritic::fake([
        videoStructured(['pass' => false, 'issues' => 'At 1.8 s the headline overlaps the badge.']),
    ]);
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('render')->twice()->andReturnUsing(fn (): string => renderedVideo());
        $mock->shouldReceive('stills')->once()->andReturn(['png-1', 'png-2', 'png-3']);
    });

    app(DirectSocialPostVideo::class)->handle($post);

    expect($post->fresh()->video_composition)->toContain('Polished');
    VideoCritic::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->count() === 3);
    VideoDirector::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains('At 1.8 s the headline overlaps the badge.') && $prompt->agent->charged === false);
});

it('keeps the first take when VideoCritic passes it', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([videoStructured(videoScript('First draft'))]);
    VideoCritic::fake([videoStructured(['pass' => true, 'issues' => ''])]);
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('render')->once()->andReturnUsing(fn (): string => renderedVideo());
        $mock->shouldReceive('stills')->once()->andReturn(['png-1', 'png-2', 'png-3']);
    });

    app(DirectSocialPostVideo::class)->handle($post);

    expect($post->fresh()->video_composition)->toContain('First draft');
});

it('falls back to a listed narrator when the project\'s own voice cannot be read', function () {
    [, $project] = videoSetup();
    Storage::fake();
    $project->update(['video_preferences' => ['voice_id' => 'private_voice_1234']]);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([videoStructured(videoScript('Hello'))]);
    $this->mock(VideoAudio::class, function (MockInterface $mock): void {
        $mock->shouldReceive('available')->andReturnTrue();
        $mock->shouldReceive('speakWithTimestamps')->with('Hello there.', 'private_voice_1234', null, null, null)->once()->andThrow(new VideoRenderFailed('ElevenLabs could not speak the line: HTTP 404 voice_not_found'));
        $mock->shouldReceive('speakWithTimestamps')->with('Hello there.', 'Alice', null, null, null)->once()->andReturn(['bytes' => 'mp3', 'seconds' => 1.5, 'words' => []]);
    });
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('manifest')->twice()->andReturn(['duration' => 4.0, 'voices' => ['Hello there.'], 'narrator' => 'Alice', 'music' => null, 'issues' => []]);
        $mock->shouldReceive('render')->once()->andReturn(renderedVideo());
        $mock->shouldReceive('stills')->andReturn([]);
    });

    app(DirectSocialPostVideo::class)->handle($post);

    expect($post->fresh()->last_error)->toBeNull()
        ->and($post->fresh()->getMedia('video_audio')->sole()->getCustomProperty('narrator'))->toBe('Alice');
});

it('saves project video defaults and passes custom voice ID and language code to ElevenLabs', function () {
    [$user, $project] = videoSetup();
    $project->update(['default_language' => 'fr']);
    Storage::fake();

    $this->actingAs($user)->put(route('settings.video-preferences.update'), [
        'styles' => [VideoStyle::Editorial->value],
        'voice_mode' => VideoVoiceMode::Voiced->value,
        'voice_id' => 'custom_fr_voice_1234',
        'captions' => true,
    ])->assertRedirect();

    expect($project->fresh()->video_preferences)->toMatchArray([
        'styles' => [VideoStyle::Editorial->value],
        'voice_mode' => VideoVoiceMode::Voiced->value,
        'voice_id' => 'custom_fr_voice_1234',
        'captions' => true,
    ]);

    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);
    VideoDirector::fake([videoStructured(videoScript('Bonjour'))]);
    $this->mock(VideoAudio::class, function (MockInterface $mock): void {
        $mock->shouldReceive('available')->andReturnTrue();
        $mock->shouldReceive('speakWithTimestamps')->with('Bonjour tout le monde.', 'custom_fr_voice_1234', 'fr', null, null)->once()->andReturn(['bytes' => 'mp3', 'seconds' => 1.5, 'words' => [['word' => 'Bonjour', 'start' => 0.0, 'end' => 0.4]]]);
    });
    $this->mock(VideoRenderer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('manifest')->twice()->andReturn(['duration' => 4.0, 'voices' => ['Bonjour tout le monde.'], 'narrator' => 'Alice', 'music' => null, 'issues' => []]);
        $mock->shouldReceive('render')->once()->andReturn(renderedVideo());
    });

    app(DirectSocialPostVideo::class)->handle($post->fresh());

    expect($post->fresh()->getMedia('video_audio')->sole()->getCustomProperty('narrator'))->toBe('custom_fr_voice_1234')
        ->and($post->fresh()->getMedia('video_audio')->sole()->getCustomProperty('words'))->toEqual([['word' => 'Bonjour', 'start' => 0.0, 'end' => 0.4]]);
});

it('extracts word timings and sends language_code and prosody context to ElevenLabs', function () {
    app(ProviderCredentials::class)->add('eleven', 'xi-test-key');
    Http::preventStrayRequests();
    Http::fake([
        'api.elevenlabs.io/v1/text-to-speech/*/with-timestamps*' => Http::response([
            'audio_base64' => base64_encode('fake-mp3-bytes'),
            'alignment' => [
                'characters' => ['B', 'o', 'n', 'j', 'o', 'u', 'r', ' ', 't', 'o', 'i'],
                'character_start_times_seconds' => [0.0, 0.05, 0.1, 0.15, 0.2, 0.25, 0.3, 0.35, 0.4, 0.45, 0.5],
                'character_end_times_seconds' => [0.05, 0.1, 0.15, 0.2, 0.25, 0.3, 0.35, 0.4, 0.45, 0.5, 0.58],
            ],
        ]),
    ]);

    $result = app(VideoAudio::class)->speakWithTimestamps('Bonjour toi', 'Sarah', 'fr-FR', 'Avant.', 'Apres.');

    expect($result['bytes'])->toBe('fake-mp3-bytes')
        ->and($result['words'])->toBe([
            ['word' => 'Bonjour', 'start' => 0.0, 'end' => 0.35],
            ['word' => 'toi', 'start' => 0.4, 'end' => 0.58],
        ]);
    Http::assertSent(fn (Request $request): bool => $request['language_code'] === 'fr'
        && $request['previous_text'] === 'Avant.'
        && $request['next_text'] === 'Apres.');
});

it('queues a fresh take with explicit style and voice mode from the editor', function () {
    [$user, $project] = videoSetup();
    Queue::fake([GenerateSocialPostVideo::class]);
    $post = SocialPost::factory()->instagram()->create(['project_id' => $project->id]);

    $this->actingAs($user)->post(route('social.posts.video.store', $post), [
        'style' => VideoStyle::DataStory->value,
        'voice_mode' => VideoVoiceMode::MusicOnly->value,
        'fresh' => true,
    ])->assertSessionHasNoErrors();

    Queue::assertPushed(GenerateSocialPostVideo::class, fn (GenerateSocialPostVideo $job): bool => $job->post->is($post)
        && $job->style === VideoStyle::DataStory
        && $job->voiceMode === VideoVoiceMode::MusicOnly
        && $job->fresh === true);
});
