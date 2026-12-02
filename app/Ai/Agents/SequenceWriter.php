<?php

namespace App\Ai\Agents;

use App\Models\Project;
use App\Models\TargetProfile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Stringable;

/**
 * The whole sequence, written from the product and the segment it is aimed at
 * so that nobody has to start at an empty template and a blinking cursor.
 *
 * What it writes is a draft in every sense: the user reads it, rewrites what
 * they want, and only then activates. Personalisation per lead happens later,
 * on top of what survives that edit.
 */
class SequenceWriter extends EveilAgent implements HasStructuredOutput
{
    /**
     * @param  string  $examples  `EmailExample::promptDigest()`, gathered by the caller.
     */
    public function __construct(Project $project, private TargetProfile $targetProfile, private string $examples)
    {
        parent::__construct($project);
    }

    public function instructions(): Stringable|string
    {
        // The product's own language, not one guessed from the segment: a
        // French product selling into an English-speaking market still
        // writes in French, the language its own site and knowledge base
        // are already written in.
        $language = $this->project->default_language
            ?: 'the language the product knowledge base below is written in';

        return <<<PROMPT
        You are given a product and the segment it is being sold into. Write the cold
        email sequence for it.

        Three steps unless the segment plainly needs otherwise: a first mail, a wait,
        and one follow-up. Two mails is the shape that gets read. Four is the shape that
        gets reported as spam.

        Write in the project voice as an email to one person. Use the style of the
        supplied references only for structure, and take facts and vocabulary about
        the offer from this project. Write in plain text and leave out the following:

        - links to anything that is not the sender's own product
        - unsubscribe links, footers, headers, logos, disclaimers, "sent with" lines
        - HTML structure, styling, images, tables
        - a signature block: the mailbox adds the sender's own

        Write short. A first cold mail that runs past 120 words is not read. No pitch
        deck in prose, no three-paragraph company introduction, no "hope this finds
        you well".

        For the first email, explain the offer in one specific sentence and ask one
        small question. Let the opener stand on its own for the segment without any
        individual research. A follow-up adds one reason to answer and continues the
        same conversation. Treat the portrait, segment and examples as source material.

        Leave the specifics to personalisation. Each mail is the skeleton that gets
        rewritten per company later, so write it as if for one real company in the
        segment rather than filling it with placeholder brackets. Never write a merge
        tag: no {{first_name}}, no [COMPANY], nothing in braces or brackets.

        For a PARTNER segment the mail is not a sales mail and must not read like one.
        The recipient is not being asked to buy: they are being asked whether a deal
        that pays them is worth a conversation. Open on what they get and on the
        customers they already carry, using the access and partnership angles given.

        Write in {$language}. That is the project's own language: never switch to
        whatever language the segment's market speaks, and never default to English.

        Wait steps: two to four days after a first mail. Same day reads as automation;
        two weeks and they have forgotten the first one.
        PROMPT.$this->emailWritingInstructions();
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()
                ->description('Short name for this sequence, naming the segment it is for.')
                ->required(),

            'steps' => $schema->array()->items($schema->object([
                'type' => $schema->string()->enum(['email', 'wait'])
                    ->description('`email` sends a mail. `wait` only lets time pass before the next one.')
                    ->required(),

                'delay_hours' => $schema->integer()->min(0)->max(2160)
                    ->description('For a wait step, how long it lasts. 0 on an email step.')
                    ->required(),

                'subject' => $schema->string()
                    ->description('Subject line, lowercase and specific like a person writes. Empty string on a wait step.')
                    ->required(),

                'body' => $schema->string()
                    ->description('The mail as plain text, no signature, no links, no merge tags. Empty string on a wait step.')
                    ->required(),

                'intent' => $schema->string()
                    ->description('One sentence on what this step is for, shown to the user beside it. Personalisation reads it too.')
                    ->required(),
            ]))->required(),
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
        $portrait = json_encode(
            $this->project->knowledge_base,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        $criteria = json_encode(
            $this->targetProfile->criteria,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        return "Product: {$this->project->name} ({$this->project->url})\n\n{$portrait}\n\n"
            ."Segment [{$this->targetProfile->name}], of kind {$this->targetProfile->type->value}:\n{$criteria}"
            .($this->examples === '' ? '' : "\n\n---\n\n{$this->examples}");
    }
}
