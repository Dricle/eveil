<?php

namespace App\Ai\Tools;

use App\Enums\SocialPostStatus;
use App\Enums\VideoStyle;
use App\Enums\VideoVoiceMode;
use App\Jobs\GenerateSocialPostVideo;
use App\Models\Project;
use App\Models\SocialPost;
use App\Support\SocialPostProgress;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Makes the short video for a draft, or a new version of it from what the user
 * wants changed, optionally picking a visual archetype (`VideoStyle`) or voice
 * mode (`VideoVoiceMode`). Gated behind approval: every version is written and
 * rendered, and billed, unlike a draft or an edit.
 */
class RequestSocialPostVideo implements Approvable, Tool
{
    use InteractsWithApprovals;

    public function __construct(private Project $project)
    {
        $this->requireApproval('This makes a new version of the video, which costs credits.');
    }

    public function description(): Stringable|string
    {
        return <<<'TEXT'
        Makes the short video that goes out with a draft, in that network's
        shape (a Reel on Instagram, instead of the image; on X the user
        attaches it by hand), or a new version of it. Pass what should change,
        in the user's words, and the second of the video they mean when they
        said one ("at 0:04 it zooms into nothing" is 4). You can also pick a
        visual style (kinetic, product_3d, editorial, split_story, swiss_poster,
        social_native, data_story), a voice mode (auto, voiced, music_only), or
        set fresh=true for a brand-new take instead of revising the previous script.
        TEXT;
    }

    public function handle(Request $request): Stringable|string
    {
        $post = SocialPost::query()
            ->where('project_id', $this->project->id)
            ->where('status', SocialPostStatus::Draft)
            ->find($request->integer('social_post_id'));

        if ($post === null) {
            return 'No draft with that id exists on this project. Call ListSocialPosts first.';
        }

        $progress = app(SocialPostProgress::class);

        if ($progress->isDirecting($post)) {
            return 'A version of that video is already being made. Wait for it before asking for another.';
        }

        $style = VideoStyle::tryFrom((string) $request->string('style')->value());
        $voiceMode = VideoVoiceMode::tryFrom((string) $request->string('voice_mode')->value());
        $fresh = $request->boolean('fresh');

        $progress->startDirecting($post);

        GenerateSocialPostVideo::dispatch(
            $post,
            trim($request->string('feedback')->value()) ?: null,
            $request->filled('at') ? $request->float('at') : null,
            false,
            $style,
            $voiceMode,
            $fresh,
        );

        return 'The video is being made. It will show on the draft in a minute or two.';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'social_post_id' => $schema->integer()->description('The draft, from ListSocialPosts.')->required(),
            'feedback' => $schema->string()->description('What should change from the current version, in the user\'s words. Leave empty for the first version or a fresh take.'),
            'at' => $schema->number()->description('The second of the video the feedback is about, when the user said one.'),
            'style' => $schema->string()->enum(array_map(fn (VideoStyle $s): string => $s->value, VideoStyle::cases()))->description('Optional visual archetype override.'),
            'voice_mode' => $schema->string()->enum(array_map(fn (VideoVoiceMode $m): string => $m->value, VideoVoiceMode::cases()))->description('Optional voice mode: auto, voiced, or music_only.'),
            'fresh' => $schema->boolean()->description('Set true to discard the current script and generate a completely fresh take.'),
        ];
    }
}
