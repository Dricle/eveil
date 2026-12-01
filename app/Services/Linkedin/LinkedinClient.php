<?php

namespace App\Services\Linkedin;

use App\Enums\SocialAccountStatus;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Social\SocialClientInterface;
use App\Support\LinkedinCredentials;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * LinkedIn's driver, on its official API: publish a post as a member or as a
 * Company Page, refresh an expiring token, and (only for an account with the
 * separate, restricted stats connection) read a post's engagement.
 *
 * On a member `SocialAccount`, `secret` is the posting app's access token
 * and `stats_secret` the Community Management app's. A page has only the
 * Community Management token, in both slots (`SocialAccount::isLinkedinPage()`).
 */
class LinkedinClient implements SocialClientInterface
{
    private const API_VERSION = '202608';

    public function __construct(private LinkedinCredentials $credentials) {}

    /**
     * Publishes as the connected member, with the video or else the image
     * when the post has one. The URI is the post's URN.
     *
     * @return array{uri: string, url: string}
     */
    public function publish(SocialAccount $account, string $text, ?string $language = null, ?Media $image = null, ?Media $video = null): ?array
    {
        $media = match (true) {
            $video !== null => $this->uploadVideo($account, $video),
            $image !== null => $this->uploadImage($account, $image),
            default => null,
        };

        $response = Http::withToken($account->credential())
            ->withHeaders($this->headers())
            ->post('https://api.linkedin.com/rest/posts', [
                'author' => $account->external_id,
                'commentary' => $this->escapeCommentary($text),
                'visibility' => 'PUBLIC',
                'distribution' => [
                    'feedDistribution' => 'MAIN_FEED',
                    'targetEntities' => [],
                    'thirdPartyDistributionChannels' => [],
                ],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
                ...($media !== null ? ['content' => ['media' => ['id' => $media]]] : []),
            ]);

        // An expired or revoked token is the account's problem, not this
        // post's: flag it so Settings asks for a reconnect and the cadence stops.
        if ($response->status() === 401) {
            $account->update(['status' => SocialAccountStatus::Expired, 'last_error' => 'LinkedIn no longer accepts this connection: reconnect the account.']);
        }

        if (! $response->successful()) {
            throw new RuntimeException("LinkedIn refused the post: HTTP {$response->status()} {$response->body()}");
        }

        $urn = $response->header('x-restli-id') ?: $response->header('x-linkedin-id');

        if ($urn === '') {
            throw new RuntimeException('LinkedIn published the post but returned no id.');
        }

        return ['uri' => $urn, 'url' => "https://www.linkedin.com/feed/update/{$urn}/"];
    }

    /**
     * `commentary` is LinkedIn's "little text" format: an unescaped reserved
     * character silently cuts the published post there. Hashtags are skipped
     * so they stay clickable.
     */
    private function escapeCommentary(string $text): string
    {
        return preg_replace('/#[\p{L}\p{N}_]+(*SKIP)(*F)|[\\\\|{}@\[\]()<>#*_~]/u', '\\\\$0', $text);
    }

    /**
     * Uploads an image and returns its URN.
     */
    private function uploadImage(SocialAccount $account, Media $image): string
    {
        $init = Http::withToken($account->credential())
            ->withHeaders($this->headers())
            ->post('https://api.linkedin.com/rest/images?action=initializeUpload', [
                'initializeUploadRequest' => ['owner' => $account->external_id],
            ]);

        if (! $init->successful()) {
            throw new RuntimeException("LinkedIn refused the image: HTTP {$init->status()} {$init->body()}");
        }

        $upload = Http::withToken($account->credential())
            ->withBody((string) stream_get_contents($image->stream()), $image->mime_type)
            ->timeout(120)
            ->put((string) $init->json('value.uploadUrl'));

        if (! $upload->successful()) {
            throw new RuntimeException("LinkedIn refused the image upload: HTTP {$upload->status()}");
        }

        return (string) $init->json('value.image');
    }

    /**
     * Uploads a video in the parts LinkedIn asks for, then waits until it is
     * processed: a post pointing at a video still processing is refused.
     * Returns the video's URN.
     */
    private function uploadVideo(SocialAccount $account, Media $video): string
    {
        $bytes = (string) stream_get_contents($video->stream());

        $init = Http::withToken($account->credential())
            ->withHeaders($this->headers())
            ->post('https://api.linkedin.com/rest/videos?action=initializeUpload', [
                'initializeUploadRequest' => [
                    'owner' => $account->external_id,
                    'fileSizeBytes' => strlen($bytes),
                    'uploadCaptions' => false,
                    'uploadThumbnail' => false,
                ],
            ]);

        if (! $init->successful()) {
            throw new RuntimeException("LinkedIn refused the video: HTTP {$init->status()} {$init->body()}");
        }

        $urn = (string) $init->json('value.video');
        $parts = [];

        foreach ((array) $init->json('value.uploadInstructions', []) as $instruction) {
            $part = Http::withBody(substr($bytes, (int) $instruction['firstByte'], (int) $instruction['lastByte'] - (int) $instruction['firstByte'] + 1), 'application/octet-stream')
                ->timeout(120)
                ->put((string) $instruction['uploadUrl']);

            if (! $part->successful()) {
                throw new RuntimeException("LinkedIn refused a part of the video: HTTP {$part->status()}");
            }

            $parts[] = trim((string) $part->header('ETag'), '"');
        }

        $finalize = Http::withToken($account->credential())
            ->withHeaders($this->headers())
            ->post('https://api.linkedin.com/rest/videos?action=finalizeUpload', [
                'finalizeUploadRequest' => [
                    'video' => $urn,
                    'uploadToken' => (string) $init->json('value.uploadToken'),
                    'uploadedPartIds' => $parts,
                ],
            ]);

        if (! $finalize->successful()) {
            throw new RuntimeException("LinkedIn could not finish the video upload: HTTP {$finalize->status()} {$finalize->body()}");
        }

        foreach (range(1, 60) as $attempt) {
            $status = Http::withToken($account->credential())
                ->withHeaders($this->headers())
                ->get('https://api.linkedin.com/rest/videos/'.rawurlencode($urn))
                ->json('status');

            if ($status === 'AVAILABLE') {
                return $urn;
            }

            if ($status === 'PROCESSING_FAILED') {
                throw new RuntimeException('LinkedIn could not process the video.');
            }

            Sleep::for(2)->seconds();
        }

        throw new RuntimeException('LinkedIn was still processing the video after two minutes.');
    }

    /**
     * Reaction counts, per post, through the SEPARATE stats token (the
     * Community Management app's `r_member_postAnalytics` for a member,
     * `r_organization_social` for a page). A post
     * whose account never made that second connection is skipped outright,
     * expected for most accounts; one LinkedIn refuses is skipped too.
     *
     * @param  Collection<int, SocialPost>  $posts
     * @return array<int, int>
     */
    public function likeCounts(Collection $posts): array
    {
        $counts = [];

        foreach ($posts as $post) {
            $token = $post->socialAccount?->stats_secret;

            if ($token === null) {
                continue;
            }

            $isUgc = str_contains((string) $post->external_id, ':ugcPost:');
            $page = $post->socialAccount->isLinkedinPage();

            // ponytail: built by hand, Rest.li wants the parens and colons left unencoded
            $url = $page
                ? 'https://api.linkedin.com/rest/organizationalEntityShareStatistics?q=organizationalEntity&organizationalEntity='
                    .rawurlencode($post->socialAccount->external_id).'&'.($isUgc ? 'ugcPosts' : 'shares').'=List('.rawurlencode((string) $post->external_id).')'
                : 'https://api.linkedin.com/rest/memberCreatorPostAnalytics?q=entity&queryType=REACTION&aggregation=TOTAL&entity=('
                    .($isUgc ? 'ugc' : 'share').':'.rawurlencode((string) $post->external_id).')';

            try {
                $response = Http::withToken($token)->withHeaders($this->headers())->get($url);
            } catch (Throwable) {
                continue;
            }

            if (! $response->successful()) {
                continue;
            }

            /** @var list<array<string, mixed>> $elements */
            $elements = $response->json('elements') ?? [];

            $counts[$post->id] = $page
                ? (int) ($elements[0]['totalShareStatistics']['likeCount'] ?? 0)
                : array_sum(array_column($elements, 'count'));
        }

        return $counts;
    }

    /**
     * The Company Pages a member may post as, from their Community Management
     * token. Empty when LinkedIn refuses: an app or member without the
     * organization scopes simply has no pages, which is not an error.
     *
     * @return list<array{urn: string, name: string, vanity_name: string|null}>
     */
    public function administeredPages(string $token): array
    {
        try {
            $acls = Http::withToken($token)
                ->withHeaders($this->headers())
                ->get('https://api.linkedin.com/rest/organizationAcls?q=roleAssignee&state=APPROVED');
        } catch (Throwable) {
            return [];
        }

        if (! $acls->successful()) {
            return [];
        }

        $pages = [];

        foreach ((array) $acls->json('elements', []) as $acl) {
            // The two roles LinkedIn lets post as the page.
            if (! in_array($acl['role'] ?? null, ['ADMINISTRATOR', 'CONTENT_ADMINISTRATOR'], true)) {
                continue;
            }

            $urn = (string) ($acl['organization'] ?? '');
            $id = str_replace('urn:li:organization:', '', $urn);

            if ($id === '' || $id === $urn || isset($pages[$urn])) {
                continue;
            }

            $organization = Http::withToken($token)
                ->withHeaders($this->headers())
                ->get("https://api.linkedin.com/rest/organizations/{$id}");

            $pages[$urn] = [
                'urn' => $urn,
                'name' => (string) ($organization->json('localizedName') ?: "LinkedIn page {$id}"),
                'vanity_name' => $organization->json('vanityName'),
            ];
        }

        return array_values($pages);
    }

    /**
     * Exchanges a refresh token for a new access token, called lazily when a
     * call 401s rather than on a schedule - the same "last moment before the
     * call" reasoning as `ProviderCredentials::apply()`.
     */
    public function refreshToken(SocialAccount $account): void
    {
        if ($account->refresh_secret === null) {
            $account->update(['status' => SocialAccountStatus::Expired, 'last_error' => 'No refresh token stored: reconnect the account.']);

            return;
        }

        $response = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $account->refresh_secret,
            'client_id' => $account->isLinkedinPage() ? $this->credentials->statsClientId() : $this->credentials->clientId(),
            'client_secret' => $account->isLinkedinPage() ? $this->credentials->statsClientSecret() : $this->credentials->clientSecret(),
        ]);

        if (! $response->successful()) {
            $account->update([
                'status' => SocialAccountStatus::Error,
                'last_error' => "Token refresh failed: HTTP {$response->status()}",
            ]);

            return;
        }

        $account->update([
            'secret' => (string) $response->json('access_token'),
            'secret_expires_at' => now()->addSeconds((int) $response->json('expires_in')),
            'refresh_secret' => $response->json('refresh_token') ?? $account->refresh_secret,
            'status' => SocialAccountStatus::Active,
            'last_error' => null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'LinkedIn-Version' => self::API_VERSION,
            'X-Restli-Protocol-Version' => '2.0.0',
        ];
    }
}
