<?php

namespace App\Ai\Agents;

use App\Enums\Channel;
use App\Models\LaunchVenue;
use App\Models\Project;
use App\Support\ParsedPage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Stringable;

/**
 * Reads a product's own website and writes the portrait the Sales agent sells
 * from, because a salesperson has to know the product.
 *
 * This is the product knowledge base, not an SEO audit: we are
 * deliberately not building a site-audit product on the side.
 */
class WebsiteAnalyst extends EveilAgent implements HasStructuredOutput
{
    /**
     * Characters of page text handed to the model. Roughly 15k tokens, which is
     * ~$0.08 of Opus input: the bounded-budget rule applied to the
     * one place where a big site could otherwise run the bill up unnoticed.
     */
    private const MAX_CHARS = 60_000;

    /**
     * @param  Collection<int, ParsedPage>  $pages  Already-crawled pages: crawling is
     *                                              I/O the caller does, not this class.
     */
    public function __construct(Project $project, private Collection $pages)
    {
        parent::__construct($project);
    }

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        You are briefing a salesperson who will cold-email prospects about this product
        tomorrow morning, and who has never seen it. They need to sound like they
        understand it.

        You are given the text of several pages from one company's website. Work only
        from that text. Where the pages do not say something, say so plainly rather than
        inventing it. A confident guess that turns out wrong costs the salesperson their
        credibility on the first reply.

        Write every field in the language the website itself uses.

        Be concrete. "A platform that helps teams collaborate" is useless; name what the
        product actually does, for whom, and what it replaces. Prefer the words the
        company uses about itself over your own paraphrase.

        Also name the product's category as a buyer would type it into a search engine -
        "CRM", "invoicing software", "project management tool" - short and generic, never
        the product's own name or a marketing phrase. This is used to find "best X" and
        "Y alternative" discussions worth answering, so it has to be the term a stranger
        actually searches, not how the site brands itself.

        You are also given, when it exists, a short digest of what a linked code repository
        actually contains: its tech stack and the capabilities found there. Source code
        often reveals something the site never mentions, or contradicts something it
        oversells; when it is available, read it as carefully as the pages.

        Beyond the portrait, name acquisition levers this product is plainly missing - a
        referral scheme, editorial content, a trade fair, an offer to schools in the
        sector - never the generic playbook any assistant emits in thirty seconds. Every
        one must cite what the portrait, the crawl or the repo digest actually shows is
        missing: "your site has no blog while the three competitors you name publish
        weekly" is a recommendation; "do content marketing" is not, and must not be
        written. Rank each by impact and effort rather than listing whatever comes to
        mind first.

        Finally, judge every one of Eveil's channels for this product: cold email,
        Reddit replies, LinkedIn, X, Bluesky or Instagram posts, SEO articles, paid ads.
        Recommend a channel only when the pages show its buyers are there: a B2B tool
        sold to operations managers fits cold email and LinkedIn, a consumer app with a
        visual product fits Instagram, a developer tool people compare on forums fits
        Reddit, a product people already search for by category with a clear price fits
        paid ads. Give the reason either way, in one plain sentence the founder will read
        next to the switch: what in the pages says the buyers are there, or why they are
        not. "Your buyers are plant managers, who are not on Instagram" is a reason;
        "not relevant" is not.
        PROMPT."\n\nFor the email_voice_suggestion field only:\n".EmailVoiceWriter::SUGGESTION_GUIDANCE;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'what_it_does' => $schema->string()
                ->description('Two or three sentences: what the product is and what problem it removes.')
                ->required(),

            'who_it_is_for' => $schema->string()
                ->description('The kind of company and the kind of person who buys it.')
                ->required(),

            'value_proposition' => $schema->string()
                ->description('The single strongest reason someone switches to it.')
                ->required(),

            'positioning' => $schema->string()
                ->description('How it frames itself against the alternatives, including doing nothing.')
                ->required(),

            'product_category' => $schema->string()
                ->description('Short, generic category a buyer would search for - "CRM", "invoicing software" - never the product\'s own name.')
                ->required(),

            'launch_tags' => $schema->array()
                ->items($schema->string()->enum(array_keys(LaunchVenue::TAGS)))
                ->description('Every tag that applies, for picking the places to launch it: '.collect(LaunchVenue::TAGS)->map(fn (string $meaning, string $tag): string => "{$tag}: {$meaning}")->implode('; ').'.')
                ->required(),

            'key_features' => $schema->array()
                ->items($schema->string())
                ->description('Concrete capabilities named on the site, not marketing adjectives.')
                ->required(),

            'pricing_model' => $schema->string()
                ->description('How it charges, as stated. Say "not stated on the site" when it is not.')
                ->required(),

            'competitors' => $schema->array()
                ->items($schema->string())
                ->description('Competitors the site names. Empty when it names none, and do not guess.')
                ->required(),

            'proof_points' => $schema->array()
                ->items($schema->string())
                ->description('Customer names, figures, certifications or case studies the site claims.')
                ->required(),

            'language' => $schema->string()
                ->description('Two-letter code of the language the site is written in.')
                ->required(),

            'email_voice_suggestion' => $schema->string()
                ->description('Suggested style for one-to-one email, based on the site text. Empty if there is too little evidence.')
                ->required(),

            'confidence' => $schema->integer()->min(0)->max(100)
                ->description('How well the pages actually supported this portrait. Low when the site was thin.')
                ->required(),

            'gaps' => $schema->array()
                ->items($schema->object([
                    'key' => $schema->string()
                        ->description(
                            'Stable identifier for this question, English snake_case, whatever the site language: '
                            .'minimum_order_size, deployment_model, service_area. Asking the same question again on a '
                            .'later reading must reuse the same key, because the answer is stored under it.'
                        )
                        ->required(),
                    'question' => $schema->string()
                        ->description('The question itself, asked plainly, in the language of the site.')
                        ->required(),
                ]))
                ->description(
                    'At most three questions a salesperson would still need answered before writing a good email, '
                    .'and only ones whose answer would change who is approached or what the mail says. '
                    .'Every question costs the user a minute, so leave out what is merely interesting. '
                    .'Empty when the pages answered everything that matters.'
                )
                ->required(),

            'recommendations' => $schema->array()
                ->items($schema->object([
                    'key' => $schema->string()
                        ->description(
                            'Stable identifier for this idea, English snake_case: referral_program, '
                            .'sector_case_studies, developer_docs. A later re-analysis proposing the same lever '
                            .'must reuse the same key.'
                        )
                        ->required(),
                    'idea' => $schema->string()
                        ->description('The concrete acquisition lever, named as a person would act on it, never as generic advice.')
                        ->required(),
                    'evidence' => $schema->string()
                        ->description('What in the portrait, the crawl or the repo digest actually shows this is missing. Never left empty or generic.')
                        ->required(),
                    'impact' => $schema->string()->enum(['high', 'medium', 'low'])
                        ->description('How much reaching a new audience this way would plausibly move the needle.')
                        ->required(),
                    'effort' => $schema->string()->enum(['high', 'medium', 'low'])
                        ->description('How much building or running this lever would plausibly take.')
                        ->required(),
                ]))
                ->description(
                    'Acquisition levers this product is missing, each grounded in specific evidence, ranked by '
                    .'impact and effort rather than listed in whatever order they came to mind. Empty when nothing '
                    .'concrete enough to act on is visible from what you were given.'
                )
                ->required(),

            'channel_fit' => $schema->array()
                ->items($schema->object([
                    'channel' => $schema->string()->enum(array_column(Channel::cases(), 'value'))
                        ->required(),
                    'recommended' => $schema->boolean()
                        ->description('True only when the pages show this product\'s buyers are reachable there.')
                        ->required(),
                    'reason' => $schema->string()
                        ->description('One sentence, in the language of the site, read next to the switch: why it fits, or why it does not.')
                        ->required(),
                ]))
                ->description('Every channel exactly once, recommended or not, each with its reason.')
                ->required(),
        ];
    }

    public function analyze(): StructuredAgentResponse
    {
        /** @var StructuredAgentResponse $response */
        $response = $this->prompt($this->buildPrompt());

        return $response;
    }

    private function buildPrompt(): string
    {
        $budget = self::MAX_CHARS;
        $sections = [];

        foreach ($this->pages as $page) {
            if ($budget <= 0) {
                break;
            }

            $text = mb_substr($page->text, 0, $budget);
            $budget -= mb_strlen($text);

            $sections[] = "## {$page->title}\nURL: {$page->url}\n\n{$text}";
        }

        $body = implode("\n\n---\n\n", $sections);
        $repos = $this->repoDigest();

        return "Website of {$this->project->name} ({$this->project->url}).\n\n{$body}".($repos === '' ? '' : "\n\n---\n\n{$repos}");
    }

    /**
     * Whatever `ExploreRepo` has already found, short enough to always fit:
     * this is a digest of an already-structured analysis, not raw file
     * text, so it costs little of the model-input budget for what it adds.
     */
    private function repoDigest(): string
    {
        $repositories = $this->project->knowledge_base['repositories'] ?? [];

        if (! is_array($repositories) || $repositories === []) {
            return '';
        }

        $sections = collect($repositories)->map(function (array $repo): string {
            $capabilities = implode('; ', $repo['capabilities'] ?? []);
            $hiddenFeatures = implode('; ', $repo['hidden_features'] ?? []);
            $techStack = implode(', ', $repo['tech_stack'] ?? []);

            return "### {$repo['name']}\nCapabilities: {$capabilities}\nHidden features: {$hiddenFeatures}\nTech stack: {$techStack}";
        });

        return "## Linked repositories\n\n".$sections->implode("\n\n");
    }
}
