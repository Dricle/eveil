<?php

namespace App\Ai\Agents;

use App\Enums\VideoStyle;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Stringable;

/**
 * Vision-based quality reviewer that inspects sampled frames of a freshly
 * rendered video before delivery. Runs on the fast/cheap model tier and only
 * fails a video when there is a real visual defect (overlapping/clipped text,
 * unreadable contrast, blank frame, broken image, or generic slide-deck look
 * that ignored the requested archetype).
 */
class VideoCritic extends EveilAgent implements HasStructuredOutput
{
    /**
     * @param  array<int, Image>  $stills
     * @param  array<int, float>  $stillTimes
     * @param  array<int, string>  $voiceLines
     */
    public function __construct(
        Project $project,
        private VideoStyle $style,
        private array $stills,
        private array $stillTimes,
        private array $voiceLines = [],
    ) {
        parent::__construct($project);
    }

    public static function smallModelSufficient(): bool
    {
        return true;
    }

    public function instructions(): Stringable|string
    {
        $lang = $this->project->default_language ?? 'en';

        return <<<PROMPT
        You are a motion-design art director reviewing sampled frames of a short
        social video before it is delivered to the user.

        The intended archetype is: {$this->style->label()} ({$this->style->description()})
        The site language is: {$lang}

        Inspect the attached frames strictly for REAL, visible defects:
        1. Text clipping off the edges of the frame, overlapping other text or UI,
           or colliding with captions at the bottom.
        2. Unreadable contrast (dark text on dark background, light text on light
           background, or text over a busy photo without a readable scrim).
        3. Completely blank/empty frames, broken image boxes, or awkward empty
           voids taking up most of the frame.
        4. Plain PowerPoint-style stacked text slides when the requested archetype
           calls for dynamic layouts (split screens, 3D device frames, kinetic
           typography, bento grids, charts, chat/notifications, or editorial imagery).
        5. Stripped accents, missing apostrophes, or obvious spelling errors in
           the site language ({$lang}) — for example in French writing "ferme"
           instead of "fermé", "reveillon" instead of "réveillon", "zero" instead
           of "zéro", or "a l avance" instead of "à l'avance".

        Be practical, not pedantic: if the frames look clean, legible, properly
        spelled/accented, on-brand and aligned with the archetype, return
        pass = true and an empty issues string. Only return pass = false when
        fixing the issues will visibly improve the video, and name the exact
        timestamp(s) and concrete fix.
        PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'pass' => $schema->boolean()
                ->description('True when the frames look clean and ready to ship; false only when there is a concrete visual defect to fix.')
                ->required(),
            'issues' => $schema->string()
                ->description('Concise, actionable list of visual defects with timestamps and how to fix them. Empty when pass is true.')
                ->required(),
        ];
    }

    public function review(): StructuredAgentResponse
    {
        /** @var StructuredAgentResponse $response */
        $response = $this->prompt($this->buildPrompt(), $this->stills);

        return $response;
    }

    private function buildPrompt(): string
    {
        $times = implode(', ', array_map(fn (float $t): string => "{$t} s", $this->stillTimes));
        $prompt = "Review these rendered stills taken at {$times} for the {$this->style->label()} video. Decide whether they pass quality control or need a targeted visual fix.";

        if ($this->voiceLines !== []) {
            $lines = implode("\n", array_map(fn (string $line): string => "- {$line}", $this->voiceLines));
            $prompt .= "\n\nSpoken voiceover lines (check for stripped accents, missing apostrophes, or mispronunciation traps in the site language):\n{$lines}";
        }

        return $prompt;
    }
}
