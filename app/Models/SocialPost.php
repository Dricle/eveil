<?php

namespace App\Models;

use App\Enums\SocialPlatform;
use App\Enums\SocialPostSourceType;
use App\Enums\SocialPostStatus;
use App\Enums\SocialPostVariant;
use App\Models\Concerns\BelongsToProject;
use App\Support\Media\StoresMediaInterface;
use Database\Factories\SocialPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One drafted or published LinkedIn, X, Bluesky or Instagram post. Project-scoped,
 * unlike the account it posts through: the content belongs to one product's
 * voice, not to the organization.
 *
 * `evidence` is what grounded the draft, shown beside the body in the queue.
 * A `client_won` draft is written as a NAMED and an ANONYMIZED sibling in one
 * call, sharing `source_type`/`source_ref`: approving one rejects the other.
 *
 * On a network that needs a picture, the `images` media collection holds
 * every one drawn for this draft (each with the brief it was drawn from in
 * its custom properties) and `image_media_id` the one picked to go out;
 * `image_brief` is what the writer said the picture should show, the
 * starting point of every new one. Empty on the networks that post text only.
 *
 * On any network, in its own shape (`SocialPlatform::videoFormat()`), the
 * writer may also ask for a video in `video_brief`, only when moving pictures
 * genuinely help (a feature shown in action). `VideoDirector` turns it into
 * `video_composition`, a script for `resources/video/runtime.js`, and the
 * rendered file sits in the `videos` collection as `video_media_id`; it
 * goes out instead of the image while `publish_video` is on, which the user
 * turns off by picking an image. `video_revisions` keeps every change the
 * user asked for in the editor, with what was changed. Its voice lines and
 * music, when the instance can make them, sit in `video_audio`, each tagged
 * with its text or its prompt so a new version reuses what it kept.
 *
 * @property int $id
 * @property int $project_id
 * @property SocialPlatform $platform
 * @property int|null $social_account_id
 * @property int|null $agent_run_id
 * @property SocialPostSourceType $source_type
 * @property string|null $source_ref
 * @property SocialPostVariant|null $variant
 * @property string $evidence
 * @property string $body
 * @property string|null $image_brief
 * @property array<int, int>|null $image_reference_ids
 * @property int|null $image_media_id
 * @property string|null $video_brief
 * @property string|null $video_composition
 * @property int|null $video_media_id
 * @property bool $publish_video
 * @property array<int, array{feedback: string|null, at: float|null, summary: string, concept?: string, style?: string|null, voice_mode?: string|null, created_at: string}>|null $video_revisions
 * @property SocialPostStatus $status
 * @property string|null $rejection_reason
 * @property string|null $external_id
 * @property string|null $url
 * @property Carbon|null $published_at
 * @property string|null $last_error
 * @property Carbon|null $promoted_at
 * @property int $likes_count
 * @property Carbon|null $stats_checked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'project_id', 'platform', 'social_account_id', 'agent_run_id',
    'source_type', 'source_ref', 'variant', 'evidence', 'body', 'image_brief', 'image_reference_ids', 'image_media_id',
    'video_brief', 'video_composition', 'video_media_id', 'publish_video', 'video_revisions',
    'status', 'rejection_reason', 'external_id', 'url', 'published_at', 'last_error',
    'promoted_at', 'likes_count', 'stats_checked_at',
])]
class SocialPost extends Model implements HasMedia, StoresMediaInterface
{
    /** @use HasFactory<SocialPostFactory> */
    use BelongsToProject, HasFactory, InteractsWithMedia;

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function mediaOrganizationId(): int
    {
        return $this->project->organization_id;
    }

    public function mediaFeature(): string
    {
        return 'social-posts';
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('images');
        $this->addMediaCollection('videos')->singleFile();
        $this->addMediaCollection('video_audio');
        $this->addMediaCollection('video_visuals');
    }

    /**
     * The image picked to be published with it, one of its `images`.
     *
     * @return BelongsTo<Media, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_media_id');
    }

    /**
     * The rendered video, when there is one. It goes out instead of the
     * image while `publish_video` is on (`publishedVideo()`).
     *
     * @return BelongsTo<Media, $this>
     */
    public function video(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'video_media_id');
    }

    /**
     * The video when it is the media picked to go out, null when the image is.
     */
    public function publishedVideo(): ?Media
    {
        return $this->publish_video ? $this->video : null;
    }

    /**
     * @return BelongsTo<AgentRun, $this>
     */
    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class);
    }

    /**
     * The other half of a named/anonymized pair, still a draft.
     *
     * @return Builder<SocialPost>
     */
    public function sibling(): Builder
    {
        return SocialPost::query()
            ->where('platform', $this->platform)
            ->where('source_type', $this->source_type)
            ->where('source_ref', $this->source_ref)
            ->whereNotNull('variant')
            ->where('variant', '!=', $this->variant)
            ->whereKeyNot($this->id)
            ->where('status', SocialPostStatus::Draft);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'source_type' => SocialPostSourceType::class,
            'variant' => SocialPostVariant::class,
            'status' => SocialPostStatus::class,
            'image_reference_ids' => 'array',
            'video_revisions' => 'array',
            'publish_video' => 'boolean',
            'published_at' => 'datetime',
            'promoted_at' => 'datetime',
            'stats_checked_at' => 'datetime',
        ];
    }
}
