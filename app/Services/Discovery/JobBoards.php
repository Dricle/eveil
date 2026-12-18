<?php

namespace App\Services\Discovery;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The roles a company is hiring for, read from the job board it links to.
 *
 * A company hiring an office manager or a first salesperson is telling you
 * where it hurts, and that is the sharpest opener a cold mail can have. These
 * boards publish each customer's open roles as free, unauthenticated JSON (the
 * same feed their hosted page renders), so one request answers it.
 *
 * The board is only ever the one the company's OWN site links to, never a
 * guessed token: a guessed `acme` that exists is somebody else's board, and
 * its roles would be pinned on the wrong company.
 *
 * The vendor list is a set of public API formats, not a guess about the
 * world: a board missing from it costs a signal, never a bad send.
 */
class JobBoards
{
    /** Roles past this say nothing more, and only fatten the prompt. */
    private const MAX_ROLES = 10;

    /**
     * Link pattern => [feed URL with `{token}`, JSON path to the list, title key, description keys].
     *
     * The descriptions are where a backend shows: nobody puts the database
     * they run on their homepage, but the engineer they hire to run it is told.
     *
     * @var array<string, array{0: string, 1: string|null, 2: string, 3: list<string>}>
     */
    private const BOARDS = [
        '~^https?://(?:job-)?boards\.greenhouse\.io/([a-z0-9_-]+)~i' => ['https://boards-api.greenhouse.io/v1/boards/{token}/jobs?content=true', 'jobs', 'title', ['content']],
        '~^https?://jobs\.lever\.co/([a-z0-9_-]+)~i' => ['https://api.lever.co/v0/postings/{token}?mode=json', null, 'text', ['descriptionPlain', 'lists', 'additionalPlain']],
        '~^https?://jobs\.ashbyhq\.com/([a-z0-9_.-]+)~i' => ['https://api.ashbyhq.com/posting-api/job-board/{token}', 'jobs', 'title', ['descriptionPlain']],
        '~^https?://apply\.workable\.com/([a-z0-9_-]+)~i' => ['https://apply.workable.com/api/v1/widget/accounts/{token}?details=true', 'jobs', 'title', ['description']],
        '~^https?://([a-z0-9-]+)\.recruitee\.com~i' => ['https://{token}.recruitee.com/api/offers/', 'offers', 'title', ['description', 'requirements']],
    ];

    /**
     * Open role titles from the first board these links point at, and which of
     * the given technologies its postings name. Both empty when there is no
     * board or it would not answer.
     *
     * @param  array<int, string>  $links
     * @param  array<int, string>  $technologies
     * @return array{roles: list<string>, technologies: list<string>}
     */
    public function read(array $links, array $technologies = []): array
    {
        foreach ($links as $link) {
            foreach (self::BOARDS as $pattern => [$feed, $path, $titleKey, $textKeys]) {
                if (preg_match($pattern, $link, $match) && ! in_array(mb_strtolower($match[1]), ['embed', 'api', 'www'], true)) {
                    return $this->fetch(str_replace('{token}', $match[1], $feed), $path, $titleKey, $textKeys, $technologies);
                }
            }
        }

        return ['roles' => [], 'technologies' => []];
    }

    /**
     * @param  list<string>  $textKeys
     * @param  array<int, string>  $technologies
     * @return array{roles: list<string>, technologies: list<string>}
     */
    private function fetch(string $url, ?string $path, string $titleKey, array $textKeys, array $technologies): array
    {
        $nothing = ['roles' => [], 'technologies' => []];

        try {
            $response = Http::timeout((int) config('eveil.crawl.timeout'))->acceptJson()->get($url);
        } catch (Throwable) {
            return $nothing;
        }

        if (! $response->successful()) {
            return $nothing;
        }

        $postings = $path === null ? $response->json() : $response->json($path);
        $postings = collect(is_array($postings) ? $postings : [])->filter(fn (mixed $posting): bool => is_array($posting));

        $roles = $postings
            ->map(fn (array $posting): string => mb_trim((string) ($posting[$titleKey] ?? '')))
            ->filter()
            ->unique()
            ->take(self::MAX_ROLES)
            ->values()
            ->all();

        // Every posting, not only the first ten: the one role that names the
        // backend is as likely to be the last as the first.
        $text = $postings
            ->map(fn (array $posting): string => implode(' ', Arr::flatten(Arr::only($posting, [$titleKey, ...$textKeys]))))
            ->implode(' ');
        $text = strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5));

        return ['roles' => $roles, 'technologies' => $this->named($technologies, $text)];
    }

    /**
     * The technologies the text names as whole words, so "Go" is not found in
     * "good" and "C++" still is.
     *
     * @param  array<int, string>  $technologies
     * @return list<string>
     */
    private function named(array $technologies, string $text): array
    {
        return array_values(array_filter(
            $technologies,
            fn (string $technology): bool => mb_trim($technology) !== ''
                && preg_match('~(?<![\p{L}\p{N}])'.preg_quote(mb_trim($technology), '~').'(?![\p{L}\p{N}])~iu', $text) === 1,
        ));
    }
}
