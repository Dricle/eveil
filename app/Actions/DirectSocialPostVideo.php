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
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Files\Image;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Directs, voices, visually reviews, and renders the short video that goes out
 * with a social post.
 *
 * Picks a distinct `VideoStyle` archetype (rotating away from recent videos on
 * the project unless the user chose one), optionally generates up to 2 bespoke
 * B-roll visuals via `ImageGenerator`, generates language-aware voiceover lines
 * with prosody continuity and word-level timestamps via `VideoAudio`, renders
 * the MP4 with `VideoRenderer`, and optionally runs a fast vision check via
 * `VideoCritic` to catch layout or contrast defects before saving.
 */
class DirectSocialPostVideo
{
    private const MAX_SCREENSHOTS = 6;

    private const ATTEMPTS = 2;

    private const MAX_EXAMPLES = 3;

    private const MAX_VISUALS = 2;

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

        if ($project->brand_style === null) {
            $this->adoptSiteBrand->handle($project);
            $project->unsetRelation('media');
        }

        $revising = ! $fresh && $feedback !== null && $post->video_composition !== null;
        $assets = $project->videoAssets(self::MAX_SCREENSHOTS, $revising ? $post->video_composition : null);

        /** @var Collection<string, Media> $screenshots */
        $screenshots = collect($assets)->except('logo');

        $existingVisuals = $this->existingVisuals($post);
        $baseRenderAssets = [...$assets, ...$existingVisuals];

        $preferences = is_array($project->video_preferences) ? $project->video_preferences : [];
        $resolvedStyle = $this->resolveStyle($post, $preferences, $style, $revising, $screenshots->isNotEmpty());
        $resolvedVoiceMode = $this->resolveVoiceMode($preferences, $voiceMode);
        $customVoiceId = is_string($preferences['voice_id'] ?? null) && trim($preferences['voice_id']) !== ''
            ? trim($preferences['voice_id'])
            : null;
        $captions = (bool) ($preferences['captions'] ?? true);

        $stillTimes = $revising ? $this->stillTimes($at) : [];
        $stills = $revising ? $this->stills($post, $baseRenderAssets, $stillTimes, $captions) : [];

        $examples = $project->brandAssets(BrandAssetKind::Example)->sortByDesc('id')->take(self::MAX_EXAMPLES)->values();
        $stored = fn (Media $media): Image => Image::fromStorage($media->getPathRelativeToRoot(), $media->disk);

        // In the order the director is told: screenshots, logo, style examples, stills.
        $baseImages = [
            ...$screenshots->map($stored)->values()->all(),
            ...(isset($assets['logo']) ? [$stored($assets['logo'])] : []),
            ...$examples->map($stored)->all(),
        ];
        $images = [
            ...$baseImages,
            ...array_map(fn (string $png): Image => Image::fromBase64(base64_encode($png), 'image/png'), $stills),
        ];

        $brand = $this->brand($project, $assets['logo'] ?? null);
        $recentConcepts = $this->recentConcepts($post);
        $recentStyles = $this->recentStyles($post);
        $screenshotMeta = $screenshots->map(fn (Media $media): array => [
            'description' => (string) ($media->getCustomProperty('description') ?: $media->name),
            ...$this->size($media),
        ])->all();

        $current = $revising ? $post->video_composition : null;
        $error = null;
        $voiced = $this->audio->available();
        $canGenerateVisuals = $this->canGenerateVisuals();

        // Keep track of pre-existing media so a failed attempt leaves the prior version untouched.
        $keptAudio = $post->getMedia('video_audio')->pluck('id');
        $keptVisuals = $post->getMedia('video_visuals')->pluck('id');

        foreach (range(1, self::ATTEMPTS) as $attempt) {
            $director = new VideoDirector(
                $project,
                $post->platform,
                $post->body,
                trim((string) $post->video_brief) ?: $post->body,
                $screenshotMeta,
                isset($assets['logo']),
                $recentConcepts,
                $images,
                $current,
                $feedback,
                $at,
                $stills === [] ? [] : $stillTimes,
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
            );

            $structured = $director->direct()->structured;
            $composition = trim((string) ($structured['composition'] ?? ''));
            $audioFailure = null;

            $visuals = $this->visualsFor($post, is_array($structured['visuals'] ?? null) ? $structured['visuals'] : [], $canGenerateVisuals, $existingVisuals);
            $renderAssets = [...$assets, ...$visuals];

            try {
                $audio = $voiced ? $this->audioFor($post, $composition, $renderAssets, $customVoiceId, $captions, $audioFailure) : [];
                $file = $this->renderer->render($composition, $post->platform->videoFormat(), $renderAssets, $audio, $captions);
            } catch (VideoRenderFailed $e) {
                if ($attempt === self::ATTEMPTS) {
                    $post->media()->where('collection_name', 'video_audio')->whereNotIn('id', $keptAudio)->get()->each->delete();
                    $post->media()->where('collection_name', 'video_visuals')->whereNotIn('id', $keptVisuals)->get()->each->delete();

                    throw $e;
                }

                $current = $composition;
                $error = Str::limit($e->getMessage(), 2000);

                continue;
            }

            // Optional vision self-review on fresh videos: catches clipped text,
            // unreadable contrast, blank scenes or plain slide-deck fallbacks.
            if (! $revising) {
                [$composition, $structured, $file, $audio, $visuals, $audioFailure] = $this->polishIfNeeded(
                    $post,
                    $resolvedStyle,
                    $resolvedVoiceMode,
                    $composition,
                    $structured,
                    $file,
                    $assets,
                    $visuals,
                    $audio,
                    $audioFailure,
                    $screenshotMeta,
                    $recentConcepts,
                    $recentStyles,
                    $baseImages,
                    $brand,
                    $examples->count(),
                    $voiced,
                    $canGenerateVisuals,
                    $customVoiceId,
                    $captions,
                );
            }

            $video = $post->addMedia($file)
                ->usingFileName(Str::uuid().'.mp4')
                ->toMediaCollection('videos');

            $post->update([
                'video_composition' => $composition,
                'video_media_id' => $video->id,
                'publish_video' => true,
                'video_revisions' => [
                    ...($post->video_revisions ?? []),
                    [
                        'feedback' => $feedback,
                        'at' => $at,
                        'summary' => (string) ($structured['summary'] ?? ''),
                        'concept' => (string) ($structured['concept'] ?? ''),
                        'style' => $resolvedStyle->value,
                        'voice_mode' => $director->resolvedVoiceMode()->value,
                        'created_at' => now()->toIso8601String(),
                    ],
                ],
                'last_error' => $audioFailure === null ? null : "Made without its voice and music: {$audioFailure} Ask for a new version to try again.",
            ]);

            if ($audioFailure === null) {
                $this->dropUnusedAudio($post, $audio);
            }
            $this->dropUnusedVisuals($post, $visuals, $composition);

            return;
        }
    }

    /**
     * Runs `VideoCritic` on 3 sampled frames of a freshly rendered video. If
     * the critic flags concrete visual defects, runs one targeted polish pass
     * on `VideoDirector` and re-renders. Any failure falls back cleanly to the
     * first rendered file.
     *
     * @param  array<string, mixed>  $structured
     * @param  array<string, Media>  $assets
     * @param  array<string, Media>  $visuals
     * @param  array{voices?: array<string, Media>, music?: Media|null}  $audio
     * @param  array<string, array{description: string, width: int, height: int}>  $screenshotMeta
     * @param  array<int, string>  $recentConcepts
     * @param  array<int, string>  $recentStyles
     * @param  array<int, Image>  $baseImages
     * @param  array{logo_colors: array<int, string>, site_colors: array<int, string>, site_fonts: array<int, string>}  $brand
     * @return array{0: string, 1: array<string, mixed>, 2: string, 3: array{voices?: array<string, Media>, music?: Media|null}, 4: array<string, Media>, 5: string|null}
     */
    private function polishIfNeeded(
        SocialPost $post,
        VideoStyle $style,
        VideoVoiceMode $voiceMode,
        string $composition,
        array $structured,
        string $file,
        array $assets,
        array $visuals,
        array $audio,
        ?string $audioFailure,
        array $screenshotMeta,
        array $recentConcepts,
        array $recentStyles,
        array $baseImages,
        array $brand,
        int $exampleCount,
        bool $voiced,
        bool $canGenerateVisuals,
        ?string $customVoiceId,
        bool $captions,
    ): array {
        $renderAssets = [...$assets, ...$visuals];
        $sampleTimes = [1.8, 5.5, 9.5];

        try {
            $pngs = $this->renderer->stills($composition, $post->platform->videoFormat(), $renderAssets, $sampleTimes, $audio['voices'] ?? [], $captions);
        } catch (Throwable) {
            return [$composition, $structured, $file, $audio, $visuals, $audioFailure];
        }

        if ($pngs === []) {
            return [$composition, $structured, $file, $audio, $visuals, $audioFailure];
        }

        $stillImages = array_map(fn (string $png): Image => Image::fromBase64(base64_encode($png), 'image/png'), $pngs);

        try {
            $review = (new VideoCritic($post->project, $style, $stillImages, $sampleTimes, array_keys($audio['voices'] ?? [])))->review()->structured;
        } catch (Throwable $e) {
            report($e);

            return [$composition, $structured, $file, $audio, $visuals, $audioFailure];
        }

        $issues = trim((string) ($review['issues'] ?? ''));

        if (($review['pass'] ?? true) === true || $issues === '') {
            return [$composition, $structured, $file, $audio, $visuals, $audioFailure];
        }

        try {
            $polished = (new VideoDirector(
                $post->project,
                $post->platform,
                $post->body,
                trim((string) $post->video_brief) ?: $post->body,
                $screenshotMeta,
                isset($assets['logo']),
                $recentConcepts,
                [...$baseImages, ...$stillImages],
                $composition,
                null,
                null,
                $sampleTimes,
                $post->video_revisions ?? [],
                null,
                $voiced,
                $brand,
                $exampleCount,
                $style,
                $voiceMode,
                $canGenerateVisuals,
                $customVoiceId,
                $captions,
                $recentStyles,
                $issues,
            ))->direct()->structured;

            $newComposition = trim((string) ($polished['composition'] ?? ''));
            if ($newComposition === '') {
                return [$composition, $structured, $file, $audio, $visuals, $audioFailure];
            }

            $newVisuals = $this->visualsFor($post, is_array($polished['visuals'] ?? null) ? $polished['visuals'] : [], $canGenerateVisuals, $visuals);
            $newRenderAssets = [...$assets, ...$newVisuals];
            $newAudioFailure = null;
            $newAudio = $voiced ? $this->audioFor($post, $newComposition, $newRenderAssets, $customVoiceId, $captions, $newAudioFailure) : [];
            $newFile = $this->renderer->render($newComposition, $post->platform->videoFormat(), $newRenderAssets, $newAudio, $captions);

            @unlink($file);

            return [$newComposition, $polished, $newFile, $newAudio, $newVisuals, $newAudioFailure];
        } catch (Throwable $e) {
            report($e);

            return [$composition, $structured, $file, $audio, $visuals, $audioFailure];
        }
    }

    /**
     * Generates up to 2 optional bespoke B-roll visuals requested by
     * `VideoDirector`, reusing cached visuals on the post when unchanged.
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
     * Voice lines (with prosody continuity, language code, and word timestamps)
     * and instrumental background music, reused when unchanged across versions.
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

        $narrator = $customVoiceId
            ?? (isset(VideoAudio::NARRATORS[$manifest['narrator'] ?? ''])
                ? (string) $manifest['narrator']
                : (string) ($kept->first(fn (Media $media): bool => $media->hasCustomProperty('narrator'))?->getCustomProperty('narrator') ?? array_rand(VideoAudio::NARRATORS)));

        $language = $post->project->default_language;
        $lines = array_values($manifest['voices']);

        try {
            foreach ($lines as $index => $text) {
                $previous = $lines[$index - 1] ?? null;
                $next = $lines[$index + 1] ?? null;

                $audio['voices'][$text] = $kept->first(fn (Media $media): bool => $media->getCustomProperty('voice') === $text && $media->getCustomProperty('narrator') === $narrator)
                    ?? $this->speak($post, $text, $narrator, $language, $previous, $next);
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
            report($e);
            $failure = Str::limit($e->getMessage(), 300);

            return [];
        }

        return $audio;
    }

    /**
     * @param  array{voices?: array<string, Media>, music?: Media|null}  $audio
     */
    private function dropUnusedAudio(SocialPost $post, array $audio): void
    {
        $used = collect($audio['voices'] ?? [])->push($audio['music'] ?? null)->filter()->map->id;

        $post->media()->where('collection_name', 'video_audio')->whereNotIn('id', $used)->get()->each->delete();
    }

    private function speak(SocialPost $post, string $text, string $narrator, ?string $language, ?string $previousText, ?string $nextText): Media
    {
        $spoken = $this->audio->speakWithTimestamps($text, $narrator, $language, $previousText, $nextText);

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
     * @param  array<string, mixed>  $preferences
     */
    private function resolveStyle(SocialPost $post, array $preferences, ?VideoStyle $override, bool $revising, bool $hasScreenshots): VideoStyle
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

        return VideoStyle::pickNext($allowed, $this->recentStyles($post), $hasScreenshots);
    }

    /**
     * @param  array<string, mixed>  $preferences
     */
    private function resolveVoiceMode(array $preferences, ?VideoVoiceMode $override): VideoVoiceMode
    {
        if ($override !== null) {
            return $override;
        }

        return VideoVoiceMode::tryFrom((string) ($preferences['voice_mode'] ?? '')) ?? VideoVoiceMode::Auto;
    }

    private function canGenerateVisuals(): bool
    {
        return $this->credentials->isConfigured($this->agentSettings->providerName(ImageGenerator::slug()));
    }

    /**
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
