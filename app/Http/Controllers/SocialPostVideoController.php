<?php

namespace App\Http\Controllers;

use App\Enums\SocialPostStatus;
use App\Enums\VideoStyle;
use App\Enums\VideoVoiceMode;
use App\Http\Requests\SocialPostVideoRequest;
use App\Http\Resources\SocialPostResource;
use App\Jobs\GenerateSocialPostVideo;
use App\Models\SocialPost;
use App\Services\Video\VideoAudio;
use App\Support\SocialPostProgress;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The video editor of a draft: the video playing beside the back and forth
 * with the director, optional style and voice controls, and the feedback box.
 */
class SocialPostVideoController extends Controller
{
    public function show(VideoAudio $audio, int $socialPost): Response
    {
        $post = SocialPost::query()->with(['media', 'project'])->findOrFail($socialPost);

        return Inertia::render('social/VideoEditor', [
            'post' => new SocialPostResource($post),
            'videoStyles' => VideoStyle::options(),
            'videoVoiceModes' => VideoVoiceMode::options(),
            'voiceAvailable' => $audio->available(),
        ]);
    }

    /**
     * Queues the first video, a new version from the user's feedback, or a
     * fresh take in the style they picked. The editor rereads the post until
     * it shows.
     */
    public function store(SocialPostVideoRequest $request, SocialPostProgress $progress, int $socialPost): RedirectResponse
    {
        $post = SocialPost::query()->where('status', SocialPostStatus::Draft)->findOrFail($socialPost);

        if ($progress->isDirecting($post)) {
            return back()->withErrors(['feedback' => 'A version is already being made: wait for it, then say what to change.']);
        }

        $feedback = trim((string) $request->validated('feedback')) ?: null;
        $at = $request->validated('at');
        $style = VideoStyle::tryFrom((string) ($request->validated('style') ?? ''));
        $voiceMode = VideoVoiceMode::tryFrom((string) ($request->validated('voice_mode') ?? ''));
        $fresh = (bool) ($request->validated('fresh') ?? false);

        $progress->startDirecting($post);

        GenerateSocialPostVideo::dispatch(
            $post,
            $feedback,
            $at === null ? null : (float) $at,
            false,
            $style,
            $voiceMode,
            $fresh,
        );

        return back();
    }

    /**
     * Picks the video over the image, as what this draft publishes.
     */
    public function update(int $socialPost): RedirectResponse
    {
        $post = SocialPost::query()->where('status', SocialPostStatus::Draft)->whereNotNull('video_media_id')->findOrFail($socialPost);

        $post->update(['publish_video' => true]);

        return back();
    }
}
