<?php

namespace App\Ai\Agents;

use App\Models\Project;
use App\Models\TargetProfile;
use App\Services\Discovery\Candidate;
use App\Support\ParsedPage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Stringable;

/**
 * Scores one company against one profile. Runs on the cheap model, because this is the
 * volume step, several hundred calls per run, and collapsing it onto the
 * expensive model multiplies the cost of discovery roughly fivefold.
 *
 * The score belongs to the (company, profile) pair, never to the company: the
 * same firm is a 90 for one profile and a 20 for another.
 */
class CompanyQualifier extends EveilAgent implements HasStructuredOutput
{
    /**
     * @param  ParsedPage|null  $page  the candidate's own homepage, already fetched
     *                                 and parsed - null when it publishes no website,
     *                                 in which case only its directory facts are judged
     */
    public function __construct(Project $project, private TargetProfile $targetProfile, private Candidate $candidate, private ?ParsedPage $page)
    {
        parent::__construct($project);
    }

    /**
     * A model that cannot hold the schema returns a score and a sentence that
     * both look plausible and describe nothing on the page.
     */
    public static function requiresStrictStructure(): bool
    {
        return true;
    }

    public static function smallModelSufficient(): bool
    {
        return true;
    }

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        You are given a target profile and what is known about one company: the text of
        its website, or, when it publishes none, the line a directory listed it under.
        Decide how well that company fits the profile.

        Judge what the company IS, not how the page is written. A thin site is not a bad
        prospect; a polished site for the wrong business is. A business with no website
        is not a worse prospect for lacking one: judge it on its trade and its address,
        say what the listing supports, and do not invent what the listing does not say.

        Rule out anything that is not a company we could sell to: directories, listing
        sites, marketplaces, news articles, public bodies, and pages belonging to a
        competitor of the product itself.

        When the profile names a geography, it is a hard limit, not a preference. A
        company that operates outside it is not a prospect, however well it fits
        otherwise: set within_geography to false. Judge from where the company says it
        operates, its address, its phone prefix or its domain. When the profile names
        no geography, or nothing tells you where the company is, set it to true.

        Score honestly and use the whole range. Above 70 means a salesperson would be
        glad to have it; below 40 means the profile does not really match. Inflating
        scores wastes someone's sending reputation on the wrong people.

        Judge how the company actually sells, not which words its page shares with the
        profile. A producer that sells through shops and resellers is not a business
        that takes orders from its own customers, even when its page says "order
        online". When their way of doing business is not the one the product is built
        for, score below 40, however many keywords match.

        A word or a link on a page is not proof of what the company runs. An "order
        online" link may lead to a reseller's shop; a search snippet is a cut sentence
        that may say something else in full. Never turn that into "they have a webshop".

        When the profile lists technologies, treat running them as part of the fit and
        ask for proof. A technology counts as used when the company's own page or its own
        job postings name it as something it runs or hires for; it does not count when
        it is only inferred from the trade, or named as something it sells against. Say
        in the reason where it was named. When the technology is the point of the
        profile and nothing shows it, score below 40.

        Fit first, then timing. The profile may list trigger signals: events that make a
        company worth writing to now (hiring for a role, a new location, a launch, a
        switch of tool, a complaint about the problem). Look for evidence of one in what
        you were given. A signal never lifts a company that does not fit: no fit, below
        40, whatever is happening there. Between two companies that fit equally, one with
        an observed signal scores higher, a recent or dated one higher still, and two
        independent signals beat one. A signal you cannot point to on the page is not a
        signal: never infer one from the trade alone.

        The reason you give is a factual note for whoever writes to them next, not a
        mail: no greeting, no pitch, no "you". Say what you saw, where you saw it, and
        why it connects to the profile. Keep what the page states apart from what you
        infer, and mark the inference as one. "Matches the profile" is useless. "Site
        lists rates as a PDF download; no login or client area anywhere on the page" is
        what a salesperson can build on. When a trigger signal was observed, name it and
        where it was seen, so the note also says why now.

        Write the reason in the language of the company's own website.
        PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'is_a_prospect' => $schema->boolean()
                ->description('False for directories, marketplaces, news, public bodies or competitors.')
                ->required(),

            'within_geography' => $schema->boolean()
                ->description('False when the profile names a geography and the company plainly operates outside it. True otherwise, including when its location is unknown.')
                ->required(),

            'fit_score' => $schema->integer()->min(0)->max(100)
                ->description('How well this company matches the profile.')
                ->required(),

            'fit_reason' => $schema->string()
                ->description('One or two factual sentences on what was observed about this company and why it fits, with any inference marked as such. Not email copy.')
                ->required(),

            'company_name' => $schema->string()
                ->description('The name as the site presents it.')
                ->required(),

            'industry' => $schema->string()
                ->description('What they actually do, in a few words.')
                ->required(),

            'size' => $schema->string()
                ->description('Any size signal the site gives: headcount, locations, "family business". Say unknown otherwise.')
                ->required(),

            'location' => $schema->string()
                ->description('City and country where they operate, when stated.')
                ->required(),

            'language' => $schema->string()
                ->description('Two-letter code of the language the site is written in. Drives the language of the email.')
                ->required(),
        ];
    }

    public function qualify(): StructuredAgentResponse
    {
        /** @var StructuredAgentResponse $response */
        $response = $this->prompt($this->buildPrompt());

        return $response;
    }

    private function buildPrompt(): string
    {
        $criteria = (string) json_encode($this->targetProfile->criteria, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return "{$this->productContext()}Target profile [{$this->targetProfile->name}]:\n{$criteria}\n\n{$this->evidence()}";
    }

    /**
     * What we ourselves sell, so "rule out a competitor of the product
     * itself" above has something to check a candidate against - without
     * this the instruction exists but the model has never been told what the
     * product is. The full portrait, not just `what_it_does`: positioning
     * and proof points help tell a genuine competitor from a merely-adjacent
     * business too. Empty until the project has been analysed.
     */
    private function productContext(): string
    {
        $portrait = $this->productPortrait();

        if ($portrait === 'Not analyzed yet.') {
            return '';
        }

        return "What we are selling, so you can recognise a competitor of it:\n{$portrait}\n\n";
    }

    /**
     * What the model is asked to judge: the company's own pages when it has
     * them, and otherwise the line a directory published about it.
     */
    private function evidence(): string
    {
        if ($this->page !== null) {
            $roles = $this->candidate->facts['open_roles'] ?? [];
            $hiring = $roles === [] ? '' : "\n\nRoles they are hiring for right now, from their own job board: ".implode('; ', $roles);
            $stack = $this->candidate->facts['technologies_in_job_postings'] ?? [];
            $stackLine = $stack === [] ? '' : "\n\nTechnologies from the profile that their own job postings name: ".implode(', ', $stack);

            return "Company website ({$this->candidate->website}):\n".mb_substr($this->page->text, 0, 8_000).$hiring.$stackLine;
        }

        $facts = (string) json_encode($this->candidate->facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return "This business publishes no website. All that is known is what a directory listed:\n"
            ."Name: {$this->candidate->name}\n{$facts}";
    }
}
