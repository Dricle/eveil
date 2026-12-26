<?php

namespace App\Ai\Agents;

use App\Models\LaunchVenue;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Stringable;

/**
 * Writes what the user pastes into one launch venue's submit form: a Product
 * Hunt tagline and maker comment, a Show HN title and text, a post fitted to
 * a subreddit. With no venue it writes the project's listing kit instead: the
 * fields every directory asks for, the description in each usual length.
 */
class LaunchCopywriter extends EveilAgent implements HasStructuredOutput
{
    /**
     * The listing kit's fields, by the key the model answers them under, with
     * their length limits, 0 for none.
     */
    public const array KIT_FIELDS = [
        'tagline' => ['name' => 'Tagline', 'max_characters' => 60],
        'description_100' => ['name' => 'Description, 100 characters', 'max_characters' => 100],
        'description_200' => ['name' => 'Description, 200 characters', 'max_characters' => 200],
        'description_300' => ['name' => 'Description, 300 characters', 'max_characters' => 300],
        'description_500' => ['name' => 'Description, 500 characters', 'max_characters' => 500],
        'description_1000' => ['name' => 'Description, 1000 characters', 'max_characters' => 1000],
        'categories' => ['name' => 'Categories', 'max_characters' => 0],
    ];

    /**
     * @param  list<array{name: string, text: string, max_characters: int}>  $tooLong  a previous draft with fields over their limit, to shorten
     */
    public function __construct(Project $project, private ?LaunchVenue $venue = null, private array $tooLong = [])
    {
        parent::__construct($project);
    }

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        You write the copy a founder pastes into one launch venue to present their
        product: a launch platform, a directory, a review site or a community. You get
        the product and either one venue with its rules, or the fields of a listing
        that is pasted into every directory.

        Follow the venue's rules exactly: fields, length limits, tone. Length limits
        are hard, the form cuts or refuses anything longer: give every limited field
        its limit in max_characters and write well under it.

        For the listing, fill every field asked for. Each description stands alone and uses the room it has: a longer one adds
        concrete facts, it does not pad the shorter one. Break the longest into
        short paragraphs. Categories are three to five, separated by commas. Never
        name or address a directory in it.

        On a community, write as the founder talking to peers: the problem, why you
        built it, what is different, what you want feedback on. Never an ad.

        Style, everywhere:
        - Specific over grand: say what the product does and for whom, with a
          concrete detail from the portrait. No "revolutionary", "game changer",
          "unlock", "supercharge", "seamless", no exclamation marks.
        - Never invent a number, a customer or a feature the portrait does not give,
          and never say anything about the team or the founders (size, background,
          how long they worked on it): write the maker's story from the problem the
          product solves instead.
        - No dash punctuation (no em dash, no en dash, no hyphen used as a dash):
          use a comma, a colon or a new sentence.
        - English, unless the venue clearly speaks another language.

        For a venue, give one entry per form field, in the order the form asks for them, named
        the way the venue names them, as a person reads them ("Tagline",
        "Description", "Title", "First comment"...), never snake_case.
        PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        if ($this->venue === null) {
            return array_map(fn (array $field) => $schema->string()
                ->description($field['name'].($field['max_characters'] > 0 ? ": {$field['max_characters']} characters at most." : ''))
                ->required(), self::KIT_FIELDS);
        }

        return [
            'fields' => $schema->array()->items($schema->object([
                'name' => $schema->string()->required(),
                'text' => $schema->string()->required(),
                'max_characters' => $schema->integer()->description('The field\'s length limit, 0 when it has none.')->required(),
            ]))->description('The copy, one entry per form field.')->required(),
        ];
    }

    public function write(): StructuredAgentResponse
    {
        /** @var StructuredAgentResponse $response */
        $response = $this->prompt($this->buildPrompt());

        return $response;
    }

    private function buildPrompt(): string
    {
        $sections = [
            "## Product\n\nName: {$this->project->name}\nWebsite: {$this->project->url}\n\n".$this->productPortrait(),
        ];

        if ($this->venue === null) {
            $sections[] = "## Listing fields\n\n".collect(self::KIT_FIELDS)
                ->map(fn (array $field, string $key): string => "- {$key}: ".($field['max_characters'] > 0 ? "{$field['max_characters']} characters at most" : 'no limit'))
                ->implode("\n");
        } else {
            $sections[] = "## Venue\n\nName: {$this->venue->name}\nURL: {$this->venue->url}\nKind: {$this->venue->kind->label()}";
            $sections[] = "## Venue rules\n\n{$this->venue->rules}";
        }

        if ($this->tooLong !== []) {
            $sections[] = "## Your previous draft, too long\n\nGive the same fields again. Keep the ones within their limit as they are; cut the others well under their limit, by removing whole ideas rather than squeezing words.\n\n"
                .collect($this->tooLong)->map(fn (array $field): string => "{$field['name']} (".mb_strlen($field['text'])." characters, limit {$field['max_characters']}):\n{$field['text']}")->implode("\n\n");
        }

        return implode("\n\n", $sections);
    }
}
