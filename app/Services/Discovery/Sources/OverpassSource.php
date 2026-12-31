<?php

namespace App\Services\Discovery\Sources;

use App\Services\Discovery\Candidate;
use App\Services\Discovery\Sources\Traits\ReportsFailures;
use App\Support\Settings;
use App\Support\Url;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * OpenStreetMap via Overpass: free, no key, and by far the best way
 * to enumerate local businesses. The long tail a purchased contact database
 * simply does not carry.
 *
 * Only entries with a website survive: without a domain there is nothing to
 * qualify and no email to infer.
 */
class OverpassSource implements DiscoverySourceInterface
{
    /**
     * Overpass says "busy" in two ways and neither means the area is empty: 429
     * when every slot on the instance is taken, 504 when the gateway gives up
     * on a query still running. Those instances are asked again after a wait.
     * Any other failure drops the instance for this probe, and the next one in
     * `OVERPASS_URL` takes over.
     */
    private const BUSY = [429, 504];

    /**
     * No request starts past this many seconds, so a list of slow instances
     * stays well under the discovery worker's timeout.
     */
    private const GIVE_UP_AFTER = 180;

    public function __construct(private Settings $settings) {}

    use ReportsFailures;

    public function name(): string
    {
        return 'overpass';
    }

    /**
     * @param  array{area?: string, country?: string, tags?: array<string, string>}  $probe
     * @return Collection<int, Candidate>
     */
    public function search(array $probe): Collection
    {
        $area = trim((string) ($probe['area'] ?? ''));
        $tags = $probe['tags'] ?? [];

        if ($area === '' || $tags === []) {
            return new Collection;
        }

        $response = $this->post($this->query($area, $tags, (string) ($probe['country'] ?? '')));

        if (is_string($response)) {
            return $this->failed("{$area}: {$response}");
        }

        /** @var array<int, array<string, mixed>> $elements */
        $elements = $response->json('elements') ?? [];

        return (new Collection($elements))
            ->map(fn (array $element): ?Candidate => $this->toCandidate($element, $area))
            ->filter()
            ->unique(fn (Candidate $candidate): string => $candidate->domain() ?? $candidate->name)
            ->values();
    }

    /**
     * The first instance that answers, or why none did. Failures name the host
     * only: a commercial instance carries its API key in the URL path, and
     * these reasons are shown on the run's page.
     */
    private function post(string $query): Response|string
    {
        $wait = (int) config('eveil.sources.overpass.retry_wait_ms');
        $urls = array_filter(array_map(trim(...), explode(',', (string) config('eveil.sources.overpass.url'))));
        $giveUpAt = microtime(true) + self::GIVE_UP_AFTER;
        $failures = [];

        foreach ([0, $wait, $wait * 2] as $delay) {
            if ($urls === []) {
                break;
            }

            if ($delay > 0) {
                usleep($delay * 1000);
            }

            foreach ($urls as $key => $url) {
                if (microtime(true) >= $giveUpAt) {
                    break 2;
                }

                $host = (string) parse_url($url, PHP_URL_HOST);

                try {
                    $response = $this->ask($url, $query);
                } catch (ConnectionException) {
                    $failures[$key] = "{$host} unreachable";
                    unset($urls[$key]);

                    continue;
                }

                if ($response->successful()) {
                    if ($this->answered($response)) {
                        return $response;
                    }

                    $failures[$key] = "{$host} query error";

                    continue;
                }

                $failures[$key] = "{$host} HTTP {$response->status()}";

                // Our own malformed QL: every instance would refuse it too.
                if ($response->status() === 400) {
                    break 2;
                }

                if (! in_array($response->status(), self::BUSY, true)) {
                    unset($urls[$key]);
                }
            }
        }

        return $failures === [] ? 'no OVERPASS_URL configured' : implode(', ', $failures);
    }

    /**
     * Overpass also reports a query that broke with a 200: an HTML error page,
     * or JSON with a `remark` and nothing found. Read as an answer, either one
     * is an empty area nobody actually searched. Both are load on the
     * instance, so it stays in line for the next round.
     */
    private function answered(Response $response): bool
    {
        $elements = $response->json('elements');

        return is_array($elements) && ($elements !== [] || $response->json('remark') === null);
    }

    private function ask(string $url, string $query): Response
    {
        return Http::timeout((int) config('eveil.sources.overpass.timeout'))
            // Overpass answers 406 to Guzzle's default User-Agent and asks
            // that clients identify themselves. Without this the source
            // returns nothing, forever, silently.
            ->withHeaders([
                'User-Agent' => (string) config('eveil.crawl.user_agent'),
                'Accept' => 'application/json',
            ])
            ->asForm()
            ->post($url, ['data' => $query]);
    }

    /**
     * Place names are not unique: an early probe on a European town also returned
     * its American namesake. The country is resolved first and the
     * town looked up inside it.
     *
     * @param  array<string, string>  $tags
     */
    private function query(string $area, array $tags, string $country): string
    {
        $filters = collect($tags)
            ->map(fn (string $value, string $key): string => '["'.addslashes($key).'"="'.addslashes($value).'"]')
            ->implode('');

        $limit = $this->settings->int('sources.overpass.per_probe');
        $area = addslashes($area);

        $scope = $country === ''
            ? "area[\"name\"=\"{$area}\"]->.searchArea;"
            : 'area["ISO3166-1"="'.addslashes(mb_strtoupper($country)).'"]["admin_level"="2"]->.country;'
                ."\nrel[\"name\"=\"{$area}\"][\"boundary\"=\"administrative\"](area.country);\nmap_to_area->.searchArea;";

        return <<<QL
        [out:json][timeout:50];
        {$scope}
        nwr{$filters}["website"](area.searchArea);
        out center tags {$limit};
        QL;
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function toCandidate(array $element, string $area): ?Candidate
    {
        /** @var array<string, string> $tags */
        $tags = $element['tags'] ?? [];

        $website = $tags['website'] ?? $tags['contact:website'] ?? null;
        $normalized = is_string($website) ? Url::normalize($this->withScheme($website)) : null;

        if ($normalized === null || ($tags['name'] ?? '') === '') {
            return null;
        }

        return new Candidate(
            name: $tags['name'],
            website: $normalized,
            source: $this->name(),
            sourceUrl: 'https://www.openstreetmap.org/'.($element['type'] ?? 'node').'/'.($element['id'] ?? ''),
            facts: array_filter([
                'area' => $area,
                'phone' => $tags['phone'] ?? $tags['contact:phone'] ?? null,
                'street' => trim(($tags['addr:street'] ?? '').' '.($tags['addr:housenumber'] ?? '')) ?: null,
                'city' => $tags['addr:city'] ?? null,
                'cuisine' => $tags['cuisine'] ?? null,
                'amenity' => $tags['amenity'] ?? $tags['shop'] ?? null,
            ]),
        );
    }

    /**
     * OSM contributors write `example.be` as often as a full URL.
     */
    private function withScheme(string $website): string
    {
        return str_starts_with($website, 'http') ? $website : 'https://'.ltrim($website, '/');
    }
}
