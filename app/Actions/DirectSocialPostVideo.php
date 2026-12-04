<?php

namespace App\Actions;

use App\Ai\Agents\ImageGenerator;
use App\Ai\Agents\VideoCritic;
use App\Ai\Agents\VideoDirector;
use App\Ai\AgentSettings;
use App\Ai\ProviderCredentials;
use App\Enums\BrandAssetKind;
use App\Enums\ImageFormat;
use App\Enums\VideoStyle;
use App\Enums\VideoVoiceMode;
use App\Models\Project;
use App\Models\SocialPost;
use App\Services\Video\BrandStyle;
use App\Services\Video\VideoAudio;
use App\Services\Video\VideoRenderer;
use App\Services\Video\VideoRenderFailed;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Files\Image;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Makes, or remakes, the video that goes out with a post: `VideoDirector`
 * writes the script in one `VideoStyle` archetype, `VideoRenderer` films it,
 * and the file replaces the previous one in the post's `videos` collection.
 *
 * The archetype rotates away from the project's last videos unless the user
 * picked one, so consecutive videos do not look like the same production.
 *
 * With `$feedback`, it is a revision of the current video: the director gets
 * its script back, what the user said, and stills of the video around the
 * second they paused at. A script that does not build goes back to the
 * director once with the error; a second failure is the caller's to report.
 * `$fresh` drops the current script and starts over, feedback or not.
 *
 * A first take is shown to `VideoCritic` before it is saved. When it names a
 * visible defect, the director gets one polish pass, which the user is not
 * charged for: they asked for one video, and the second call is Eveil
 * checking its own work.
 *
 * When the instance has an ElevenLabs key, the script may also speak and
 * carry music: those are made between building the script and filming it.
 * When it has an image provider, the director may ask for up to two B-roll
 * visuals, made the same way and kept on the post.
 */
class DirectSocialPostVideo
{
    /**
     * Screenshots shown to the director, newest first: each one is read as
     * an image, which is where most of the call's input goes.
     */
    private const MAX_SCREENSHOTS = 6;

    private const ATTEMPTS = 2;

    /**
     * Style examples shown to the director beside the logo, newest first.
     */
    private const MAX_EXAMPLES = 3;

    /**
     * B-roll images the director may ask for, each one an image generation.
     */
    private const MAX_VISUALS = 2;

    /**
     * Where the critic looks: spread over the first ten seconds, which every
     * video has, since the shortest is twelve.
     */
    private const CRITIC_TIMES = [1.8, 5.5, 9.5];

    public function __construct(
        private VideoRenderer $renderer,
        private VideoAudio $audio,
        private BrandStyle $style,
        private AdoptSiteBrand $adoptSiteBrand,
        private ProviderCredentials $credentials,
        private AgentSettings $agentSettings,
    ) {}

    /**
     * @throws VideoRenderFailed when neither attempt built
     */
    public function handle(
        SocialPost $post,
        ?string $feedback = null,
        ?float $at = null,
        ?VideoStyle $style = null,
        ?VideoVoiceMode $voiceMode = null,
        bool $fresh = false,
    ): void {
        $project = $post->project;

        // A project analysed before its brand was kept: read once, now, so
        // this video already has its logo and colours.
        if ($project->brand_style === null) {
            $this->adoptSiteBrand->handle($project);
            $project->unsetRelation('media');
        }

        $revising = ! $fresh && $feedback !== null && $post->video_composition !== null;
        $assets = $project->videoAssets(self::MAX_SCREENSHOTS, $revising ? $post->video_composition : null);

        /** @var Collection<string, Media> $screenshots */
        $screenshots = collect($assets)->except('logo');
        $existingVisuals = $this->existingVisuals($post);

        $preferences = is_array($project->video_preferences) ? $project->video_preferences : [];
        $recentStyles = $this->recentStyles($post);
        $resolvedStyle = $this->resolveStyle($post, $preferences, $style, $revising, $screenshots->isNotEmpty(), $recentStyles);
        $resolvedVoiceMode = $voiceMode ?? VideoVoiceMode::tryFrom((string) ($preferences['voice_mode'] ?? '')) ?? VideoVoiceMode::Auto;
        $customVoiceId = is_string($preferences['voice_id'] ?? null) && trim($preferences['voice_id']) !== '' ? trim($preferences['voice_id']) : null;
        $captions = (bool) ($preferences['captions'] ?? true);

        $stillTimes = $revising ? $this->stillTimes($at) : [];
        $stills = $revising ? $this->stills($post, [...$assets, ...$existingVisuals], $stillTimes, $captions) : [];

        $examples = $project->brandAssets(BrandAssetKind::Example)->sortByDesc('id')->take(self::MAX_EXAMPLES)->values();
        $stored = fn (Media $media): Image => Image::fromStorage($media->getPathRelativeToRoot(), $media->disk);
        $png = fn (string $png): Image => Image::fromBase64(base64_encode($png), 'image/png');

        // In the order the director is told: screenshots, logo, style examples, stills.
        $baseImages = [
            ...$screenshots->map($stored)->values()->all(),
            ...(isset($assets['logo']) ? [$stored($assets['logo'])] : []),
            ...$examples->map($stored)->all(),
        ];

        $voiced = $this->audio->available();
        $canGenerateVisuals = $this->canGenerateVisuals();
        $screenshotMeta = $screenshots->map(fn (Media $media): array => [
            'description' => (string) ($media->getCustomProperty('description') ?: $media->name),
            ...$this->size($media),
        ])->all();
        $brand = $this->brand($project, $assets['logo'] ?? null);
        $recentConcepts = $this->recentConcepts($post);

        // Everything but what changes between the first take, a retry after a
        // build error, and the polish pass.
        $director = fn (array $stillImages, array $times, ?string $current, ?string $error, ?string $criticIssues): VideoDirector => new VideoDirector(
            $project,
            $post->platform,
            $post->body,
            trim((string) $post->video_brief) ?: $post->body,
            $screenshotMeta,
            isset($assets['logo']),
            $recentConcepts,
            [...$baseImages, ...array_map($png, $stillImages)],
            $current,
            $criticIssues === null ? $feedback : null,
            $criticIssues === null ? $at : null,
            $stillImages === [] ? [] : $times,
            $post->video_revisions ?? [],
            $error,
            $voiced,
            $brand,
            $examples->count(),
            $resolvedStyle,
            $resolvedVoiceMode,
            $canGenerateVisuals,
            $customVoiceId,
            $captions,
            $recentStyles,
            $criticIssues,
        );

        // A script turned into a file: its visuals, its voice and music, then the film.
        $film = function (array $structured, array $visualsBefore) use ($post, $assets, $voiced, $canGenerateVisuals, $customVoiceId, $captions): array {
            $composition = trim((string) ($structured['composition'] ?? ''));
            $visuals = $this->visualsFor($post, is_array($structured['visuals'] ?? null) ? $structured['visuals'] : [], $canGenerateVisuals, $visualsBefore);
            $renderAssets = [...$assets, ...$visuals];
            $audioFailure = null;
            $audio = $voiced ? $this->audioFor($post, $composition, $renderAssets, $customVoiceId, $captions, $audioFailure) : [];

            return [
                'structured' => $structured,
                'composition' => $composition,
                'visuals' => $visuals,
                'audio' => $audio,
                'audioFailure' => $audioFailure,
                'file' => $this->renderer->render($composition, $post->platform->videoFormat(), $renderAssets, $audio, $captions),
            ];
        };

        $effectiveVoiceMode = $director([], [], null, null, null)->resolvedVoiceMode();
        $current = $revising ? $post->video_composition : null;
        $error = null;
        // The current version's audio and visuals: what a failed revision must leave alone, and alone.
        $keptAudio = $post->getMedia('video_audio')->pluck('id');
        $keptVisuals = $post->getMedia('video_visuals')->pluck('id');

        foreach (range(1, self::ATTEMPTS) as $attempt) {
            $structured = $director($stills, $stillTimes, $current, $error, null)->direct()->structured;

            try {
                $take = $film($structured, $existingVisuals);
            } catch (VideoRenderFailed $e) {
                if ($attempt === self::ATTEMPTS) {
                    $post->media()->where('collection_name', 'video_audio')->whereNotIn('id', $keptAudio)->get()->each->delete();
                    $post->media()->where('collection_name', 'video_visuals')->whereNotIn('id', $keptVisuals)->get()->each->delete();

                    throw $e;
                }

                $current = trim((string) ($structured['composition'] ?? ''));
                $error = Str::limit($e->getMessage(), 2000);

                continue;
            }

            // A revision already carries what the user saw and said; a first
            // take nobody has looked at yet gets the critic's eyes.
            if (! $revising) {
                $take = $this->polished($post, $resolvedStyle, $take, $assets, $captions, $director, $film);
            }

            $video = $post->addMedia($take['file'])
                ->usingFileName(Str::uuid().'.mp4')
                ->toMediaCollection('videos');

            $post->update([
                'video_composition' => $take['composition'],
                'video_media_id' => $video->id,
                // The user just asked for it: it is what goes out, until they pick an image.
                'publish_video' => true,
                'video_revisions' => [
                    ...($post->video_revisions ?? []),
                    [
                        'feedback' => $feedback,
                        'at' => $at,
                        'summary' => (string) ($take['structured']['summary'] ?? ''),
                        'concept' => (string) ($take['structured']['concept'] ?? ''),
                        'style' => $resolvedStyle->value,
                        'voice_mode' => $effectiveVoiceMode->value,
                        'created_at' => now()->toIso8601String(),
                    ],
                ],
                'last_error' => $take['audioFailure'] === null ? null : "Made without its voice and music: {$take['audioFailure']} Ask for a new version to try again.",
            ]);

            if ($take['audioFailure'] === null) {
                $this->dropUnusedAudio($post, $take['audio']);
            }
            $this->dropUnusedVisuals($post, $take['visuals'], $take['composition']);

            return;
        }
    }

    /**
     * The take that goes out: the first one, unless `VideoCritic` sees a
     * defect in its stills, then the director's one polish pass on it. Never
     * charged to the user, and best effort: whatever fails on the way, the
     * first take still goes out.
     *
     * The polish pass reuses the first take's visuals rather than asking for
     * new images, so fixing a clipped line never pays for a new picture.
     *
     * @param  array{structured: array<string, mixed>, composition: string, visuals: array<string, Media>, audio: array{voices?: array<string, Media>, music?: Media|null}, audioFailure: string|null, file: string}  $take
     * @param  array<string, Media>  $assets
     * @param  Closure(array<int, string>, array<int, float>, ?string, ?string, ?string): VideoDirector  $director
     * @param  Closure(array<string, mixed>, array<string, Media>): array{structured: array<string, mixed>, composition: string, visuals: array<string, Media>, audio: array{voices?: array<string, Media>, music?: Media|null}, audioFailure: string|null, file: string}  $film
     * @return array{structured: array<string, mixed>, composition: string, visuals: array<string, Media>, audio: array{voices?: array<string, Media>, music?: Media|null}, audioFailure: string|null, file: string}
     */
    private function polished(SocialPost $post, VideoStyle $style, array $take, array $assets, bool $captions, Closure $director, Closure $film): array
    {
        try {
            $stills = $this->renderer->stills($take['composition'], $post->platform->videoFormat(), [...$assets, ...$take['visuals']], self::CRITIC_TIMES, $take['audio']['voices'] ?? [], $captions);

            if ($stills === []) {
                return $take;
            }

            $review = (new VideoCritic(
                $post->project,
                $style,
                array_map(fn (string $png): Image => Image::fromBase64(base64_encode($png), 'image/png'), $stills),
                self::CRITIC_TIMES,
                array_keys($take['audio']['voices'] ?? []),
            ))->review()->structured;

            $issues = trim((string) ($review['issues'] ?? ''));

            if (($review['pass'] ?? true) === true || $issues === '') {
                return $take;
            }

            $structured = $director($stills, self::CRITIC_TIMES, $take['composition'], null, $issues)->withoutCharge()->direct()->structured;

            if (trim((string) ($structured['composition'] ?? '')) === '') {
                return $take;
            }

            // No new images on a polish pass: the visuals it may use are the first take's.
            $polished = $film([...$structured, 'visuals' => []], $take['visuals']);
        } catch (Throwable $e) {
            report($e);

            return $take;
        }

        @unlink($take['file']);

        return $polished;
    }

    /**
     * The B-roll the script asks for, at most `MAX_VISUALS`, each made once
     * and kept on the post: a new version asking for the same picture with
     * the same brief reuses it rather than paying for it again. Best effort:
     * a picture that fails is left out, and the script falls back on its
     * screenshots and type.
     *
     * @param  array<int, array{name?: string, brief?: string, format?: string}>  $requested
     * @param  array<string, Media>  $existing
     * @return array<string, Media>
     */
    private function visualsFor(SocialPost $post, array $requested, bool $canGenerate, array $existing): array
    {
        $visuals = $existing;

        if (! $canGenerate || $requested === []) {
            return $visuals;
        }

        $kept = $post->getMedia('video_visuals');
        $references = $post->project->imageReferences();

        foreach (array_slice($requested, 0, self::MAX_VISUALS) as $item) {
            $name = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($item['name'] ?? ''));
            $brief = trim((string) ($item['brief'] ?? ''));

            if ($name === '' || $brief === '') {
                continue;
            }

            $cached = $kept->first(fn (Media $media): bool => $media->getCustomProperty('name') === $name && $media->getCustomProperty('brief') === $brief);
            if ($cached !== null) {
                $visuals[$name] = $cached;

                continue;
            }

            $format = ImageFormat::tryFrom((string) ($item['format'] ?? '')) ?? $post->platform->videoFormat();

            try {
                $jpeg = (new ImageGenerator(
                    $post->project,
                    'a cinematic visual scene inside a short social video (no text, no logos)',
                    $brief,
                    format: $format,
                    references: $references,
                ))->generate();

                $visuals[$name] = $post->addMediaFromString($jpeg)
                    ->usingFileName(Str::uuid().'.jpg')
                    ->withCustomProperties(['name' => $name, 'brief' => $brief])
                    ->toMediaCollection('video_visuals');
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $visuals;
    }

    /**
     * @return array<string, Media>
     */
    private function existingVisuals(SocialPost $post): array
    {
        return $post->getMedia('video_visuals')
            ->filter(fn (Media $media): bool => $media->hasCustomProperty('name'))
            ->mapWithKeys(fn (Media $media): array => [(string) $media->getCustomProperty('name') => $media])
            ->all();
    }

    /**
     * Once the new version is saved, and only then: a version that failed
     * leaves the current one its pictures.
     *
     * @param  array<string, Media>  $visuals
     */
    private function dropUnusedVisuals(SocialPost $post, array $visuals, string $composition): void
    {
        $used = collect($visuals)
            ->filter(fn (Media $media, string $name): bool => str_contains($composition, $name))
            ->map->id;

        $post->media()->where('collection_name', 'video_visuals')->whereNotIn('id', $used)->get()->each->delete();
    }

    /**
     * The voice lines and the music the script asks for, as files on the
     * post. Each is made once and kept: a new version that keeps a line or
     * the music reuses it rather than paying for it again, and whatever the
     * new script no longer uses is dropped. Best effort: when ElevenLabs
     * fails, the video goes out with its type and sounds alone.
     *
     * The voices come first: each line's length can lengthen its scene, so
     * the music is asked for at the video's final length.
     *
     * A project's own voice (`video_preferences.voice_id`) is tried first.
     * ElevenLabs only reads a voice the instance's key can see: a voice made
     * in the user's own ElevenLabs account is not one of them on the cloud,
     * so a voice that does not answer falls back to one of `NARRATORS`
     * rather than leaving the video silent.
     *
     * @param  array<string, Media>  $assets
     * @return array{voices?: array<string, Media>, music?: Media|null}
     *
     * @throws VideoRenderFailed when the script does not build
     */
    private function audioFor(SocialPost $post, string $composition, array $assets, ?string $customVoiceId, bool $captions, ?string &$failure = null): array
    {
        $kept = $post->getMedia('video_audio');
        $audio = ['voices' => [], 'music' => null];
        $manifest = $this->renderer->manifest($composition, $post->platform->videoFormat(), $assets, [], $captions);
        // A script that names no narrator, or one that does not exist: the
        // voice it already had, so its lines are not paid for again, else any.
        $catalogNarrator = isset(VideoAudio::NARRATORS[$manifest['narrator'] ?? ''])
            ? (string) $manifest['narrator']
            : (string) ($kept->first(fn (Media $media): bool => isset(VideoAudio::NARRATORS[$media->getCustomProperty('narrator', '')]))?->getCustomProperty('narrator') ?? array_rand(VideoAudio::NARRATORS));
        $lines = array_values($manifest['voices']);

        try {
            try {
                $audio['voices'] = $this->voices($post, $lines, $customVoiceId ?? $catalogNarrator, $kept);
            } catch (Throwable $e) {
                if ($customVoiceId === null) {
                    throw $e;
                }

                report($e);
                $audio['voices'] = $this->voices($post, $lines, $catalogNarrator, $kept);
            }

            $manifest = $this->renderer->manifest($composition, $post->platform->videoFormat(), $assets, $audio['voices'], $captions);

            if ($manifest['music'] !== null) {
                $audio['music'] = $kept->first(fn (Media $media): bool => $media->getCustomProperty('music') === $manifest['music'] && $media->getCustomProperty('seconds') >= $manifest['duration'])
                    ?? $post->addMediaFromString($this->audio->compose($manifest['music'], $manifest['duration']))
                        ->usingFileName(Str::uuid().'.mp3')
                        ->withCustomProperties(['music' => $manifest['music'], 'seconds' => $manifest['duration']])
                        ->toMediaCollection('video_audio');
            }
        } catch (Throwable $e) {
            // The video still goes out, silent, but nobody is left to guess why.
            report($e);
            $failure = Str::limit($e->getMessage(), 300);

            return [];
        }

        return $audio;
    }

    /**
     * Every line read by one narrator, each with the lines around it so the
     * reading flows from scene to scene instead of sounding stitched.
     *
     * @param  array<int, string>  $lines
     * @param  Collection<int, Media>  $kept
     * @return array<string, Media>
     */
    private function voices(SocialPost $post, array $lines, string $narrator, Collection $kept): array
    {
        $voices = [];

        foreach ($lines as $index => $text) {
            $voices[$text] = $kept->first(fn (Media $media): bool => $media->getCustomProperty('voice') === $text && $media->getCustomProperty('narrator') === $narrator)
                ?? $this->speak($post, $text, $narrator, $lines[$index - 1] ?? null, $lines[$index + 1] ?? null);
        }

        return $voices;
    }

    /**
     * Once the new version is saved, and only then: a version that failed
     * leaves the current one its voice and music.
     *
     * @param  array{voices?: array<string, Media>, music?: Media|null}  $audio
     */
    private function dropUnusedAudio(SocialPost $post, array $audio): void
    {
        $used = collect($audio['voices'] ?? [])->push($audio['music'] ?? null)->filter()->map->id;

        $post->media()->where('collection_name', 'video_audio')->whereNotIn('id', $used)->get()->each->delete();
    }

    /**
     * One voice line, kept on the post with how long it reads and when each
     * word lands, which the captions follow.
     */
    private function speak(SocialPost $post, string $text, string $narrator, ?string $previousText, ?string $nextText): Media
    {
        $spoken = $this->audio->speakWithTimestamps($text, $narrator, $post->project->default_language, $previousText, $nextText);

        return $post->addMediaFromString($spoken['bytes'])
            ->usingFileName(Str::uuid().'.mp3')
            ->withCustomProperties([
                'voice' => $text,
                'narrator' => $narrator,
                'seconds' => $spoken['seconds'],
                'words' => $spoken['words'],
            ])
            ->toMediaCollection('video_audio');
    }

    /**
     * The user's pick first; a revision keeps the style it revises; anything
     * else rotates away from the project's last videos, among the styles its
     * settings allow.
     *
     * @param  array<string, mixed>  $preferences
     * @param  array<int, string>  $recentStyles
     */
    private function resolveStyle(SocialPost $post, array $preferences, ?VideoStyle $override, bool $revising, bool $hasScreenshots, array $recentStyles): VideoStyle
    {
        if ($override !== null) {
            return $override;
        }

        if ($revising) {
            $lastStyle = VideoStyle::tryFrom((string) (Arr::last($post->video_revisions ?? [])['style'] ?? ''));
            if ($lastStyle !== null) {
                return $lastStyle;
            }
        }

        $rawStyles = is_array($preferences['styles'] ?? null) ? $preferences['styles'] : [];
        $allowed = array_values(array_filter(array_map(
            fn (mixed $value): ?VideoStyle => is_string($value) ? VideoStyle::tryFrom($value) : null,
            $rawStyles,
        )));

        return VideoStyle::pickNext($allowed, $recentStyles, $hasScreenshots);
    }

    /**
     * Whether the instance can draw: a key for the provider the image agent
     * is set to. Without one the director is told to ask for no visuals.
     */
    private function canGenerateVisuals(): bool
    {
        return $this->credentials->isConfigured($this->agentSettings->providerName(ImageGenerator::slug()));
    }

    /**
     * What the brand looks like, as hints beside the images: the logo's
     * colours, and the colours and fonts its homepage declares. Both are read
     * once and kept; the logo's here, for a logo from before that.
     *
     * @return array{logo_colors: array<int, string>, site_colors: array<int, string>, site_fonts: array<int, string>}
     */
    private function brand(Project $project, ?Media $logo): array
    {
        if ($logo !== null && ! $logo->hasCustomProperty('colors')) {
            $logo->setCustomProperty('colors', $this->style->palette((string) stream_get_contents($logo->stream())))->save();
        }

        return [
            'logo_colors' => $logo?->getCustomProperty('colors') ?? [],
            'site_colors' => $project->brand_style['colors'] ?? [],
            'site_fonts' => $project->brand_style['fonts'] ?? [],
        ];
    }

    /**
     * Around the second the user paused at, or spread over the video when
     * they said nothing about when.
     *
     * @return array<int, float>
     */
    private function stillTimes(?float $at): array
    {
        if ($at === null) {
            return [1.5, 5.0, 9.0, 14.0];
        }

        return array_values(array_unique([max(0.0, round($at - 0.6, 2)), round($at, 2), round($at + 0.8, 2)]));
    }

    /**
     * Best effort: without stills the director still has its script and
     * the user's words. Staged with the current voice lines, so its scenes
     * are as long as in the video the user paused.
     *
     * @param  array<string, Media>  $assets
     * @param  array<int, float>  $times
     * @return array<int, string>
     */
    private function stills(SocialPost $post, array $assets, array $times, bool $captions): array
    {
        $voices = $post->getMedia('video_audio')
            ->filter(fn (Media $media): bool => $media->hasCustomProperty('voice'))
            ->keyBy(fn (Media $media): string => (string) $media->getCustomProperty('voice'))
            ->all();

        try {
            return $this->renderer->stills((string) $post->video_composition, $post->platform->videoFormat(), $assets, $times, $voices, $captions);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array{width: int, height: int}
     */
    private function size(Media $media): array
    {
        $size = @getimagesizefromstring((string) stream_get_contents($media->stream()));

        return ['width' => (int) ($size[0] ?? 0), 'height' => (int) ($size[1] ?? 0)];
    }

    /**
     * What this project's last videos were, each by the concept its latest
     * version named: one line apiece, which the director weighs better than
     * whole scripts, so more of them fit.
     *
     * @return array<int, string>
     */
    private function recentConcepts(SocialPost $post): array
    {
        return SocialPost::query()
            ->where('project_id', $post->project_id)
            ->whereNotNull('video_composition')
            ->whereKeyNot($post->id)
            ->latest()
            ->limit(8)
            ->pluck('video_revisions')
            ->map(fn (?array $revisions): string => (string) (Arr::last($revisions ?? [])['concept'] ?? ''))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The archetype of this project's last videos, newest first: what the
     * rotation steers away from.
     *
     * @return array<int, string>
     */
    private function recentStyles(SocialPost $post): array
    {
        return SocialPost::query()
            ->where('project_id', $post->project_id)
            ->whereNotNull('video_composition')
            ->whereKeyNot($post->id)
            ->latest()
            ->limit(6)
            ->pluck('video_revisions')
            ->map(fn (?array $revisions): string => (string) (Arr::last($revisions ?? [])['style'] ?? ''))
            ->filter()
            ->values()
            ->all();
    }
}
