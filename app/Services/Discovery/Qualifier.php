<?php

namespace App\Services\Discovery;

use App\Ai\Agents\CompanyQualifier;
use App\Enums\AutonomyLevel;
use App\Models\AgentRun;
use App\Models\Company;
use App\Models\CompanyTargetEvaluation;
use App\Models\DiscoveryRun;
use App\Models\TargetProfile;
use App\Support\HtmlText;
use App\Support\ParsedPage;

/**
 * One candidate's own site, read and scored against the profile. This is where
 * a name found somewhere becomes a company worth writing to, or does not.
 */
class Qualifier
{
    public function __construct(private PageFetcher $fetcher, private HtmlText $html, private JobBoards $jobBoards) {}

    /**
     * Whether the candidate turned out to be a prospect and was stored.
     */
    /**
     * The company that was kept, or null when the candidate is not a prospect.
     *
     * Returns the row rather than a boolean so the caller can act on it: a
     * company nobody has looked for contacts at is worth nothing, and clicking
     * that per company is work the app should be doing.
     */
    public function qualify(
        TargetProfile $targetProfile,
        DiscoveryRun $run,
        Candidate $candidate,
        ?AgentRun $agentRun = null,
    ): ?Company {
        $parsed = null;

        // A business with no site of its own is judged on what the directory
        // published about it. Thinner evidence, and the score reflects that,
        // but a chip shop with an address and no website is still a prospect,
        // and it is the one nobody else is calling.
        if ($candidate->website !== null) {
            $page = $this->fetcher->fetch($candidate->website);

            if ($page === null) {
                return null;
            }

            $parsed = $this->html->parse((string) $page->content, $candidate->website);

            if ($parsed->isEmpty()) {
                return null;
            }

            // Read before the verdict, so the qualifier can weigh a hiring
            // signal and the personaliser can open on it. The postings are
            // also where a backend the profile asks for shows: no homepage
            // names its database, the job ad for the person running it does.
            $board = $this->jobBoards->read($parsed->links, $targetProfile->criteria['technologies'] ?? []);

            $facts = array_filter([
                'open_roles' => $board['roles'],
                'technologies_in_job_postings' => $board['technologies'],
            ]);

            if ($facts !== []) {
                $candidate = new Candidate(
                    $candidate->name,
                    $candidate->website,
                    $candidate->source,
                    $candidate->sourceUrl,
                    [...$candidate->facts, ...$facts],
                );
            }
        }

        $agent = new CompanyQualifier($targetProfile->project, $targetProfile, $candidate, $parsed);

        if ($agentRun !== null) {
            $agent->recordInto($agentRun);
        }

        $verdict = $agent->qualify();

        // Checked apart from `is_a_prospect` because the profile's geography
        // sits in the criteria the model reads, and was being weighed as one
        // signal among others, so a company in the wrong country could still
        // come out a prospect. A verdict without the field is not refused on its account.
        if (! ($verdict['is_a_prospect'] ?? false) || ! ($verdict['within_geography'] ?? true)) {
            return null;
        }

        return $this->store($targetProfile, $run, $candidate, $parsed, $verdict->structured);
    }

    /**
     * Already found for this project, so not worth a page fetch or a model call
     * a second time.
     */
    public function alreadyKnown(TargetProfile $targetProfile, Candidate $candidate): bool
    {
        return self::existing($targetProfile->project_id, $candidate) !== null;
    }

    /**
     * The row this candidate would land on. The domain is the key wherever
     * there is one; with no site the name is all every source agrees on, so
     * two same-named businesses in different towns are treated as one: losing
     * a prospect costs less than writing to the same person twice.
     */
    public static function existing(int $projectId, Candidate $candidate): ?Company
    {
        $domain = $candidate->domain();

        $query = Company::query()->where('project_id', $projectId);

        return $domain !== null
            ? $query->where('domain', $domain)->first()
            : $query->whereNull('domain')->whereRaw('lower(name) = ?', [mb_strtolower($candidate->name)])->first();
    }

    /**
     * @param  array<string, mixed>  $verdict
     */
    private function store(TargetProfile $targetProfile, DiscoveryRun $run, Candidate $candidate, ?ParsedPage $page, array $verdict): Company
    {
        $company = self::existing($targetProfile->project_id, $candidate)
            ?? new Company(['project_id' => $targetProfile->project_id, 'domain' => $candidate->domain()]);

        $language = $page?->language;

        $company->fill([
            // The model's reading of the name wins only where it read a
            // site: with no site the directory's spelling IS the dedupe
            // key, and a rewritten name would insert a second row on the
            // next run rather than find this one.
            'name' => ($page !== null ? $verdict['company_name'] : null) ?: $candidate->name,
            'website' => $candidate->website,
            'industry' => $verdict['industry'] ?? null,
            'size' => $verdict['size'] ?? null,
            'location' => $verdict['location'] ?? null,
            // Detected here, not per project: Belgium runs FR, NL and EN in
            // one city, and this drives the language of the email.
            'language' => $language ?? mb_substr((string) ($verdict['language'] ?? ''), 0, 2) ?: null,
            'facts' => $candidate->facts,
            'source' => $candidate->source,
            'source_url' => $candidate->sourceUrl,
            'discovered_at' => now(),
        ])->save();

        // The whole point of full autonomy: nobody has to click yes. Not tied
        // to a campaign - a company earns this the moment it qualifies, with or
        // without a sequence to enrol it into.
        if ($company->approved_at === null && $targetProfile->project->email_autonomy_level === AutonomyLevel::Autonomous) {
            $company->update(['approved_at' => now()]);
        }

        CompanyTargetEvaluation::updateOrCreate(
            ['company_id' => $company->id, 'target_profile_id' => $targetProfile->id],
            [
                'discovery_run_id' => $run->id,
                'fit_score' => (int) ($verdict['fit_score'] ?? 0),
                'fit_reason' => (string) ($verdict['fit_reason'] ?? ''),
            ],
        );

        return $company;
    }
}
